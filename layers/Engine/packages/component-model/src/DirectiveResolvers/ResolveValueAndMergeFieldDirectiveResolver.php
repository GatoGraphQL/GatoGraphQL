<?php

declare(strict_types=1);

namespace PoP\ComponentModel\DirectiveResolvers;

use PoP\ComponentModel\App;
use PoP\ComponentModel\Directives\DirectiveKinds;
use PoP\ComponentModel\Engine\EngineIterationFieldSet;
use PoP\ComponentModel\Feedback\EngineIterationFeedbackStore;
use PoP\ComponentModel\Feedback\ObjectTypeFieldResolutionFeedbackStore;
use PoP\ComponentModel\QueryResolution\FieldDataAccessProviderInterface;
use PoP\ComponentModel\TypeResolvers\ObjectType\ObjectTypeResolverInterface;
use PoP\ComponentModel\TypeResolvers\PipelinePositions;
use PoP\ComponentModel\TypeResolvers\RelationalTypeResolverInterface;
use PoP\ComponentModel\TypeResolvers\UnionType\UnionTypeResolverInterface;
use PoP\ComponentModel\TypeSerialization\TypeSerializationServiceInterface;
use PoP\GraphQLParser\Spec\Parser\Ast\FieldInterface;
use PoP\GraphQLParser\Spec\Parser\RuntimeLocation;
use SplObjectStorage;

use function array_key_first;
use function count;
use function spl_object_id;

final class ResolveValueAndMergeFieldDirectiveResolver extends AbstractGlobalFieldDirectiveResolver
{
    private ?TypeSerializationServiceInterface $typeSerializationService = null;

    /**
     * Pooled `ObjectTypeFieldResolutionFeedbackStore` reused across
     * `resolveValueForObject` calls. Each invocation `reset()`s the
     * store before use, so per-(field,object) allocations of a fresh
     * store are eliminated (one allocation per request instead of
     * 12K–22K). Safe because `incorporate*` callers iterate-and-copy
     * the store's collections — they don't retain references.
     */
    private ?ObjectTypeFieldResolutionFeedbackStore $pooledObjectTypeFieldResolutionFeedbackStore = null;

    /**
     * Cached `<uniqueID,true>` lookup for the AST list at App state
     * `document-object-resolved-field-value-referenced-fields`. The
     * list is determined from the AST and stable for the whole
     * request, but `setAppStateForFieldValuePromises` is called per
     * (field, object) — without caching, the lookup map is rebuilt
     * 14K+ times. Fingerprinted by `count + spl_object_id(first)` so
     * the cache invalidates safely when a different request reuses
     * this resolver instance from the container.
     *
     * @var array<string,true>
     */
    private array $cachedReferencedFieldUniqueIDs = [];
    private int $cachedReferencedFieldsFingerprint = 0;

    final protected function getTypeSerializationService(): TypeSerializationServiceInterface
    {
        if ($this->typeSerializationService === null) {
            /** @var TypeSerializationServiceInterface */
            $typeSerializationService = $this->instanceManager->getInstance(TypeSerializationServiceInterface::class);
            $this->typeSerializationService = $typeSerializationService;
        }
        return $this->typeSerializationService;
    }

    /**
     * @return array<string,true>
     */
    private function getDocumentObjectResolvedFieldValueReferencedFieldUniqueIDs(): array
    {
        /** @var FieldInterface[] */
        $referencedFields = App::getState('document-object-resolved-field-value-referenced-fields');
        if ($referencedFields === []) {
            // Empty fingerprint == 0 matches initial state; reset cache so
            // a transition non-empty -> empty -> non-empty rebuilds.
            if ($this->cachedReferencedFieldsFingerprint !== 0) {
                $this->cachedReferencedFieldUniqueIDs = [];
                $this->cachedReferencedFieldsFingerprint = 0;
            }
            return [];
        }
        /** @var FieldInterface */
        $first = $referencedFields[array_key_first($referencedFields)];
        // Combine count and first-element identity into a single int.
        // Within one request the field list is stable and built from
        // request-scoped AST nodes, so this fingerprint stays put;
        // across requests, the spl_object_id of the new first field
        // will (overwhelmingly) differ.
        $fingerprint = (count($referencedFields) << 24) ^ spl_object_id($first);
        if ($this->cachedReferencedFieldsFingerprint === $fingerprint) {
            return $this->cachedReferencedFieldUniqueIDs;
        }
        $set = [];
        foreach ($referencedFields as $referencedField) {
            $set[$referencedField->getUniqueID()] = true;
        }
        $this->cachedReferencedFieldUniqueIDs = $set;
        $this->cachedReferencedFieldsFingerprint = $fingerprint;
        return $set;
    }

    public function getDirectiveName(): string
    {
        return 'resolveValueAndMerge';
    }

    /**
     * This is a system directive
     */
    public function getDirectiveKind(): string
    {
        return DirectiveKinds::SYSTEM;
    }

    /**
     * This directive must be the first one of its group
     */
    public function getPipelinePosition(): string
    {
        return PipelinePositions::AFTER_RESOLVE;
    }

    /**
     * @param array<string|int,EngineIterationFieldSet> $idFieldSet
     * @param array<array<string|int,EngineIterationFieldSet>> $succeedingPipelineIDFieldSet
     * @param array<FieldDataAccessProviderInterface> $succeedingPipelineFieldDataAccessProviders
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>> $previouslyResolvedIDFieldValues
     * @param array<string|int,SplObjectStorage<FieldInterface,mixed>> $resolvedIDFieldValues
     * @param array<FieldDirectiveResolverInterface> $succeedingPipelineFieldDirectiveResolvers
     * @param array<string|int,object> $idObjects
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,array<string|int>>>> $unionTypeOutputKeyIDs
     * @param array<string,mixed> $messages
     */
    public function resolveDirective(
        RelationalTypeResolverInterface $relationalTypeResolver,
        array $idFieldSet,
        FieldDataAccessProviderInterface $fieldDataAccessProvider,
        array $succeedingPipelineFieldDirectiveResolvers,
        array $idObjects,
        array $unionTypeOutputKeyIDs,
        array $previouslyResolvedIDFieldValues,
        array &$succeedingPipelineIDFieldSet,
        array &$succeedingPipelineFieldDataAccessProviders,
        array &$resolvedIDFieldValues,
        array &$messages,
        EngineIterationFeedbackStore $engineIterationFeedbackStore,
    ): void {
        // Iterate data, extract into final results
        if ($idObjects === []) {
            return;
        }

        $this->resolveValueForObjects(
            $relationalTypeResolver,
            $idObjects,
            $idFieldSet,
            $fieldDataAccessProvider,
            $resolvedIDFieldValues,
            $previouslyResolvedIDFieldValues,
            $messages,
            $engineIterationFeedbackStore,
        );
    }

    /**
     * @param array<string|int,EngineIterationFieldSet> $idFieldSet
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>> $previouslyResolvedIDFieldValues
     * @param array<string|int,SplObjectStorage<FieldInterface,mixed>> $resolvedIDFieldValues
     * @param array<string|int,object|null> $idObjects The object can be null if returning a null value in a field connection of type List
     * @param array<string,mixed> $messages
     */
    protected function resolveValueForObjects(
        RelationalTypeResolverInterface $relationalTypeResolver,
        array $idObjects,
        array $idFieldSet,
        FieldDataAccessProviderInterface $fieldDataAccessProvider,
        array &$resolvedIDFieldValues,
        array $previouslyResolvedIDFieldValues,
        array &$messages,
        EngineIterationFeedbackStore $engineIterationFeedbackStore,
    ): void {
        /** @var array<string|int,EngineIterationFieldSet> */
        $enqueueFillingObjectsFromIDs = [];
        foreach ($idFieldSet as $id => $fieldSet) {
            // Obtain its ID and the required data-fields for that ID
            $object = $idObjects[$id];

            /**
             * If the object is null, then skip.
             * It may be null if returning a null value
             * in a field connection of type List
             */
            if ($object === null) {
                continue;
            }
            $this->resolveValuesForObject(
                $relationalTypeResolver,
                $id,
                $object,
                $idFieldSet[$id]->fields,
                $fieldDataAccessProvider,
                $resolvedIDFieldValues,
                $previouslyResolvedIDFieldValues,
                $engineIterationFeedbackStore,
            );

            // Add the conditional data fields
            // If the conditionalFields are empty, we already reached the end of the tree. Nothing else to do
            foreach ($idFieldSet[$id]->conditionalFields as $conditionField) {
                /** @var FieldInterface $conditionField */
                $conditionalFields = $idFieldSet[$id]->conditionalFields[$conditionField];
                /** @var FieldInterface[] $conditionalFields */
                if ($conditionalFields === []) {
                    continue;
                }

                // Check if the condition field has value `true`
                // All 'conditional' fields must have their own key as 'direct', then simply look for this element on $resolvedIDFieldValues
                if (isset($resolvedIDFieldValues[$id]) && $resolvedIDFieldValues[$id]->offsetExists($conditionField)) {
                    $conditionSatisfied = (bool)$resolvedIDFieldValues[$id][$conditionField];
                } else {
                    $conditionSatisfied = false;
                }
                if (!$conditionSatisfied) {
                    continue;
                }
                $enqueueFillingObjectsFromIDs[$id] ??= new EngineIterationFieldSet([], $idFieldSet[$id]->conditionalFields);
                $enqueueFillingObjectsFromIDs[$id]->addFields($conditionalFields);
            }
        }
        // Enqueue items for the next iteration
        if ($enqueueFillingObjectsFromIDs !== []) {
            $relationalTypeResolver->enqueueFillingObjectsFromIDs($enqueueFillingObjectsFromIDs);
        }
    }

    /**
     * @param FieldInterface[] $fieldSet
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>> $previouslyResolvedIDFieldValues
     * @param array<string|int,SplObjectStorage<FieldInterface,mixed>> $resolvedIDFieldValues
     */
    protected function resolveValuesForObject(
        RelationalTypeResolverInterface $relationalTypeResolver,
        string|int $id,
        object $object,
        array $fieldSet,
        FieldDataAccessProviderInterface $fieldDataAccessProvider,
        array &$resolvedIDFieldValues,
        array $previouslyResolvedIDFieldValues,
        EngineIterationFeedbackStore $engineIterationFeedbackStore,
    ): void {
        /**
         * Before resolving the fields for the current
         * object (executed in the Engine Iteration),
         * reset the AppState concerning FieldValuePromises.
         */
        $this->resetAppStateForFieldValuePromises();
        foreach ($fieldSet as $field) {
            $this->resolveValueForObject(
                $relationalTypeResolver,
                $id,
                $object,
                $field,
                $fieldDataAccessProvider,
                $resolvedIDFieldValues,
                $previouslyResolvedIDFieldValues,
                $engineIterationFeedbackStore,
            );
        }
    }

    /**
     * Reset the AppState concerning FieldValuePromises
     */
    protected function resetAppStateForFieldValuePromises(): void
    {
        /**
         * @var SplObjectStorage<FieldInterface,mixed>
         */
        $objectResolvedFieldValues = new SplObjectStorage();
        $appStateManager = App::getAppStateManager();
        $appStateManager->override('engine-iteration-object-resolved-field-values', $objectResolvedFieldValues);

        /**
         * Object-resolved dynamic variables are those generated on runtime
         * when resolving the GraphQL query (eg: via @export),
         * with a value targeted for a specific object
         *
         * @var SplObjectStorage<FieldInterface,array<string|int,array<string,mixed>>> SplObjectStorage<Field, [objectID => [dynamicVariableName => value]]>
         */
        $objectResolvedDynamicVariables = new SplObjectStorage();
        $appStateManager->override('object-resolved-dynamic-variables', $objectResolvedDynamicVariables);

        /**
         * The current objectID/field for which to retrieve the dynamic variable for.
         */
        $this->resetObjectResolvedDynamicVariablesInAppState();
    }

    /**
     * Set the resolved value (null or otherwise) to the AppState
     * to resolve the FieldValuePromises.
     *
     * The value must be serialized,
     * so that Object types are converted to String to be used as inputs.
     */
    protected function setAppStateForFieldValuePromises(
        RelationalTypeResolverInterface $relationalTypeResolver,
        string|int $id,
        object $object,
        FieldInterface $field,
        mixed $value,
        EngineIterationFeedbackStore $engineIterationFeedbackStore,
    ): void {
        /**
         * If the field has an upstream static node, also consider promises
         * made under that node (see description below).
         *
         * @var FieldInterface|null
         */
        $staticField = null;
        if ($field->getLocation() instanceof RuntimeLocation) {
            /** @var RuntimeLocation */
            $location = $field->getLocation();
            if ($location->getStaticASTNode() !== null) {
                /** @var FieldInterface */
                $staticField = $location->getStaticASTNode();
            }
        }

        /**
         * Optimization: Check if the field was referenced in the query,
         * otherwise can skip. Build a uniqueID-keyed set so the membership
         * test is O(1) and uses string comparison, instead of `in_array`'s
         * default loose `==` which does recursive property-equality on
         * `FieldInterface` objects.
         *
         * Fast-path the (extremely common) case where the query has no
         * field-value references at all: skip the foreach + isset checks
         * entirely. The function is called per (field, object) so even
         * a few ticks shaved per call adds up over 22K calls.
         *
         * The lookup set is memoized per-request — see the property
         * docblock for why this is safe.
         */
        $documentObjectResolvedFieldValueReferencedFieldUniqueIDs = $this->getDocumentObjectResolvedFieldValueReferencedFieldUniqueIDs();
        if ($documentObjectResolvedFieldValueReferencedFieldUniqueIDs === []) {
            return;
        }
        if (
            !isset($documentObjectResolvedFieldValueReferencedFieldUniqueIDs[$field->getUniqueID()])
            && (
                $staticField === null
                || !isset($documentObjectResolvedFieldValueReferencedFieldUniqueIDs[$staticField->getUniqueID()])
            )
        ) {
            return;
        }

        /** @var SplObjectStorage<FieldInterface,mixed> */
        $resolvedFieldValues = new SplObjectStorage();
        $resolvedFieldValues[$field] = $value;

        /** @var array<string|int,SplObjectStorage<FieldInterface,mixed>> */
        $resolvedIDFieldValues = array(
            $id => $resolvedFieldValues,
        );

        if ($value === null) {
            $serializedIDFieldValues = $resolvedIDFieldValues;
        } else {
            $serializedIDFieldValues = $this->getTypeSerializationService()->serializeOutputTypeIDFieldValues(
                $relationalTypeResolver,
                $resolvedIDFieldValues,
                [$id => new EngineIterationFieldSet([$field])],
                [$id => $object],
                $this->directive,
                $engineIterationFeedbackStore,
            );

            /**
             * If the value was not serialized, it will not be included in the response
             */
            if (!isset($serializedIDFieldValues[$id]) || !$serializedIDFieldValues[$id]->offsetExists($field)) {
                return;
            }
        }

        /**
         * @var SplObjectStorage<FieldInterface,mixed>
         */
        $objectResolvedFieldValues = App::getState('engine-iteration-object-resolved-field-values');
        $objectResolvedFieldValues[$field] = $serializedIDFieldValues[$id][$field];

        /**
         * If the field has an upstream static node, also place the value under that node.
         *
         * Eg: Field Value References in Fragments still point to the static node
         * (they have not been replaced with a clone of the AST), but the Field
         * in the Fragment is a clone:
         *
         *   ```
         *   query {
         *     self {
         *       ...RootFragment
         *     }
         *   }
         *
         *   fragment RootFragment on QueryRoot {
         *     id
         *     _echo(value: $__id)
         *   }
         *   ```
         *
         * This also works when having two references to the fragment,
         * with these values being different (eg: before/after a mutation):
         *
         *   ```
         *   mutation {
         *     post(by: { id: 1 }) {
         *       # This will print title "Hello world!"
         *       ...PostData
         *
         *       # This will update the title
         *       update(input: {
         *         title: "Updated title"
         *       }) {
         *         post {
         *           # This must print title "Updated title"
         *           ...PostData
         *         }
         *       }
         *     }
         *   }
         *
         *   fragment PostData on Post {
         *     title
         *
         *     # Watch out! Field `title` will have 2 different values
         *     # coming from the 2 referencing fields!
         *     _echo(value: $__title)
         *   }
         *   ```
         *
         * It still works because the storing of the value happens right
         * before reading it, then the new value overrides the 1st one
         * and then it's read again.
         *
         * @see ASTNodeDuplicatorService.php
         */
        if ($staticField !== null) {
            $objectResolvedFieldValues[$staticField] = $objectResolvedFieldValues[$field];
        }

        $appStateManager = App::getAppStateManager();
        $appStateManager->override('engine-iteration-object-resolved-field-values', $objectResolvedFieldValues);
    }

    /**
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>> $previouslyResolvedIDFieldValues
     * @param array<string|int,SplObjectStorage<FieldInterface,mixed>> $resolvedIDFieldValues
     */
    protected function resolveValueForObject(
        RelationalTypeResolverInterface $relationalTypeResolver,
        string|int $id,
        object $object,
        FieldInterface $field,
        FieldDataAccessProviderInterface $fieldDataAccessProvider,
        array &$resolvedIDFieldValues,
        array $previouslyResolvedIDFieldValues,
        EngineIterationFeedbackStore $engineIterationFeedbackStore,
    ): void {
        if ($relationalTypeResolver instanceof UnionTypeResolverInterface) {
            /** @var UnionTypeResolverInterface */
            $unionTypeResolver = $relationalTypeResolver;
            $objectTypeResolver = $unionTypeResolver->getTargetObjectTypeResolver($object);
            if ($objectTypeResolver === null) {
                // Set the response for the failing field as null
                $resolvedIDFieldValues[$id]->offsetSet($field, null);
                return;
            }
        } else {
            /** @var ObjectTypeResolverInterface */
            $objectTypeResolver = $relationalTypeResolver;
        }

        // 1. Resolve the value against the TypeResolver. Reuse a pooled
        //    feedback store across iterations rather than allocating a
        //    fresh one per (field, object).
        $objectTypeFieldResolutionFeedbackStore = $this->pooledObjectTypeFieldResolutionFeedbackStore ??= new ObjectTypeFieldResolutionFeedbackStore();
        $objectTypeFieldResolutionFeedbackStore->reset();
        $fieldArgs = $fieldDataAccessProvider->getFieldArgs(
            $field,
            $objectTypeResolver,
            $object,
        );
        if ($fieldArgs === null) {
            // Set the response for the failing field as null
            $resolvedIDFieldValues[$id]->offsetSet($field, null);
            $this->setAppStateForFieldValuePromises(
                $relationalTypeResolver,
                $id,
                $object,
                $field,
                null,
                $engineIterationFeedbackStore,
            );
            return;
        }
        $fieldDataAccessor = $objectTypeResolver->createFieldDataAccessor(
            $field,
            $fieldArgs,
        );
        $value = $relationalTypeResolver->resolveValue(
            $object,
            $fieldDataAccessor,
            $objectTypeFieldResolutionFeedbackStore,
        );

        // 2. Transfer the feedback. On the common path (resolution
        //    succeeded with no errors/warnings/notices/etc.) the store
        //    is empty — skip the call and its `[$id => new
        //    EngineIterationFieldSet([$field])]` allocation entirely.
        if (!$objectTypeFieldResolutionFeedbackStore->isEmpty()) {
            $engineIterationFeedbackStore->objectResolutionFeedbackStore->incorporateFromObjectTypeFieldResolutionFeedbackStore(
                $objectTypeFieldResolutionFeedbackStore,
                $relationalTypeResolver,
                $this->directive,
                [$id => new EngineIterationFieldSet([$field])]
            );
        }

        /**
         * 3. Add the output in the DB
         *
         * Please notice: this is only for Errors.
         * Partial errors do not set the field to `null`!
         */
        if ($objectTypeFieldResolutionFeedbackStore->getErrors() !== []) {
            // Set the response for the failing field as null
            $resolvedIDFieldValues[$id]->offsetSet($field, null);
            $this->setAppStateForFieldValuePromises(
                $relationalTypeResolver,
                $id,
                $object,
                $field,
                null,
                $engineIterationFeedbackStore,
            );
            return;
        }
        // If there is an alias, store the results under this. Otherwise, on the fieldName+fieldArgs
        $resolvedIDFieldValues[$id]->offsetSet($field, $value);
        $this->setAppStateForFieldValuePromises(
            $relationalTypeResolver,
            $id,
            $object,
            $field,
            $value,
            $engineIterationFeedbackStore,
        );
    }

    public function getDirectiveDescription(RelationalTypeResolverInterface $relationalTypeResolver): ?string
    {
        return $this->__('Resolve the value of the field and merge it into results. This directive is already included by the engine, since its execution is mandatory', 'gatographql');
    }
}
