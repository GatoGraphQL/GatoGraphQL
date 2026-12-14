<?php

declare(strict_types=1);

namespace PoPAPI\APIMirrorQuery\DataStructureFormatters;

use PoP\ComponentModel\Constants\Constants;
use PoP\ComponentModel\Constants\FieldOutputKeys;
use PoP\ComponentModel\DataStructureFormatters\AbstractJSONDataStructureFormatter;
use PoP\ComponentModel\ExtendedSpec\Execution\ExecutableDocument;
use PoP\ComponentModel\TypeResolvers\UnionType\UnionTypeHelpers;
use PoP\Engine\TypeResolvers\ObjectType\SuperRootObjectTypeResolver;
use PoP\GraphQLParser\AST\ASTHelperServiceInterface;
use PoP\GraphQLParser\Spec\Parser\Ast\FieldInterface;
use PoP\GraphQLParser\Spec\Parser\Ast\Fragment;
use PoP\GraphQLParser\Spec\Parser\Ast\LeafField;
use PoP\GraphQLParser\Spec\Parser\Ast\OperationInterface;
use PoP\GraphQLParser\Spec\Parser\Ast\RelationalField;
use PoP\Root\App;
use PoPAPI\APIMirrorQuery\State\PreviouslyResolvedFieldsForObjectsStore;
use SplObjectStorage;

use function array_merge;
use function is_array;
use function count;
use function in_array;

class MirrorQueryDataStructureFormatter extends AbstractJSONDataStructureFormatter
{
    private ?ASTHelperServiceInterface $astHelperService = null;
    private ?SuperRootObjectTypeResolver $superRootObjectTypeResolver = null;

    final protected function getASTHelperService(): ASTHelperServiceInterface
    {
        if ($this->astHelperService === null) {
            /** @var ASTHelperServiceInterface */
            $astHelperService = $this->instanceManager->getInstance(ASTHelperServiceInterface::class);
            $this->astHelperService = $astHelperService;
        }
        return $this->astHelperService;
    }
    final protected function getSuperRootObjectTypeResolver(): SuperRootObjectTypeResolver
    {
        if ($this->superRootObjectTypeResolver === null) {
            /** @var SuperRootObjectTypeResolver */
            $superRootObjectTypeResolver = $this->instanceManager->getInstance(SuperRootObjectTypeResolver::class);
            $this->superRootObjectTypeResolver = $superRootObjectTypeResolver;
        }
        return $this->superRootObjectTypeResolver;
    }

    public function getName(): string
    {
        return 'mirrorquery';
    }

    /**
     * Provide the Fields to be printed on the output.
     *
     * @return FieldInterface[]
     */
    protected function getFields(): array
    {
        $executableDocument = App::getState('executable-document-ast');

        // Make sure the GraphQL query exists and was parsed properly into an AST
        if ($executableDocument === null) {
            return [];
        }
        /** @var ExecutableDocument $executableDocument */

        /**
         * Return the root level Fields
         */
        return $this->getFieldsFromExecutableDocument($executableDocument);
    }

    /**
     * @return FieldInterface[]
     */
    protected function getFieldsFromExecutableDocument(
        ExecutableDocument $executableDocument,
    ): array {
        /** @var OperationInterface[] */
        $operations = $executableDocument->getMultipleOperationsToExecute();
        return $this->getFieldsFromOperations(
            $operations,
            $executableDocument->getDocument()->getFragments()
        );
    }

    /**
     * @param OperationInterface[] $operations
     * @param Fragment[] $fragments
     * @return FieldInterface[]
     */
    protected function getFieldsFromOperations(
        array $operations,
        array $fragments,
    ): array {
        $fields = [];
        $astHelperService = $this->getASTHelperService();
        foreach ($operations as $operation) {
            $fields = array_merge(
                $fields,
                $astHelperService->getAllFieldsFromFieldsOrFragmentBonds(
                    $operation->getFieldsOrFragmentBonds(),
                    $fragments,
                )
            );
        }
        return $fields;
    }

    /**
     * @return array<string,mixed>
     * @param array<string,mixed> $data
     */
    public function getFormattedData(array $data): array
    {
        $isNull = false;
        $formattedData = $this->formatData($data, $isNull);
        if ($isNull) {
            return [];
        }
        return $formattedData;
    }

    /**
     * Produce the response data.
     *
     * @param array<string,mixed> $data
     * @param bool $isNull Set to `true` when the `null` value of some Non-Null response position must be propagated all the way up to the root, so the data must be `null`
     * @return array<string,mixed>
     */
    protected function formatData(array $data, bool &$isNull): array
    {
        $fields = $this->getFields();
        if (!$fields) {
            return [];
        }

        /**
         * Allow GraphQL to validate that 2 different fields cannot
         * have the same alias.
         *
         * Use a stateful store object (rather than a deep array) so the
         * per-(field,object) `add(...)` calls in `addObjectData` mutate
         * shared state without triggering PHP's copy-on-write deep copy
         * — the dominant memory consumer in the previous implementation.
         */
        $appStateManager = App::getAppStateManager();
        $appStateManager->override('previously-resolved-fields-for-objects', new PreviouslyResolvedFieldsForObjectsStore());

        /**
         * Re-create the shape of the query by iterating through all objectIDs
         * and all required fields, getting the data from the corresponding
         * typeOutputKeyPath
         */
        $ret = [];
        $databases = $data['databases'] ?? [];
        $unionTypeOutputKeyIDs = $data['unionTypeOutputKeyIDs'] ?? [];
        $datasetComponentData = $data['datasetcomponentdata'] ?? [];
        foreach ($datasetComponentData as $componentName => $componentData) {
            $typeOutputKeyPaths = $data['datasetcomponentsettings'][$componentName]['outputKeys'] ?? [];
            $objectIDorIDs = $componentData['objectIDs'];
            // @phpstan-ignore-next-line
            $isNullObject = $this->addData($ret, $ret, $fields, $databases, $unionTypeOutputKeyIDs, $objectIDorIDs, FieldOutputKeys::ID, $typeOutputKeyPaths, [], false);
            if ($isNullObject && !is_array($objectIDorIDs)) {
                $isNull = true;
            }
        }

        $appStateManager->override('previously-resolved-fields-for-objects', null);

        // @phpstan-ignore-next-line
        return $ret;
    }

    /**
     * @param array<string,mixed> $sourceRet
     * @param array<string|int,mixed>|null $ret
     * @param-out array<string|int,mixed> $ret
     * @param FieldInterface[] $fields
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>> $databases
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,array<string|int>>>> $unionTypeOutputKeyIDs
     * @param array<string|int|null>|string|integer $objectIDorIDs The object ID inside a list of IDs can be null if returning a null value in a field connection of type List
     * @param array<string> $typeOutputKeyPaths
     * @param array<string|int> $responsePath The path to the response position where the data is added
     * @return bool For a single object: if it must be `null` (as some Non-Null field within it is `null`). For a list of objects: if some item is `null`
     */
    private function addData(array &$sourceRet, ?array &$ret, array $fields, array &$databases, array &$unionTypeOutputKeyIDs, array|string|int $objectIDorIDs, string $objectKeyPath, array &$typeOutputKeyPaths, array $responsePath, bool $concatenateField = true): bool
    {
        // The results can be a single ID or value, or an array of IDs
        if (is_array($objectIDorIDs)) {
            $hasNullItem = false;
            foreach ($objectIDorIDs as $objectID) {
                /**
                 * If the object ID is null, then add a null to the result
                 * (eg: Allow returning null values in field connection of type List)
                 */
                if ($objectID === null) {
                    $ret[] = null;
                    $hasNullItem = true;
                    continue;
                }
                // Add a new array for this DB object, where to return all its properties
                $ret[] = [];
                $position = count($ret) - 1;
                $resolvedObjectRet = &$ret[$position];
                $isNullObject = $this->addObjectData($sourceRet, $resolvedObjectRet, $fields, $databases, $unionTypeOutputKeyIDs, $objectID, $objectKeyPath, $typeOutputKeyPaths, [...$responsePath, $position], $concatenateField);
                unset($resolvedObjectRet);
                if ($isNullObject) {
                    $ret[$position] = null;
                    $hasNullItem = true;
                }
            }
            return $hasNullItem;
        }
        $objectID = $objectIDorIDs;
        return $this->addObjectData($sourceRet, $ret, $fields, $databases, $unionTypeOutputKeyIDs, $objectID, $objectKeyPath, $typeOutputKeyPaths, $responsePath, $concatenateField);
    }

    /**
     * @param array<string,mixed> $sourceRet
     * @param array<string|int,mixed>|null $resolvedObjectRet
     * @param-out array<string|int,mixed> $resolvedObjectRet
     * @param FieldInterface[] $fields
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>> $databases
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,array<string|int>>>> $unionTypeOutputKeyIDs
     * @param array<string> $typeOutputKeyPaths
     * @param array<string|int> $responsePath The path to the response position of the object
     * @return bool If the object must be `null` (as some Non-Null field within it is `null`)
     */
    private function addObjectData(array &$sourceRet, ?array &$resolvedObjectRet, array $fields, array &$databases, array &$unionTypeOutputKeyIDs, string|int $objectID, string $objectKeyPath, array &$typeOutputKeyPaths, array $responsePath, bool $concatenateField): bool
    {
        if (!$fields) {
            return false;
        }

        // Execute for all fields other than the first one, "root", for both UnionTypeResolvers and non-union ones
        // This is because if it's a relational field that comes after a UnionTypeResolver, its typeOutputKey could not be inferred (since it depends from the resolvedObject, and can't be obtained in the settings, where "outputKeys" is obtained and which doesn't depend on data items)
        // Eg: /?query=content.comments.id. In this case, "content" is handled by UnionTypeResolver, and "comments" would not be found since its entry can't be added under "datasetcomponentsettings.outputKeys", since the component (of class AbstractRelationalFieldQueryDataComponentProcessor) with a UnionTypeResolver can't resolve the 'succeeding-typeResolver' to set to its subcomponents
        if ($concatenateField) {
            list(
                $typeOutputKey,
                $objectID
            ) = UnionTypeHelpers::extractObjectTypeAndID(
                // If the object could not be loaded, $objectID will be all ID, with no $typeOutputKey
                // Since that could be an int, the strict typing would throw an error,
                // so make sure to type it as a string
                (string) $objectID
            );
        } else {
            // Add all properties requested from the object
            $typeOutputKey = $typeOutputKeyPaths[$objectKeyPath];
        }
        // If there is no typeOutputKey, it is an error (eg: requesting posts.cats.saranga)
        if (!$typeOutputKey) {
            return false;
        }

        $astHelperService = $this->getASTHelperService();

        $appStateManager = App::getAppStateManager();

        $resolvedObjectRet ??= [];

        /** @var SplObjectStorage<FieldInterface,mixed> */
        $resolvedObject = $databases[$typeOutputKey][$objectID] ?? new SplObjectStorage();

        /**
         * Hoist immutable-for-the-request reads out of the per-field loop:
         * the executable document and its fragments don't change between
         * iterations (or even between `addObjectData` calls), but in the
         * pre-hoist code they were re-fetched on every relational field.
         * `App::getState` shows up at ~1.6K ticks/call on the profile;
         * hoisting saves ~15K ticks per `addObjectData` call.
         *
         * @var ExecutableDocument|null $executableDocument
         */
        $executableDocument = null;
        $fragments = null;
        $skipAddingDataForType = $this->skipAddingDataForType($typeOutputKey);
        $isNullObject = false;
        foreach ($fields as $field) {
            /**
             * If the key doesn't exist, then do nothing.
             *
             * That means that this field does not apply
             * to the current object (eg: it's on a Fragment
             * to be applied on a different model)
             */
            if (!$resolvedObject->offsetExists($field)) {
                continue;
            }

            /**
             * Allow GraphQL to validate custom errors
             */
            $validObjectData = $this->validateObjectData(
                $field,
                $typeOutputKey,
                $sourceRet,
                $resolvedObjectRet,
                $resolvedObject,
                $objectID,
            );
            if (!$validObjectData) {
                continue;
            }
            /** @var PreviouslyResolvedFieldsForObjectsStore */
            $previouslyResolvedFieldsForObjectsStore = App::getState('previously-resolved-fields-for-objects');
            $previouslyResolvedFieldsForObjectsStore->add($typeOutputKey, $objectID, $field);

            $fieldOutputKey = $field->getOutputKey();
            $fieldResponsePath = $skipAddingDataForType
                ? $responsePath
                : [...$responsePath, $fieldOutputKey];
            if (!$skipAddingDataForType) {
                $this->onFieldAddedToResponse($typeOutputKey, $objectID, $field, $fieldResponsePath);
            }

            if ($field instanceof LeafField) {
                /** @var LeafField */
                $leafField = $field;
                $resolvedObjectRet[$fieldOutputKey] = $this->processLeafFieldValue(
                    $typeOutputKey,
                    $objectID,
                    $leafField,
                    $resolvedObject[$leafField],
                    $fieldResponsePath,
                );
                if (
                    $resolvedObjectRet[$fieldOutputKey] === null
                    && $this->mustPropagateNullFromField($typeOutputKey, $objectID, $leafField, $fieldResponsePath, false)
                ) {
                    $isNullObject = true;
                }
                continue;
            }

            /** @var RelationalField */
            $relationalField = $field;
            $relationalFieldOutputKey = $fieldOutputKey;

            /**
             * If it's null, directly assign the null to the result.
             *
             * But for GraphQL's SuperRoot don't do anything, as we don't
             * want to show errors from this type.
             */
            if (
                $resolvedObject[$relationalField] === null
                && !$skipAddingDataForType
            ) {
                $resolvedObjectRet[$relationalFieldOutputKey] = null;
                if ($this->mustPropagateNullFromField($typeOutputKey, $objectID, $relationalField, $fieldResponsePath, false)) {
                    $isNullObject = true;
                }
                continue;
            }

            /**
             * The first field, "id", needs not be concatenated. All the others do need.
             *
             * This is legacy code: this variable is calculated but will not be used,
             * since the Type from which to retrieve the data is already codified
             * under the objectID for all fields other than the "root", and this one
             * has its field hardcoded as "id".
             */
            $nextField = ($concatenateField ? $objectKeyPath . Constants::RELATIONAL_FIELD_PATH_SEPARATOR : '') . $relationalFieldOutputKey;

            // The type with ID may be stored under $unionTypeOutputKeyIDs
            $unionTypeOutputKeyID = $unionTypeOutputKeyIDs[$typeOutputKey][$objectID][$relationalField] ?? null;

            /**
             * The RelationalField can contain fragments.
             * Replace these into fields.
             */
            if ($fragments === null) {
                /** @var ExecutableDocument */
                $executableDocument = App::getState('executable-document-ast');
                $fragments = $executableDocument->getDocument()->getFragments();
            }
            $relationalNestedFields = $astHelperService->getAllFieldsFromFieldsOrFragmentBonds(
                $relationalField->getFieldsOrFragmentBonds(),
                $fragments
            );

            if ($skipAddingDataForType) {
                if ($resolvedObject[$relationalField] === null) {
                    continue;
                }
                $resolvedObjectNestedPropertyRet = &$resolvedObjectRet;
                $objectIDorIDs = $unionTypeOutputKeyID ?? $resolvedObject[$relationalField];
                $isNullNestedObject = $this->addData($sourceRet, $resolvedObjectNestedPropertyRet, $relationalNestedFields, $databases, $unionTypeOutputKeyIDs, $objectIDorIDs, $nextField, $typeOutputKeyPaths, $fieldResponsePath);
                unset($resolvedObjectNestedPropertyRet);
                /**
                 * The data of the SuperRoot is not printed, so if some
                 * nested object must be `null`, then the whole data is `null`.
                 */
                if ($isNullNestedObject && !is_array($objectIDorIDs)) {
                    $isNullObject = true;
                }
                continue;
            }

            // Add a new subarray for the nested property
            $resolvedObjectNestedPropertyRet = &$resolvedObjectRet[$relationalFieldOutputKey];

            // If it is an empty array, then directly add an empty array as the result
            if (is_array($resolvedObject[$relationalField]) && empty($resolvedObject[$relationalField])) {
                $resolvedObjectRet[$relationalFieldOutputKey] = [];
                unset($resolvedObjectNestedPropertyRet);
                continue;
            }

            if (!empty($resolvedObjectNestedPropertyRet)) {
                // 1. If we load a relational property as its ID, and then load properties on the corresponding object, then it will fail because it will attempt to add a property to a non-array element
                // Eg: /posts/api/graphql/?query=id|author,author.name will first return "author => 1" and on the "1" element add property "name"
                // Then, if this situation happens, simply override the ID (which is a scalar value, such as an int or string) with an object with the 'id' property
                if (!is_array($resolvedObjectNestedPropertyRet)) {
                    $resolvedObjectRet[$relationalFieldOutputKey] = [
                        FieldOutputKeys::ID => $resolvedObjectRet[$relationalFieldOutputKey],
                    ];
                } else {
                    // 2. If the previous iteration loaded an array of IDs, then override this value with an empty array
                    $resolvedObjectRet[$relationalFieldOutputKey] = [];
                }
            }
            $objectIDorIDs = $unionTypeOutputKeyID ?? $resolvedObject[$relationalField];
            $hasNullObjectOrItem = $this->addData($sourceRet, $resolvedObjectNestedPropertyRet, $relationalNestedFields, $databases, $unionTypeOutputKeyIDs, $objectIDorIDs, $nextField, $typeOutputKeyPaths, $fieldResponsePath);
            unset($resolvedObjectNestedPropertyRet);
            if (!$hasNullObjectOrItem) {
                continue;
            }
            /**
             * For a list, the `null` item is propagated to the field
             * only if the list items are Non-Null.
             */
            if (
                is_array($objectIDorIDs)
                && !$this->mustPropagateNullFromListItem($typeOutputKey, $objectID, $relationalField, $fieldResponsePath, in_array(null, $objectIDorIDs, true))
            ) {
                continue;
            }
            $resolvedObjectRet[$relationalFieldOutputKey] = null;
            if ($this->mustPropagateNullFromField($typeOutputKey, $objectID, $relationalField, $fieldResponsePath, true)) {
                $isNullObject = true;
            }
        }
        return $isNullObject;
    }

    /**
     * Allow GraphQL to keep track of the response position
     * of every field added to the response.
     *
     * @param array<string|int> $responsePath
     */
    protected function onFieldAddedToResponse(
        string $typeOutputKey,
        string|int $objectID,
        FieldInterface $field,
        array $responsePath,
    ): void {
    }

    /**
     * Allow GraphQL to coerce the value of a leaf field.
     *
     * @param array<string|int> $responsePath
     */
    protected function processLeafFieldValue(
        string $typeOutputKey,
        string|int $objectID,
        LeafField $leafField,
        mixed $value,
        array $responsePath,
    ): mixed {
        return $value;
    }

    /**
     * Allow GraphQL to indicate that the `null` value of a field
     * must be propagated to its parent object (eg: as the field
     * is Non-Null).
     *
     * @param array<string|int> $responsePath
     * @param bool $isPropagatedNull Whether the `null` was propagated from a nested object or list item (whose error was already reported)
     */
    protected function mustPropagateNullFromField(
        string $typeOutputKey,
        string|int $objectID,
        FieldInterface $field,
        array $responsePath,
        bool $isPropagatedNull,
    ): bool {
        return false;
    }

    /**
     * Allow GraphQL to indicate that the `null` item in a list
     * must be propagated to the list field (eg: as the list items
     * are Non-Null).
     *
     * @param array<string|int> $responsePath
     * @param bool $hasNullValueItem Whether the field resolved some list item as `null` (instead of the `null` being propagated from the item's object)
     */
    protected function mustPropagateNullFromListItem(
        string $typeOutputKey,
        string|int $objectID,
        FieldInterface $field,
        array $responsePath,
        bool $hasNullValueItem,
    ): bool {
        return false;
    }

    /**
     * The SuperRoot type, for the first field (and others via
     * Multiple Query Execution), must not be printed to the response
     */
    protected function skipAddingDataForType(string $typeOutputKey): bool
    {
        return in_array(
            $typeOutputKey,
            [
                $this->getSuperRootObjectTypeResolver()->getTypeOutputKey(),
            ]
        );
    }

    /**
     * Allow GraphQL to override as to provide custom validations.
     * Return `false` if there is an error.
     *
     * @param array<string,mixed> $sourceRet
     * @param array<string|int,mixed> $resolvedObjectRet
     * @param SplObjectStorage<FieldInterface,mixed> $resolvedObject
     */
    protected function validateObjectData(
        FieldInterface $field,
        string $typeOutputKey,
        array &$sourceRet,
        array &$resolvedObjectRet,
        SplObjectStorage $resolvedObject,
        string|int $objectID,
    ): bool {
        return true;
    }
}
