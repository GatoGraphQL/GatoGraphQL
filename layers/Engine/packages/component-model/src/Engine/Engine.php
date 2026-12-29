<?php

declare(strict_types=1);

namespace PoP\ComponentModel\Engine;

use PoP\ComponentModel\App;
use PoP\ComponentModel\Cache\PersistentCacheInterface;
use PoP\ComponentModel\Checkpoints\CheckpointInterface;
use PoP\ComponentModel\ComponentFiltering\ComponentFilterManagerInterface;
use PoP\ComponentModel\ComponentHelpers\ComponentHelpersInterface;
use PoP\ComponentModel\ComponentPath\ComponentPathHelpersInterface;
use PoP\ComponentModel\ComponentPath\ComponentPathManagerInterface;
use PoP\ComponentModel\ComponentProcessors\ComponentProcessorManagerInterface;
use PoP\ComponentModel\ComponentProcessors\DataloadingConstants;
use PoP\ComponentModel\Component\Component;
use PoP\ComponentModel\Configuration\Request;
use PoP\ComponentModel\Constants\DataLoading;
use PoP\ComponentModel\Constants\DataProperties;
use PoP\ComponentModel\Constants\Params;
use PoP\ComponentModel\Constants\Props;
use PoP\ComponentModel\Constants\Response as ConstantsResponse;
use PoP\ComponentModel\DataStructure\DataStructureManagerInterface;
use PoP\ComponentModel\Engine\EngineIterationFieldSet;
use PoP\ComponentModel\EntryComponent\EntryComponentManagerInterface;
use PoP\ComponentModel\Enums\DatabasesOutputModes;
use PoP\ComponentModel\Enums\DataOutputItems;
use PoP\ComponentModel\Enums\DataOutputModes;
use PoP\ComponentModel\Enums\DataSources;
use PoP\ComponentModel\Enums\DataSourceSelectors;
use PoP\ComponentModel\Environment;
use PoP\ComponentModel\Feedback\EngineIterationFeedbackStore;
use PoP\ComponentModel\Feedback\FeedbackCategories;
use PoP\ComponentModel\Feedback\FeedbackEntryManagerInterface;
use PoP\ComponentModel\GraphQLEngine\Model\ComponentModelSpec\ComponentFieldNodeInterface;
use PoP\ComponentModel\HelperServices\DataloadHelperServiceInterface;
use PoP\ComponentModel\HelperServices\RequestHelperServiceInterface;
use PoP\ComponentModel\Info\ApplicationInfoInterface;
use PoP\ComponentModel\Misc\GeneralUtils;
use PoP\ComponentModel\ModelInstance\ModelInstanceInterface;
use PoP\ComponentModel\Module;
use PoP\ComponentModel\ModuleConfiguration;
use PoP\ComponentModel\ModuleInfo;
use PoP\ComponentModel\Registries\TypeRegistryInterface;
use PoP\ComponentModel\Response\DatabaseEntryManagerInterface;
use PoP\ComponentModel\TypeResolvers\ASTNodeCachingTypeResolverInterface;
use PoP\ComponentModel\TypeResolvers\ObjectType\ObjectTypeResolverInterface;
use PoP\ComponentModel\TypeResolvers\RelationalTypeResolverInterface;
use PoP\ComponentModel\TypeResolvers\UnionType\UnionTypeHelpers;
use PoP\ComponentModel\TypeResolvers\UnionType\UnionTypeResolverInterface;
use PoP\Definitions\Constants\Params as DefinitionsParams;
use PoP\GraphQLParser\Spec\Parser\Ast\FieldInterface;
use PoP\Root\Exception\ImpossibleToHappenException;
use PoP\ComponentModel\Feedback\FeedbackItemResolution;
use PoP\Root\Services\AbstractBasicService;
use SplObjectStorage;

use function str_replace;
use function json_encode;
use function preg_replace;
use function implode;
use function hash;
use function in_array;
use function array_replace_recursive;
use function array_merge;
use function array_map;
use function is_null;
use function array_merge_recursive;
use function array_pop;
use function is_array;
use function reset;
use function key;
use function array_keys;
use function count;
use function array_flip;
use function array_filter;
use function array_values;

class Engine extends AbstractBasicService implements EngineInterface
{
    public final const CACHETYPE_IMMUTABLEDATASETSETTINGS = 'static-datasetsettings';
    public final const CACHETYPE_STATICDATAPROPERTIES = 'static-data-properties';
    public final const CACHETYPE_STATEFULDATAPROPERTIES = 'stateful-data-properties';
    public final const CACHETYPE_PROPS = 'props';

    protected final const DATA_PROP_RELATIONAL_TYPE_RESOLVER = 'relationalTypeResolver';
    protected final const DATA_PROP_ID_FIELD_SET = 'idFieldSet';

    /**
     * How many executions are in progress in this AppThread: an internal
     * GraphQL query can be executed while resolving another one.
     */
    private int $executionDepth = 0;

    private ?PersistentCacheInterface $persistentCache = null;
    private ?DataStructureManagerInterface $dataStructureManager = null;
    private ?ModelInstanceInterface $modelInstance = null;
    private ?ComponentPathHelpersInterface $componentPathHelpers = null;
    private ?ComponentPathManagerInterface $componentPathManager = null;
    private ?ComponentFilterManagerInterface $componentFilterManager = null;
    private ?ComponentProcessorManagerInterface $componentProcessorManager = null;
    private ?DataloadHelperServiceInterface $dataloadHelperService = null;
    private ?EntryComponentManagerInterface $entryComponentManager = null;
    private ?RequestHelperServiceInterface $requestHelperService = null;
    private ?ApplicationInfoInterface $applicationInfo = null;
    private ?ComponentHelpersInterface $componentHelpers = null;
    private ?FeedbackEntryManagerInterface $feedbackEntryService = null;
    private ?DatabaseEntryManagerInterface $databaseEntryManager = null;
    private ?TypeRegistryInterface $typeRegistry = null;

    /**
     * Cannot autowire with "#[Required]" because its calling `getNamespace`
     * on services.yaml produces an exception of PHP properties not initialized
     * in its depended services.
     */
    final protected function getPersistentCache(): PersistentCacheInterface
    {
        if ($this->persistentCache === null) {
            /** @var PersistentCacheInterface */
            $persistentCache = $this->instanceManager->getInstance(PersistentCacheInterface::class);
            $this->persistentCache = $persistentCache;
        }
        return $this->persistentCache;
    }
    final protected function getDataStructureManager(): DataStructureManagerInterface
    {
        if ($this->dataStructureManager === null) {
            /** @var DataStructureManagerInterface */
            $dataStructureManager = $this->instanceManager->getInstance(DataStructureManagerInterface::class);
            $this->dataStructureManager = $dataStructureManager;
        }
        return $this->dataStructureManager;
    }
    final protected function getModelInstance(): ModelInstanceInterface
    {
        if ($this->modelInstance === null) {
            /** @var ModelInstanceInterface */
            $modelInstance = $this->instanceManager->getInstance(ModelInstanceInterface::class);
            $this->modelInstance = $modelInstance;
        }
        return $this->modelInstance;
    }
    final protected function getComponentPathHelpers(): ComponentPathHelpersInterface
    {
        if ($this->componentPathHelpers === null) {
            /** @var ComponentPathHelpersInterface */
            $componentPathHelpers = $this->instanceManager->getInstance(ComponentPathHelpersInterface::class);
            $this->componentPathHelpers = $componentPathHelpers;
        }
        return $this->componentPathHelpers;
    }
    final protected function getComponentPathManager(): ComponentPathManagerInterface
    {
        if ($this->componentPathManager === null) {
            /** @var ComponentPathManagerInterface */
            $componentPathManager = $this->instanceManager->getInstance(ComponentPathManagerInterface::class);
            $this->componentPathManager = $componentPathManager;
        }
        return $this->componentPathManager;
    }
    final protected function getComponentFilterManager(): ComponentFilterManagerInterface
    {
        if ($this->componentFilterManager === null) {
            /** @var ComponentFilterManagerInterface */
            $componentFilterManager = $this->instanceManager->getInstance(ComponentFilterManagerInterface::class);
            $this->componentFilterManager = $componentFilterManager;
        }
        return $this->componentFilterManager;
    }
    final protected function getComponentProcessorManager(): ComponentProcessorManagerInterface
    {
        if ($this->componentProcessorManager === null) {
            /** @var ComponentProcessorManagerInterface */
            $componentProcessorManager = $this->instanceManager->getInstance(ComponentProcessorManagerInterface::class);
            $this->componentProcessorManager = $componentProcessorManager;
        }
        return $this->componentProcessorManager;
    }
    final protected function getDataloadHelperService(): DataloadHelperServiceInterface
    {
        if ($this->dataloadHelperService === null) {
            /** @var DataloadHelperServiceInterface */
            $dataloadHelperService = $this->instanceManager->getInstance(DataloadHelperServiceInterface::class);
            $this->dataloadHelperService = $dataloadHelperService;
        }
        return $this->dataloadHelperService;
    }
    final protected function getEntryComponentManager(): EntryComponentManagerInterface
    {
        if ($this->entryComponentManager === null) {
            /** @var EntryComponentManagerInterface */
            $entryComponentManager = $this->instanceManager->getInstance(EntryComponentManagerInterface::class);
            $this->entryComponentManager = $entryComponentManager;
        }
        return $this->entryComponentManager;
    }
    final protected function getRequestHelperService(): RequestHelperServiceInterface
    {
        if ($this->requestHelperService === null) {
            /** @var RequestHelperServiceInterface */
            $requestHelperService = $this->instanceManager->getInstance(RequestHelperServiceInterface::class);
            $this->requestHelperService = $requestHelperService;
        }
        return $this->requestHelperService;
    }
    final protected function getApplicationInfo(): ApplicationInfoInterface
    {
        if ($this->applicationInfo === null) {
            /** @var ApplicationInfoInterface */
            $applicationInfo = $this->instanceManager->getInstance(ApplicationInfoInterface::class);
            $this->applicationInfo = $applicationInfo;
        }
        return $this->applicationInfo;
    }
    final protected function getComponentHelpers(): ComponentHelpersInterface
    {
        if ($this->componentHelpers === null) {
            /** @var ComponentHelpersInterface */
            $componentHelpers = $this->instanceManager->getInstance(ComponentHelpersInterface::class);
            $this->componentHelpers = $componentHelpers;
        }
        return $this->componentHelpers;
    }
    final protected function getFeedbackEntryManager(): FeedbackEntryManagerInterface
    {
        if ($this->feedbackEntryService === null) {
            /** @var FeedbackEntryManagerInterface */
            $feedbackEntryService = $this->instanceManager->getInstance(FeedbackEntryManagerInterface::class);
            $this->feedbackEntryService = $feedbackEntryService;
        }
        return $this->feedbackEntryService;
    }
    final protected function getDatabaseEntryManager(): DatabaseEntryManagerInterface
    {
        if ($this->databaseEntryManager === null) {
            /** @var DatabaseEntryManagerInterface */
            $databaseEntryManager = $this->instanceManager->getInstance(DatabaseEntryManagerInterface::class);
            $this->databaseEntryManager = $databaseEntryManager;
        }
        return $this->databaseEntryManager;
    }
    final protected function getTypeRegistry(): TypeRegistryInterface
    {
        if ($this->typeRegistry === null) {
            /** @var TypeRegistryInterface */
            $typeRegistry = $this->instanceManager->getInstance(TypeRegistryInterface::class);
            $this->typeRegistry = $typeRegistry;
        }
        return $this->typeRegistry;
    }

    /**
     * @return array<string,mixed>
     */
    public function getOutputData(): array
    {
        $engineState = App::getEngineState();
        return $engineState->outputData;
    }

    /**
     * @param string[] $targets
     */
    public function addBackgroundUrl(string $url, array $targets): void
    {
        $engineState = App::getEngineState();
        $engineState->backgroundload_urls[$url] = $targets;
    }

    public function getEntryComponent(): Component
    {
        $engineState = App::getEngineState();

        // Use cached results
        if ($engineState->entryComponent !== null) {
            return $engineState->entryComponent;
        }

        // Obtain, validate and cache
        $engineState->entryComponent = $this->getEntryComponentManager()->getEntryComponent();
        if ($engineState->entryComponent === null) {
            throw new ImpossibleToHappenException(
                $this->__('No entry component for this request', 'gatographql')
            );
        }

        /**
         * Allow modules to initialize some state related
         * to the Component.
         *
         * Eg: the REST module can convert the "query" att
         * into the AppState GraphQL AST
         */
        App::doAction(
            EngineHookNames::ENTRY_COMPONENT_INITIALIZATION,
            $engineState->entryComponent
        );

        return $engineState->entryComponent;
    }

    /**
     * Maybe produce the ETag header.
     *
     * ETag is needed for the Service Workers.
     *
     * Also needed to use together with the Control-Cache header,
     * to know when to refetch data from the server.
     *
     * @see https://developers.google.com/web/fundamentals/performance/optimizing-content-efficiency/http-caching
     */
    protected function getEtagHeader(): ?string
    {
        $addEtagHeader = App::applyFilters(EngineHookNames::ADD_ETAG_HEADER, true);
        if (!$addEtagHeader) {
            return null;
        }

        $engineState = App::getEngineState();

        /**
         * The same page will have different hashes only because
         * of those random elements added each time, such as the unique_id
         * and the current_time.
         *
         * So remove these to generate the hash.
         */
        /** @var ModuleInfo */
        $moduleInfo = App::getModule(Module::class)->getInfo();
        $differentiators = array(
            $moduleInfo->getUniqueID(),
            (string) $moduleInfo->getRand(),
            (string) $moduleInfo->getTime(),
        );
        $commoncode = str_replace($differentiators, '', (string)json_encode($engineState->data));

        /**
         * Also replace all those tags with content that, even if it's different,
         * should not alter the output.
         *
         * Eg: comments-count. Because adding a comment does not delete the cache,
         * then the comments-count is allowed to be shown stale.
         * So if adding a new comment, there's no need for the user to receive the
         * "This page has been updated, click here to refresh it." notification.
         *
         * Because we already got the JSON, then remove entries of the type:
         * "userpostactivity-count":1, (if there are more elements after)
         * and
         * "userpostactivity-count":1
         *
         * Please notice: ?component=settings doesn't have 'nocache-fields'
         */
        if ($engineState->nocache_fields) {
            $commoncode = preg_replace('/"(' . implode('|', $engineState->nocache_fields) . ')":[0-9]+,?/', '', $commoncode);
        }

        // Allow plug-ins to replace their own non-needed content (eg: thumbprints, defined in Core)
        $commoncode = App::applyFilters(
            EngineHookNames::ETAG_HEADER_COMMON_CODE,
            $commoncode
        );
        return hash('md5', $commoncode);
    }

    /**
     * @return string[]
     */
    public function getExtraRoutes(): array
    {
        $engineState = App::getEngineState();

        // The extra URIs must be cached! That is because we will change the requested URI in $vars, upon which the hook to inject extra URIs (eg: for page INITIALFRAMES) will stop working
        if ($engineState->extra_routes !== null) {
            return $engineState->extra_routes;
        }

        $engineState->extra_routes = [];

        /** Only enable for an HTTP request */
        if (!App::isHTTPRequest()) {
            return $engineState->extra_routes;
        }

        if (Environment::enableExtraRoutesByParams()) {
            $engineState->extra_routes = Request::getExtraRoutes();
        }

        // Enable to add extra URLs in a fixed manner
        $engineState->extra_routes = App::applyFilters(
            EngineHookNames::EXTRA_ROUTES,
            $engineState->extra_routes
        ) ?? [];

        return $engineState->extra_routes;
    }

    /**
     * @return array{0:bool,1:?string,2:?string}
     */
    public function listExtraRouteVars(): array
    {
        $has_extra_routes = $this->getExtraRoutes() !== [];
        if ($has_extra_routes) {
            $model_instance_id = $this->getModelInstance()->getModelInstanceID();
            $currentURL = $this->getRequestHelperService()->getComponentModelCurrentURL();
            $current_uri = $currentURL !== null ? GeneralUtils::removeDomain($currentURL) : null;
        } else {
            $model_instance_id = null;
            $current_uri = null;
        }

        return array($has_extra_routes, $model_instance_id, $current_uri);
    }

    /**
     * The Feedback and Tracing Store need to be created in the
     * AppStateProvider before parsing the query, so that if it
     * has any error (eg: empty GraphQL document) it can be processed.
     *
     * As such, do not regenerate those objects, or those errors
     * will be lost.
     *
     * This will be the case for the "external" (i.e. the standard) AppThread.
     * Additional GraphQL Servers (such as "internal") will instead
     * need to initialize their own stores.
     *
     * @see layers/Engine/packages/component-model/src/State/AppStateProvider.php
     * @see layers/GraphQLByPoP/packages/graphql-server/src/Server/AbstractAttachedGraphQLServer.php
     */
    public function generateDataAndPrepareResponse(
        bool $areFeedbackAndTracingStoresAlreadyCreated,
    ): void {
        $this->executionDepth++;
        try {
            $this->doGenerateDataAndPrepareResponse($areFeedbackAndTracingStoresAlreadyCreated);
        } finally {
            $this->executionDepth--;
            if ($this->executionDepth === 0) {
                $this->resetASTNodeCaches();
            }
        }
    }

    protected function doGenerateDataAndPrepareResponse(
        bool $areFeedbackAndTracingStoresAlreadyCreated,
    ): void {
        // Create a new state
        App::generateAndStackEngineState();
        App::generateAndStackMutationResolutionStore();

        /**
         * Create the new state for the Feedback and Tracing
         * stores only if not already created (in the AppStateProvider)
         *
         * @see layers/Engine/packages/component-model/src/State/AppStateProvider.php
         */
        if (!$areFeedbackAndTracingStoresAlreadyCreated) {
            App::generateAndStackFeedbackStore();
            App::generateAndStackTracingStore();
        }

        $this->generateData();
        $this->prepareResponse();

        // Restore the previous state
        App::popEngineState();
        App::popMutationResolutionStore();

        /**
         * Because the stores had already been created, there
         * is an expectation that those objects will still be
         * there after running this method (eg: when running
         * the GraphQLServer to execute Unit tests).
         *
         * Then, in addition to popping the stores (to delete
         * their state, which has already been incorporated into
         * the response), regenerate the stores with a clean state.
         */
        App::popFeedbackStore();
        App::popTracingStore();
        if ($areFeedbackAndTracingStoresAlreadyCreated) {
            App::generateAndStackFeedbackStore();
            App::generateAndStackTracingStore();
        }
    }

    /**
     * The AST of the executed documents is not needed anymore once no
     * execution is in progress, but the type resolvers caching results
     * under its nodes keep it alive. Drop those caches, or a request
     * executing many GraphQL queries (eg: via the internal GraphQL
     * server) accumulates the AST of every one of them.
     */
    protected function resetASTNodeCaches(): void
    {
        foreach ($this->getTypeRegistry()->getTypeResolvers() as $typeResolver) {
            if (!($typeResolver instanceof ASTNodeCachingTypeResolverInterface)) {
                continue;
            }
            $typeResolver->resetASTNodeCaches();
        }
    }

    /**
     * Get the data, format it into the content, and set it
     * (and the headers) on the Response
     */
    protected function prepareResponse(): void
    {
        $data = $this->getOutputData();
        $dataStructureFormatter = $this->getDataStructureManager()->getDataStructureFormatter();
        $outputContent = $dataStructureFormatter->getOutputContent($data);

        // 3. Prepare the Response
        $response = App::getResponse();
        $response->setContent($outputContent);
        $headers = $this->getHeaders();
        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value);
        }

        // Allow to execute some action on the response
        App::doAction(
            EngineHookNames::PREPARE_RESPONSE,
            $response
        );
    }

    /**
     * @return array<string,string>
     */
    protected function getHeaders(): array
    {
        $headers = [];

        // Maybe add the ETag header
        $etagHeader = $this->getEtagHeader();
        if ($etagHeader !== null) {
            $headers['ETag'] = $etagHeader;
        }

        // Add the content type header
        $dataStructureFormatter = $this->getDataStructureManager()->getDataStructureFormatter();
        if ($contentType = $dataStructureFormatter->getContentType()) {
            $headers['Content-Type'] = $contentType;
        }

        // Allow modules to inject their own headers
        return App::applyFilters(
            EngineHookNames::HEADERS,
            $headers
        );
    }

    protected function generateData(): void
    {
        App::doAction(EngineHookNames::GENERATE_DATA_BEGINNING);

        // Reset the drain accumulators once per generateData() invocation.
        // They persist across the (one or many) processAndGenerateData()
        // calls in this loop so:
        //   - "Sequential Pass" MQE per-operation drains feed into the
        //     same accumulators (each op contributes new fields under
        //     existing object IDs without overwriting previous ops).
        //   - The cross-iteration `already_loaded_id_fields` cache spans
        //     all per-op drains so subsequent ops skip re-fetching IDs
        //     that an earlier op already loaded.
        //   - Schema/object feedback accumulates across ops so per-op
        //     errors don't get clobbered by `array_replace_recursive`'s
        //     leaf-replace semantics on `SplObjectStorage` values.
        $engineState = App::getEngineState();
        $engineState->already_loaded_id_fields = [];
        $engineState->databases = [];
        $engineState->unionTypeOutputKeyIDs = [];
        $engineState->combinedUnionTypeOutputKeyIDs = [];
        $engineState->previouslyResolvedIDFieldValues = [];
        $engineState->messages = [];
        $engineState->schemaFeedbackEntries = $engineState->objectFeedbackEntries = [
            FeedbackCategories::ERROR => [],
            FeedbackCategories::WARNING => [],
            FeedbackCategories::DEPRECATION => [],
            FeedbackCategories::NOTICE => [],
            FeedbackCategories::SUGGESTION => [],
            FeedbackCategories::LOG => [],
        ];

        // Process the request and obtain the results.
        //
        // When the "Sequential Pass" Multiple Query Execution strategy is
        // active, the API/GraphQL layer hooks the
        // MULTIPLE_QUERY_EXECUTION_SEQUENTIAL_OPERATIONS filter to provide
        // a list of operations to drain one-by-one, in topological order
        // — instead of wrapping subsequent operations in nested `self`
        // fields. Each iteration overrides the
        // `multiple-query-execution-current-operation` app-state key with
        // the operation to process, and the API processor reads it to
        // scope field collection to that operation only. The shared
        // engine state (`$engineState->data`, etc.) accumulates across
        // calls via the existing `array_replace_recursive` merge in
        // `processAndGenerateData()`.
        /** @var mixed[]|null */
        $sequentialMQEOperations = App::applyFilters(
            EngineHookNames::MULTIPLE_QUERY_EXECUTION_SEQUENTIAL_OPERATIONS,
            null
        );
        if ($sequentialMQEOperations !== null && $sequentialMQEOperations !== []) {
            $appStateManager = App::getAppStateManager();
            foreach ($sequentialMQEOperations as $sequentialMQEOperation) {
                $appStateManager->override('multiple-query-execution-current-operation', $sequentialMQEOperation);
                $this->processAndGenerateData();
            }
            $appStateManager->override('multiple-query-execution-current-operation', null);
        } else {
            $this->processAndGenerateData();
        }

        /**
         * See if there are extra URIs to be processed in this same request.
         *
         * Combine the response for each extra URI together with the original response,
         * merging all JSON objects together, but under each's URL/model_instance_id.
         *
         * To obtain the nature for each URI, we use a hack:
         * change the current URI and create a new WP object,
         * which will process the query_vars and from there obtain the nature.
         */
        if ($extra_routes = $this->getExtraRoutes()) {
            // First make a backup of the current URI to set it again later
            $currentRoute = App::getState('route');

            $appStateManager = App::getAppStateManager();

            // Process each extra URI, and merge its results with all others
            foreach ($extra_routes as $route) {
                // Reset $vars so that it gets created anew
                $appStateManager->override('route', $route);

                // Process the request with the new $vars and merge it with all other results
                $this->processAndGenerateData();
            }

            // Set the previous values back
            $appStateManager->override('route', $currentRoute);
        }

        // Format the accumulated databases/unionTypeOutputKeyIDs ONCE here.
        // Per-op processAndGenerateData() calls under SEQUENTIAL_PASS MQE
        // skip this step (otherwise they'd redo it N times, walking
        // SplObjectStorage entries that grow with each call). The
        // `array_replace_recursive` into engineState->data merges the
        // formatted output alongside whatever processAndGenerateData()
        // already wrote (componentdata, feedback, requestmeta, etc.).
        /** @var DataOutputItems[] */
        $dataoutputitems = App::getState('dataoutputitems');
        if (in_array(DataOutputItems::DATABASES, $dataoutputitems, true)) {
            $engineState = App::getEngineState();
            $engineState->data = array_replace_recursive(
                $engineState->data,
                $this->formatAccumulatedDatabasesForOutput($engineState->databases, $engineState->unionTypeOutputKeyIDs)
            );
        }

        // Add session/site meta
        $this->addSharedMeta();

        // If any formatter is passed, then format the data accordingly
        $this->formatData();

        // Keep only the data that is needed to be sent, and encode it as JSON
        $this->calculateOutputData();

        App::doAction(EngineHookNames::GENERATE_DATA_END);
    }

    protected function formatData(): void
    {
        $engineState = App::getEngineState();
        $dataStructureFormatter = $this->getDataStructureManager()->getDataStructureFormatter();
        $engineState->data = $dataStructureFormatter->getFormattedData($engineState->data);
    }

    public function calculateOutputData(): void
    {
        $engineState = App::getEngineState();
        $engineState->outputData = $this->getEncodedDataObject($engineState->data);
    }

    /**
     * Allow PoPWebPlatform_Engine to override this function
     *
     * @return array<string,mixed>
     * @param array<string,mixed> $data
     */
    protected function getEncodedDataObject(array $data): array
    {
        // Comment Leo 14/09/2018: Re-enable here:
        // if (true) {
        //     unset($data['combinedstatedata']);
        // }
        return $data;
    }

    /**
     * @return mixed[]
     */
    public function getModelPropsComponentTree(Component $component): array
    {
        /** @var ModuleConfiguration */
        $moduleConfiguration = App::getModule(Module::class)->getConfiguration();
        $useCache = $moduleConfiguration->useComponentModelCache();
        $processor = $this->getComponentProcessorManager()->getComponentProcessor($component);

        // Important: cannot use it if doing POST, because the request may have to be handled by a different block than the one whose data was cached
        // Eg: doing GET on /add-post/ will show the form BLOCK_ADDPOST_CREATE, but doing POST on /add-post/ will bring the action ACTION_ADDPOST_CREATE
        // First check if there's a cache stored
        $model_props = null;
        if ($useCache) {
            $model_props = $this->getPersistentCache()->getCacheByModelInstance(self::CACHETYPE_PROPS);
        }

        // If there is no cached one, or not using the cache, generate the props and cache it
        if ($model_props === null) {
            $model_props = [];
            $processor->initModelPropsComponentTree($component, $model_props, [], []);

            if ($useCache) {
                $this->getPersistentCache()->storeCacheByModelInstance(self::CACHETYPE_PROPS, $model_props);
            }
        }

        return $model_props;
    }

    // Notice that $props is passed by copy, this way the input $model_props and the returned $immutable_plus_request_props are different objects
    /**
     * @return array<string,mixed>
     * @param array<string,mixed> $props
     */
    public function addRequestPropsComponentTree(Component $component, array $props): array
    {
        $processor = $this->getComponentProcessorManager()->getComponentProcessor($component);

        // The input $props is the model_props. We add, on object, the mutableonrequest props, resulting in a "static + mutableonrequest" props object
        $processor->initRequestPropsComponentTree($component, $props, [], []);

        return $props;
    }

    protected function processAndGenerateData(): void
    {
        // Externalize logic into function so it can be overridden by PoP Web Platform Engine
        /** @var DataOutputItems[] */
        $dataoutputitems = App::getState('dataoutputitems');

        // From the state we know if to process static/staful content or both
        /** @var DataSourceSelectors */
        $datasourceselector = App::getState('datasourceselector');

        // Get the entry component based on the application configuration and the nature
        $component = $this->getEntryComponent();

        $engineState = App::getEngineState();

        // model_props/props are functions of (entry component, route) only — they
        // do NOT depend on the current Multiple Query Execution operation. Under
        // SEQUENTIAL_PASS MQE this method runs once per operation (often 100+);
        // walking the component tree to build model_props/props for each op is
        // pure waste. Compute once per route, reuse for every op in that route's
        // per-op loop. The cache is also valid across the extra-routes loop
        // because the route is the invalidation key.
        //
        // To make the cached values cover the *union* of all ops' fields (so
        // every per-op call finds its components in the cached map), we
        // temporarily clear the `multiple-query-execution-current-operation`
        // app-state key so the API/GraphQL component processor's
        // per-op filter falls back to "all ops". The cached values are then
        // a superset of any single op's needs.
        $currentRoute = App::getState('route');
        $needToComputeProps = !$engineState->propsHaveBeenComputed || $engineState->propsComputedForRoute !== $currentRoute;
        if ($needToComputeProps) {
            $appStateManager = App::getAppStateManager();
            $savedMQEOperation = $appStateManager->has('multiple-query-execution-current-operation')
                ? $appStateManager->get('multiple-query-execution-current-operation')
                : null;
            try {
                $appStateManager->override('multiple-query-execution-current-operation', null);
                // Static props are needed for both static/mutableonrequest operations, so build it always
                $engineState->model_props = $this->getModelPropsComponentTree($component);
                // If only getting static content, then no need to add the mutableonrequest props
                if ($datasourceselector === DataSourceSelectors::ONLYMODEL) {
                    $engineState->props = $engineState->model_props;
                } else {
                    $engineState->props = $this->addRequestPropsComponentTree($component, $engineState->model_props);
                }
                // Same lifetime as props: dataset settings are a pure function
                // of (component tree, model_props), so they're stable across
                // per-op MQE iterations within the same route. Compute once
                // for the union tree (with the per-op filter cleared above).
                if (in_array(DataOutputItems::DATASET_COMPONENT_SETTINGS, $dataoutputitems, true)) {
                    $engineState->componentDatasetSettings = $this->getComponentDatasetSettings($component, $engineState->model_props, $engineState->props);
                } else {
                    $engineState->componentDatasetSettings = [];
                }
            } finally {
                $appStateManager->override('multiple-query-execution-current-operation', $savedMQEOperation);
            }
            $engineState->propsHaveBeenComputed = true;
            $engineState->propsComputedForRoute = $currentRoute;
        }

        // Allow for extra operations (eg: calculate resources)
        App::doAction(
            EngineHookNames::PROCESS_AND_GENERATE_DATA_HELPER_CALCULATIONS,
            array(&$engineState->helperCalculations),
            $component,
            array(&$engineState->props)
        );

        $data = [];
        if (in_array(DataOutputItems::DATASET_COMPONENT_SETTINGS, $dataoutputitems, true)) {
            // Reuse the route-cached dataset settings from the props block
            // above. Each per-op call writes the same union snapshot here;
            // `array_replace_recursive` into `engineState->data` is idempotent.
            $data = array_merge($data, $engineState->componentDatasetSettings);
        }

        // Use the EngineState-resident feedback accumulators (initialized
        // by-reference here so the rest of this method can use the same
        // local-variable names as before). They live on EngineState rather
        // than as locals because they are shared across the (one or many)
        // processAndGenerateData() calls within a single generateData() —
        // notably under "Sequential Pass" MQE, where each op's feedback
        // contributes to the same response. The leaves are SplObjectStorage,
        // which `array_replace_recursive` would otherwise clobber instead
        // of merging across calls. (The initial reset happens once per
        // generateData() — not per call — see generateData().)
        $schemaFeedbackEntries = &$engineState->schemaFeedbackEntries;
        $objectFeedbackEntries = &$engineState->objectFeedbackEntries;

        // Comment Leo 20/01/2018: we must first initialize all the settings, and only later add the data.
        // That is because calculating the data may need the values from the settings. Eg: for the resourceLoader,
        // calculating $loadingframe_resources needs to know all the Handlebars templates from the sitemapping as to generate file "resources.js",
        // which is done through an action, called through getData()
        // Data = objectIDs (data-ids) + feedback + database
        if (
            in_array(DataOutputItems::COMPONENT_DATA, $dataoutputitems, true)
            || in_array(DataOutputItems::DATABASES, $dataoutputitems, true)
        ) {
            $data = array_merge(
                $data,
                $this->getComponentData($component, $engineState->model_props, $engineState->props)
            );

            if (in_array(DataOutputItems::DATABASES, $dataoutputitems, true)) {
                // The drain accumulators live on EngineState so that multiple
                // `processAndGenerateData()` calls within one `generateData()`
                // (under the "Sequential Pass" Multiple Query Execution
                // strategy) accumulate into the SAME store. They are
                // initialized in `getComponentData()` alongside the other
                // per-pass state that resets at request start.
                //
                // We CANNOT use locals here and merge per-call into
                // `engineState->data` via `array_replace_recursive`, because
                // the database structure has SplObjectStorage at its leaves
                // (one per object id), and `array_replace_recursive` treats
                // objects as leaves — replacing instead of merging the per-op
                // contributions.

                // Reset $nocache_fields once per pass; generateDatabases() may
                // be called multiple times (MQE per-operation drains) and must
                // not reset between drains.
                $engineState->nocache_fields = [];

                $this->generateDatabases(
                    $schemaFeedbackEntries,
                    $objectFeedbackEntries,
                    $engineState->databases,
                    $engineState->unionTypeOutputKeyIDs,
                    $engineState->combinedUnionTypeOutputKeyIDs,
                    $engineState->previouslyResolvedIDFieldValues,
                    $engineState->messages,
                );

                // The databases/unionTypeOutputKeyIDs aren't formatted into
                // `$data` here. Each per-op MQE drain would otherwise re-walk
                // the cumulative accumulators and produce only the LAST
                // call's output as part of the response. Instead,
                // `generateData()` formats once after every per-op /
                // extra-routes call has finished (see the
                // `formatAccumulatedDatabasesForOutput()` call there),
                // saving ~N redundant format passes for an N-op query.
            }
        }

        /**
         * Add the feedback into the output:
         * errors, warnings, deprecations, notices, logs and suggestions.
         */
        $data = $this->getFeedbackEntryManager()->combineAndAddFeedbackEntries(
            $data,
            $schemaFeedbackEntries,
            $objectFeedbackEntries,
        );

        list($has_extra_routes, $model_instance_id, $current_uri) = $this->listExtraRouteVars();

        if (
            in_array(DataOutputItems::META, $dataoutputitems, true)
        ) {
            // Also add the request, session and site meta.
            // IMPORTANT: Call these methods after doing ->getComponentData, since the background_urls and other info is calculated there and printed here
            if ($requestmeta = $this->getRequestMeta()) {
                $data['requestmeta'] = $has_extra_routes ? array($current_uri => $requestmeta) : $requestmeta;
            }
        }

        // Comment Leo 14/09/2018: Re-enable here:
        // // Combine the statelessdata and mutableonrequestdata objects
        // if ($data['componentsettings'] ?? null) {

        //     $data['componentsettings']['combinedstate'] = array_merge_recursive(
        //         $data['componentsettings']['immutable'] ?? []
        //         $data['componentsettings']['mutableonmodel'] ?? []
        //         $data['componentsettings']['mutableonrequest'] ?? [],
        //     );
        // }
        // if ($data['componentdata'] ?? null) {

        //     $data['componentdata']['combinedstate'] = array_merge_recursive(
        //         $data['componentdata']['immutable'] ?? []
        //         $data['componentdata']['mutableonmodel'] ?? []
        //         $data['componentdata']['mutableonrequest'] ?? [],
        //     );
        // }
        // if ($data['datasetcomponentdata'] ?? null) {

        //     $data['datasetcomponentdata']['combinedstate'] = array_merge_recursive(
        //         $data['datasetcomponentdata']['immutable'] ?? []
        //         $data['datasetcomponentdata']['mutableonmodel'] ?? []
        //         $data['datasetcomponentdata']['mutableonrequest'] ?? [],
        //     );
        // }

        // Do array_replace_recursive because it may already contain data from doing 'extra-uris'
        $engineState->data = array_replace_recursive(
            $engineState->data,
            $data
        );
    }

    protected function addSharedMeta(): void
    {
        // Externalize logic into function so it can be overridden by PoP Web Platform Engine
        /** @var DataOutputItems[] */
        $dataoutputitems = App::getState('dataoutputitems');

        if (
            in_array(DataOutputItems::META, $dataoutputitems, true)
        ) {
            $engineState = App::getEngineState();

            // Also add the request, session and site meta.
            // IMPORTANT: Call these methods after doing ->getComponentData, since the background_urls and other info is calculated there and printed here
            // If it has extra-uris, pass along this information, so that the client can fetch the setting from under $model_instance_id ("mutableonmodel") and $uri ("mutableonrequest")
            if ($this->getExtraRoutes()) {
                $engineState->data['requestmeta'][ConstantsResponse::MULTIPLE_ROUTES] = true;
            }
            if ($sitemeta = $this->getSiteMeta()) {
                $engineState->data['sitemeta'] = $sitemeta;
            }

            if (in_array(DataOutputItems::SESSION, $dataoutputitems, true)) {
                if ($sessionmeta = $this->getSessionMeta()) {
                    $engineState->data['sessionmeta'] = $sessionmeta;
                }
            }
        }
    }

    /**
     * @return array<string,mixed>
     * @param array<string,mixed> $model_props
     * @param array<string,mixed> $props
     */
    public function getComponentDatasetSettings(Component $component, array $model_props, array &$props): array
    {
        $ret = [];
        /** @var ModuleConfiguration */
        $moduleConfiguration = App::getModule(Module::class)->getConfiguration();
        $useCache = $moduleConfiguration->useComponentModelCache();
        $processor = $this->getComponentProcessorManager()->getComponentProcessor($component);
        $engineState = App::getEngineState();

        // From the state we know if to process static/staful content or both
        /** @var DataOutputModes */
        $dataoutputmode = App::getState('dataoutputmode');

        // First check if there's a cache stored
        $immutable_datasetsettings = null;
        if ($useCache) {
            $immutable_datasetsettings = $this->getPersistentCache()->getCacheByModelInstance(self::CACHETYPE_IMMUTABLEDATASETSETTINGS);
        }

        // If there is no cached one, generate the configuration and cache it
        $engineState->cachedsettings = false;
        if ($immutable_datasetsettings !== null) {
            $engineState->cachedsettings = true;
        } else {
            $immutable_datasetsettings = $processor->getImmutableSettingsDatasetcomponentTree($component, $model_props);

            if ($useCache) {
                $this->getPersistentCache()->storeCacheByModelInstance(self::CACHETYPE_IMMUTABLEDATASETSETTINGS, $immutable_datasetsettings);
            }
        }

        // If there are multiple URIs, then the results must be returned under the corresponding $model_instance_id for "mutableonmodel", and $url for "mutableonrequest"
        list($has_extra_routes, $model_instance_id, $current_uri) = $this->listExtraRouteVars();

        if ($dataoutputmode === DataOutputModes::SPLITBYSOURCES) {
            if ($immutable_datasetsettings) {
                $ret['datasetcomponentsettings']['immutable'] = $immutable_datasetsettings;
            }
        } elseif ($dataoutputmode === DataOutputModes::COMBINED) {
            // If everything is combined, then it belongs under "mutableonrequest"
            if ($combined_datasetsettings = $immutable_datasetsettings) {
                $ret['datasetcomponentsettings'] = $has_extra_routes ? array($current_uri => $combined_datasetsettings) : $combined_datasetsettings;
            }
        }

        return $ret;
    }

    /**
     * @return array<string,mixed>
     */
    public function getRequestMeta(): array
    {
        /** @var ModuleInfo */
        $moduleInfo = App::getModule(Module::class)->getInfo();
        $entryComponent = $this->getEntryComponent();
        $meta = array(
            ConstantsResponse::ENTRY_COMPONENT => $entryComponent->name,
            ConstantsResponse::UNIQUE_ID => $moduleInfo->getUniqueID(),
            'modelinstanceid' => $this->getModelInstance()->getModelInstanceID(),
        );

        if (App::isHTTPRequest()) {
            $meta[ConstantsResponse::URL] = $this->getRequestHelperService()->getComponentModelCurrentURL();
        }

        $engineState = App::getEngineState();
        if ($engineState->backgroundload_urls) {
            $meta[ConstantsResponse::BACKGROUND_LOAD_URLS] = $engineState->backgroundload_urls;
        };

        // Starting from what components must do the rendering. Allow for empty arrays (eg: componentPaths[]=somewhatevervalue)
        $not_excluded_component_sets = $this->getComponentFilterManager()->getNotExcludedComponentSets();
        if ($not_excluded_component_sets !== null) {
            $componentHelpers = $this->getComponentHelpers();

            // Print the settings id of each component. Then, a component can feed data to another one by sharing the same settings id (eg: self::COMPONENT_BLOCK_USERAVATAR_EXECUTEUPDATE and PoP_UserAvatarProcessors_Module_Processor_UserBlocks::COMPONENT_BLOCK_USERAVATAR_UPDATE)
            $filteredsettings = [];
            foreach ($not_excluded_component_sets as $components) {
                $filteredsettings[] = array_map(
                    $componentHelpers->getComponentOutputName(...),
                    $components
                );
            }
            $meta['filteredcomponents'] = $filteredsettings;
        }

        return App::applyFilters(
            EngineHookNames::REQUEST_META,
            $meta
        );
    }

    /**
     * @return array<string,mixed>
     */
    public function getSessionMeta(): array
    {
        return App::applyFilters(
            EngineHookNames::SESSION_META,
            []
        );
    }

    /**
     * Function to override by the ConfigurationComponentModel
     */
    protected function addSiteMeta(): bool
    {
        return true;
    }
    /**
     * @return array<string,mixed>
     */
    public function getSiteMeta(): array
    {
        $meta = [];
        if ($this->addSiteMeta()) {
            $meta[Params::VERSION] = $this->getApplicationInfo()->getVersion();
            /** @var DataOutputModes */
            $dataoutputmode = App::getState('dataoutputmode');
            /** @var DatabasesOutputModes */
            $dboutputmode = App::getState('dboutputmode');
            $meta[Params::DATAOUTPUTMODE] = $dataoutputmode->value;
            $meta[Params::DATABASESOUTPUTMODE] = $dboutputmode->value;

            if (App::getState('mangled')) {
                $meta[DefinitionsParams::MANGLED] = App::getState('mangled');
            }

            // Tell the front-end: are the results from the cache? Needed for the editor, to initialize it since WP will not execute the code
            $engineState = App::getEngineState();
            if (!is_null($engineState->cachedsettings)) {
                $meta['cachedsettings'] = $engineState->cachedsettings;
            };
        }
        return App::applyFilters(
            EngineHookNames::SITE_META,
            $meta
        );
    }

    /**
     * @param array<string,array{relationalTypeResolver: RelationalTypeResolverInterface, idFieldSet: array<string|int,EngineIterationFieldSet>}> $relationalTypeOutputKeyIDFieldSets
     * @param array<string|int> $ids
     * @param ComponentFieldNodeInterface[] $directComponentFieldNodes
     * @param SplObjectStorage<ComponentFieldNodeInterface,ComponentFieldNodeInterface[]> $conditionalComponentFieldNodesSplObjectStorage
     */
    private function combineIDsDatafields(
        array &$relationalTypeOutputKeyIDFieldSets,
        RelationalTypeResolverInterface $relationalTypeResolver,
        string $relationalTypeOutputKey,
        array $ids,
        array $directComponentFieldNodes,
        SplObjectStorage $conditionalComponentFieldNodesSplObjectStorage
    ): void {
        $relationalTypeOutputKeyIDFieldSets[$relationalTypeOutputKey] ??= [
            self::DATA_PROP_RELATIONAL_TYPE_RESOLVER => $relationalTypeResolver,
            self::DATA_PROP_ID_FIELD_SET => [],
        ];
        foreach ($ids as $id) {
            /** @var EngineIterationFieldSet */
            $engineIterationFieldSet = $relationalTypeOutputKeyIDFieldSets[$relationalTypeOutputKey][self::DATA_PROP_ID_FIELD_SET][$id]
                ?? new EngineIterationFieldSet(
                    array_map(
                        fn (ComponentFieldNodeInterface $componentFieldNode) => $componentFieldNode->getField(),
                        $this->getDBObjectMandatoryFields()
                    )
                );

            // Add the 'direct' fields
            $engineIterationFieldSet->addFields(
                array_map(
                    fn (ComponentFieldNodeInterface $componentFieldNode) => $componentFieldNode->getField(),
                    $directComponentFieldNodes
                )
            );

            /**
             * Add the 'conditional' fields, as an array with this format:
             *
             *   Key: condition field
             *   Value: the list of conditional fields to load
             *          if the condition one is successful (eg: if it's `true`)
             */
            foreach ($conditionalComponentFieldNodesSplObjectStorage as $conditionComponentFieldNode) {
                /** @var ComponentFieldNodeInterface $conditionComponentFieldNode */
                $conditionalFields = $conditionalComponentFieldNodesSplObjectStorage[$conditionComponentFieldNode];
                /** @var ComponentFieldNodeInterface[] $conditionalFields */
                $conditionField = $conditionComponentFieldNode->getField();
                $conditionalComponentFieldNodes = [];
                foreach ($conditionalFields as $conditionalField) {
                    /** @var ComponentFieldNodeInterface $conditionalField */
                    $conditionalComponentFieldNodes[] = $conditionalField;
                }
                $engineIterationFieldSet->conditionalFields[$conditionField] = array_merge(
                    $engineIterationFieldSet->conditionalFields[$conditionField] ??= [],
                    array_map(
                        fn (ComponentFieldNodeInterface $componentFieldNode) => $componentFieldNode->getField(),
                        $conditionalComponentFieldNodes
                    )
                );
            }
            $relationalTypeOutputKeyIDFieldSets[$relationalTypeOutputKey][self::DATA_PROP_ID_FIELD_SET][$id] = $engineIterationFieldSet;
        }
    }

    /**
     * If any field must be retrieved always (eg: the object ID
     * must always be displayed in the client) then add it here.
     *
     * @return ComponentFieldNodeInterface[]
     */
    protected function getDBObjectMandatoryFields(): array
    {
        return [];
    }

    /**
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>> $database
     * @param array<string|int,SplObjectStorage<FieldInterface,mixed>> $dataItems
     */
    private function doAddDatasetToDatabase(
        array &$database,
        string $typeOutputKey,
        array $dataItems
    ): void {
        /**
         * Save in the database under the corresponding database-key.
         * This way, different dataloaders, like 'list-users' and 'author',
         * can both save their results under database key 'users'
         */
        if (!isset($database[$typeOutputKey])) {
            $database[$typeOutputKey] = $dataItems;
            return;
        }

        foreach ($dataItems as $id => $dbobject_values) {
            /** @var SplObjectStorage<FieldInterface,mixed> */
            $dbIDFieldValues = $database[$typeOutputKey][$id] ?? new SplObjectStorage();
            $dbIDFieldValues->addAll($dbobject_values);
            $database[$typeOutputKey][$id] = $dbIDFieldValues;
        }
    }

    /**
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>> $database
     * @param array<string|int,SplObjectStorage<FieldInterface,mixed>> $dataItems
     * @param array<string|int,object> $idObjects
     */
    private function addDatasetToDatabase(
        array &$database,
        RelationalTypeResolverInterface $relationalTypeResolver,
        string $typeOutputKey,
        array $dataItems,
        array $idObjects,
        bool $addEntryIfError = false,
    ): void {
        // Do not create the database key entry when there are no items, or it produces an error when deep merging the database object in the webplatform with that from the response
        if (!$dataItems) {
            return;
        }

        $isUnionTypeResolver = $relationalTypeResolver instanceof UnionTypeResolverInterface;
        if ($isUnionTypeResolver) {
            /** @var UnionTypeResolverInterface $relationalTypeResolver */
            // Get the actual type for each entity, and add the entry there
            $targetObjectTypeResolverNameTypeResolvers = $targetObjectTypeResolverNameDataItems = $targetObjectTypeResolverNameTypeOutputKeys = [];
            $noTargetObjectTypeResolverDataItems = [];
            foreach ($dataItems as $objectID => $dataItem) {
                // Obtain the type of the object
                $exists = false;
                if ($object = $idObjects[$objectID] ?? null) {
                    $targetObjectTypeResolver = $relationalTypeResolver->getTargetObjectTypeResolver($object);
                    if ($targetObjectTypeResolver !== null) {
                        $exists = true;
                        // The ID will contain the type. Remove it
                        list(
                            $objectTypeOutputKey,
                            $objectID
                        ) = UnionTypeHelpers::extractObjectTypeAndID($objectID);

                        $targetObjectTypeResolverName = $targetObjectTypeResolver->getNamespacedTypeName();
                        $targetObjectTypeResolverNameTypeResolvers[$targetObjectTypeResolverName] = $targetObjectTypeResolver;
                        $targetObjectTypeResolverNameTypeOutputKeys[$targetObjectTypeResolverName] = $objectTypeOutputKey;
                        $targetObjectTypeResolverNameDataItems[$targetObjectTypeResolverName][$objectID] = $dataItem;
                    }
                }
                if (!$exists && $addEntryIfError) {
                    // If the UnionTypeResolver doesn't have a type to process the dataItem, show the error under its own ID
                    $noTargetObjectTypeResolverDataItems[$objectID] = $dataItem;
                }
            }
            foreach ($targetObjectTypeResolverNameDataItems as $targetObjectTypeResolverName => $convertedDataItems) {
                $targetObjectTypeResolver = $targetObjectTypeResolverNameTypeResolvers[$targetObjectTypeResolverName];
                $targetObjectTypeOutputKey = $targetObjectTypeResolverNameTypeOutputKeys[$targetObjectTypeResolverName];
                $this->addDatasetToDatabase($database, $targetObjectTypeResolver, $targetObjectTypeOutputKey, $convertedDataItems, $idObjects, $addEntryIfError);
            }
            // Add the errors under the UnionTypeResolver key
            if ($noTargetObjectTypeResolverDataItems) {
                $this->doAddDatasetToDatabase($database, $typeOutputKey, $noTargetObjectTypeResolverDataItems);
            }
            return;
        }
        $this->doAddDatasetToDatabase($database, $typeOutputKey, $dataItems);
    }

    /**
     * @return mixed[]
     * @param array<string,mixed> $props
     */
    protected function getInterreferencedComponentFullPaths(Component $component, array &$props): array
    {
        $paths = [];
        $this->addInterreferencedComponentFullPaths($paths, [], $component, $props);
        return $paths;
    }

    /**
     * @param array<string,mixed> $paths
     * @param Component[] $component_path
     * @param array<string,mixed> $props
     */
    private function addInterreferencedComponentFullPaths(
        array &$paths,
        array $component_path,
        Component $component,
        array &$props
    ): void {
        $processor = $this->getComponentProcessorManager()->getComponentProcessor($component);
        $componentFullName = $this->getComponentHelpers()->getComponentFullName($component);

        // If componentPaths is provided, and we haven't reached the destination component yet, then do not execute the function at this level
        if (!$this->getComponentFilterManager()->excludeSubcomponent($component, $props)) {
            // If the current component loads data, then add its path to the list
            if ($interreferenced_componentPath = $processor->getDataFeedbackInterreferencedComponentPath($component, $props)) {
                $referenced_componentPath = $this->getComponentPathHelpers()->stringifyComponentPath($interreferenced_componentPath);
                $paths[$referenced_componentPath] = $paths[$referenced_componentPath] ?? [];
                $paths[$referenced_componentPath][] = array_merge(
                    $component_path,
                    array(
                        $component
                    )
                );
            }
        }

        $subcomponent_path = array_merge(
            $component_path,
            array(
                $component,
            )
        );

        // Propagate to its inner components
        $subcomponents = $processor->getAllSubcomponents($component);
        $subcomponents = $this->getComponentFilterManager()->removeExcludedSubcomponents($component, $subcomponents);

        // This function must be called always, to register matching components into requestmeta.filtercomponents even when the component has no subcomponents
        $this->getComponentFilterManager()->prepareForPropagation($component, $props);
        foreach ($subcomponents as $subcomponent) {
            $this->addInterreferencedComponentFullPaths($paths, $subcomponent_path, $subcomponent, $props[$componentFullName][Props::SUBCOMPONENTS]);
        }
        $this->getComponentFilterManager()->restoreFromPropagation($component, $props);
    }

    /**
     * @return array<Component[]>
     * @param array<string,mixed> $props
     */
    protected function getDataloadingComponentFullPaths(Component $component, array &$props): array
    {
        $paths = [];
        $this->addDataloadingComponentFullPaths($paths, [], $component, $props);
        return $paths;
    }

    /**
     * @param array<Component[]> $paths
     * @param Component[] $component_path
     * @param array<string,mixed> $props
     */
    private function addDataloadingComponentFullPaths(
        array &$paths,
        array $component_path,
        Component $component,
        array &$props
    ): void {
        $processor = $this->getComponentProcessorManager()->getComponentProcessor($component);
        $componentFullName = $this->getComponentHelpers()->getComponentFullName($component);

        // If componentPaths is provided, and we haven't reached the destination component yet, then do not execute the function at this level
        if (!$this->getComponentFilterManager()->excludeSubcomponent($component, $props)) {
            // If the current component loads data, then add its path to the list
            if ($processor->doesComponentLoadData($component)) {
                $paths[] = array_merge(
                    $component_path,
                    array(
                        $component
                    )
                );
            }
        }

        $subcomponent_path = array_merge(
            $component_path,
            array(
                $component,
            )
        );

        // Propagate to its inner components
        $subcomponents = $processor->getAllSubcomponents($component);
        $subcomponents = $this->getComponentFilterManager()->removeExcludedSubcomponents($component, $subcomponents);

        // This function must be called always, to register matching components into requestmeta.filtercomponents even when the component has no subcomponents
        $this->getComponentFilterManager()->prepareForPropagation($component, $props);
        foreach ($subcomponents as $subcomponent) {
            $this->addDataloadingComponentFullPaths($paths, $subcomponent_path, $subcomponent, $props[$componentFullName][Props::SUBCOMPONENTS]);
        }
        $this->getComponentFilterManager()->restoreFromPropagation($component, $props);
    }

    /**
     * @param mixed[] $array
     * @param Component[] $component_path
     */
    protected function assignValueForComponent(
        array &$array,
        array $component_path,
        Component $component,
        string $key,
        mixed $value,
    ): void {
        /** @var ModuleInfo */
        $moduleInfo = App::getModule(Module::class)->getInfo();
        $subcomponentsOutputProperty = $moduleInfo->getSubcomponentsOutputProperty();
        $array_pointer = &$array;
        $componentHelpers = $this->getComponentHelpers();
        foreach ($component_path as $subcomponent) {
            // Notice that when generating the array for the response, we don't use $component anymore, but $componentOutputName
            $subcomponentOutputName = $componentHelpers->getComponentOutputName($subcomponent);

            // If the path doesn't exist, create it
            if (!isset($array_pointer[$subcomponentOutputName][$subcomponentsOutputProperty])) {
                $array_pointer[$subcomponentOutputName][$subcomponentsOutputProperty] = [];
            }

            // The pointer is the location in the array where the value will be set
            $array_pointer = &$array_pointer[$subcomponentOutputName][$subcomponentsOutputProperty];
        }

        $componentOutputName = $componentHelpers->getComponentOutputName($component);
        $array_pointer[$componentOutputName][$key] = $value;
    }

    /**
     * @param CheckpointInterface[] $checkpoints
     */
    public function validateCheckpoints(array $checkpoints): ?FeedbackItemResolution
    {
        /**
         * Iterate through the list of all checkpoints, process all of them,
         * if any produces an error, already return it
         */
        foreach ($checkpoints as $checkpoint) {
            $feedbackItemResolution = $checkpoint->validateCheckpoint();
            if ($feedbackItemResolution !== null) {
                return $feedbackItemResolution;
            }
        }

        return null;
    }

    /**
     * @param Component[] $component_path
     */
    protected function getComponentPathKey(array $component_path, Component $component): string
    {
        $componentFullName = $this->getComponentHelpers()->getComponentFullName($component);
        return $componentFullName . '-' . implode('.', array_map(fn (Component $component) => $component->asString(), $component_path));
    }

    // This function is not private, so it can be accessed by the automated emails to regenerate the html for each user
    /**
     * @return array<string,mixed[]>
     * @param array<string,mixed> $root_model_props
     * @param array<string,mixed> $root_props
     */
    public function getComponentData(Component $root_component, array $root_model_props, array $root_props): array
    {
        $engineState = App::getEngineState();

        // From the state we know if to process static/staful content or both
        /** @var DataSourceSelectors */
        $datasourceselector = App::getState('datasourceselector');
        /** @var DataOutputModes */
        $dataoutputmode = App::getState('dataoutputmode');
        /** @var DataOutputItems[] */
        $dataoutputitems = App::getState('dataoutputitems');
        $add_meta = in_array(DataOutputItems::META, $dataoutputitems, true);
        $add_componentdata = in_array(DataOutputItems::COMPONENT_DATA, $dataoutputitems, true);

        $immutable_componentdata = $mutableonmodel_componentdata = $mutableonrequest_componentdata = [];
        $immutable_datasetcomponentdata = $mutableonmodel_datasetcomponentdata = $mutableonrequest_datasetcomponentdata = [];
        if ($add_meta) {
            $immutable_datasetcomponentmeta = $mutableonmodel_datasetcomponentmeta = $mutableonrequest_datasetcomponentmeta = [];
        }
        $engineState->dbdata = [];

        // Save all the BACKGROUND_LOAD urls to send back to the browser, to load immediately again (needed to fetch non-cacheable data-fields)
        $engineState->backgroundload_urls = [];

        // Load under global key (shared by all pagesections / blocks)
        $engineState->relationalTypeOutputKeyIDFieldSets = [];

        // Note: the drain accumulators (already_loaded_id_fields, databases,
        // unionTypeOutputKeyIDs, etc.) are NOT reset here — they reset once
        // per `generateData()` call, so they persist across:
        //   - the per-operation processAndGenerateData() calls under MQE
        //     "Sequential Pass" (where accumulation across ops is required
        //     for correct response merging),
        //   - the extra-routes processAndGenerateData() calls (where it's
        //     also harmless because each call's `array_replace_recursive`
        //     into `engineState->data` writes the complete snapshot).

        // Allow PoP UserState to add the lazy-loaded userstate data triggers
        App::doAction(
            EngineHookNames::ENGINE_ITERATION_START,
            $root_component,
            array(&$root_model_props),
            array(&$root_props),
            array(&$engineState->helperCalculations),
            $this
        );

        /** @var ModuleConfiguration */
        $moduleConfiguration = App::getModule(Module::class)->getConfiguration();
        $useCache = $moduleConfiguration->useComponentModelCache();
        $root_processor = $this->getComponentProcessorManager()->getComponentProcessor($root_component);

        // First check if there's a cache stored
        $immutable_data_properties = $mutableonmodel_data_properties = null;
        if ($useCache) {
            $immutable_data_properties = $this->getPersistentCache()->getCacheByModelInstance(self::CACHETYPE_STATICDATAPROPERTIES);
            $mutableonmodel_data_properties = $this->getPersistentCache()->getCacheByModelInstance(self::CACHETYPE_STATEFULDATAPROPERTIES);
        }

        // If there is no cached one, generate the props and cache it
        if ($immutable_data_properties === null) {
            $immutable_data_properties = $root_processor->getImmutableDataPropertiesDatasetcomponentTree($root_component, $root_model_props);
            if ($useCache) {
                $this->getPersistentCache()->storeCacheByModelInstance(self::CACHETYPE_STATICDATAPROPERTIES, $immutable_data_properties);
            }
        }
        if ($mutableonmodel_data_properties === null) {
            $mutableonmodel_data_properties = $root_processor->getMutableonmodelDataPropertiesDatasetcomponentTree($root_component, $root_model_props);
            if ($useCache) {
                $this->getPersistentCache()->storeCacheByModelInstance(self::CACHETYPE_STATEFULDATAPROPERTIES, $mutableonmodel_data_properties);
            }
        }

        $model_data_properties = array_merge_recursive(
            $immutable_data_properties,
            $mutableonmodel_data_properties
        );

        if ($datasourceselector === DataSourceSelectors::ONLYMODEL) {
            $root_data_properties = $model_data_properties;
        } else {
            $mutableonrequest_data_properties = $root_processor->getMutableonrequestDataPropertiesDatasetcomponentTree($root_component, $root_props);
            $root_data_properties = array_merge_recursive(
                $model_data_properties,
                $mutableonrequest_data_properties
            );
        }

        // Get the list of all components which calculate their data feedback using another component's results
        $interreferenced_componentfullpaths = $this->getInterreferencedComponentFullPaths($root_component, $root_props);

        // Get the list of all components which load data, as a list of the component path starting from the top element (the entry component)
        $component_fullpaths = $this->getDataloadingComponentFullPaths($root_component, $root_props);

        /** @var ModuleInfo */
        $moduleInfo = App::getModule(Module::class)->getInfo();
        $subcomponentsOutputProperty = $moduleInfo->getSubcomponentsOutputProperty();

        $componentPathManager = $this->getComponentPathManager();
        $componentHelpers = $this->getComponentHelpers();
        $componentProcessorManager = $this->getComponentProcessorManager();
        $componentPathHelpers = $this->getComponentPathHelpers();

        // The components below are already included, so tell the filtermanager to not validate if they must be excluded or not
        $this->getComponentFilterManager()->setNeverExclude(true);
        foreach ($component_fullpaths as $component_path) {
            // The component is the last element in the path.
            // Notice that the component is removed from the path, providing the path to all its properties
            $component = array_pop($component_path);
            /** @var Component $component */
            $componentFullName = $componentHelpers->getComponentFullName($component);

            // Artificially set the current path on the path manager. It will be needed in getDatasetmeta, which calls getDataloadSource, which needs the current path
            $componentPathManager->setPropagationCurrentPath($component_path);

            // Data Properties: assign by reference, so that changes to this variable are also performed in the original variable
            $data_properties = &$root_data_properties;
            foreach ($component_path as $subcomponent) {
                $subcomponentFullName = $componentHelpers->getComponentFullName($subcomponent);
                $data_properties = &$data_properties[$subcomponentFullName][$subcomponentsOutputProperty];
            }
            $data_properties = &$data_properties[$componentFullName][DataLoading::DATA_PROPERTIES];
            /** @var DataSources|null */
            $datasource = $data_properties[DataloadingConstants::DATASOURCE] ?? null;

            // If we are only requesting data from the model alone, and this dataloading component depends on mutableonrequest, then skip it
            if ($datasourceselector === DataSourceSelectors::ONLYMODEL && $datasource === DataSources::MUTABLEONREQUEST) {
                continue;
            }

            // Load data if the property Skip Data Load is not true
            $load_data = !isset($data_properties[DataloadingConstants::SKIPDATALOAD]) || !$data_properties[DataloadingConstants::SKIPDATALOAD];

            // ------------------------------------------
            // Checkpoint validation
            // ------------------------------------------
            // Load data if the checkpoint did not fail
            $dataaccess_checkpoint_validation = null;
            if ($load_data && $checkpoints = ($data_properties[DataLoading::DATA_ACCESS_CHECKPOINTS] ?? null)) {
                // Check if the component fails checkpoint validation. If so, it must not load its data or execute the componentMutationResolverBridge
                $dataaccess_checkpoint_validation = $this->validateCheckpoints($checkpoints);
                $load_data = $dataaccess_checkpoint_validation !== null;
            }

            // The $props is directly moving the array to the corresponding path
            $props = &$root_props;
            $model_props = &$root_model_props;
            foreach ($component_path as $subcomponent) {
                $subcomponentFullName = $componentHelpers->getComponentFullName($subcomponent);
                $props = &$props[$subcomponentFullName][Props::SUBCOMPONENTS];
                $model_props = &$model_props[$subcomponentFullName][Props::SUBCOMPONENTS];
            }

            $component_props = null;
            if (
                in_array(
                    $datasource,
                    array(
                    DataSources::IMMUTABLE,
                    DataSources::MUTABLEONMODEL,
                    ),
                    true
                )
            ) {
                $component_props = &$model_props;
            } elseif ($datasource === DataSources::MUTABLEONREQUEST) {
                $component_props = &$props;
            }

            $processor = $componentProcessorManager->getComponentProcessor($component);

            // The component path key is used for storing temporary results for later retrieval
            $component_path_key = $this->getComponentPathKey($component_path, $component);

            // If data is not loaded, then an empty array will be saved for the dbobject ids
            $dataset_meta = $objectIDs = $typeDBObjectIDs = $objectIDOrIDs = $typeDBObjectIDOrIDs = [];
            $mutation_checkpoint_validation = $executed = $relationalTypeOutputKey = null;
            if ($load_data) {
                // ------------------------------------------
                // Action Executers
                // ------------------------------------------
                // Allow to plug-in functionality here (eg: form submission)
                // Execute at the very beginning, so the result of the execution can also be fetched later below
                // (Eg: creation of a new location => retrieving its data / Adding a new comment)
                // Pass data_properties so these can also be modified (eg: set id of newly created Location)
                $componentMutationResolverBridge = $processor->getComponentMutationResolverBridge($component);
                if ($componentMutationResolverBridge !== null && $processor->shouldExecuteMutation($component, $props)) {
                    // Validate that the actionexecution must be triggered through its own checkpoints
                    $execute = true;
                    $mutation_checkpoint_validation = null;
                    if ($mutation_checkpoints = $data_properties[DataLoading::ACTION_EXECUTION_CHECKPOINTS] ?? null) {
                        // Check if the component fails checkpoint validation. If so, it must not load its data or execute the componentMutationResolverBridge
                        $mutation_checkpoint_validation = $this->validateCheckpoints($mutation_checkpoints);
                        $execute = $mutation_checkpoint_validation !== null;
                    }
                    if ($execute) {
                        $executed = $componentMutationResolverBridge->executeMutation($data_properties);
                    }
                }

                // Allow components to change their data_properties based on the actionexecution of previous components.
                $processor->prepareDataPropertiesAfterMutationExecution($component, $component_props, $data_properties);

                // Re-calculate $data_load, it may have been changed by `prepareDataPropertiesAfterMutationExecution`
                $load_data = !isset($data_properties[DataloadingConstants::SKIPDATALOAD]) || !$data_properties[DataloadingConstants::SKIPDATALOAD];
                if ($load_data) {
                    /** @var RelationalTypeResolverInterface */
                    $relationalTypeResolver = $processor->getRelationalTypeResolver($component);
                    $isUnionTypeResolver = $relationalTypeResolver instanceof UnionTypeResolverInterface;
                    $relationalTypeOutputKey = $relationalTypeResolver->getTypeOutputKey();
                    // ------------------------------------------
                    // Data Properties Query Args: add mutableonrequest data
                    // ------------------------------------------
                    // Execute and get the ids and the meta
                    $objectIDOrIDs = $processor->getObjectIDOrIDs($component, $component_props, $data_properties);
                    // To simplify the logic, deal with arrays only
                    if ($objectIDOrIDs === null) {
                        $objectIDOrIDs = [];
                    }
                    /** @var string|int|array<string|int> $objectIDOrIDs */

                    // If the type is union, we must add the type to each object
                    $typeDBObjectIDOrIDs = $isUnionTypeResolver ?
                        $relationalTypeResolver->getQualifiedDBObjectIDOrIDs($objectIDOrIDs)
                        : $objectIDOrIDs;

                    $objectIDs = is_array($objectIDOrIDs) ? $objectIDOrIDs : array($objectIDOrIDs);
                    $typeDBObjectIDs = is_array($typeDBObjectIDOrIDs) ? $typeDBObjectIDOrIDs : array($typeDBObjectIDOrIDs);

                    // Store the ids under $data under key dataload_name => id
                    $directComponentFieldNodes = $data_properties[DataProperties::DIRECT_COMPONENT_FIELD_NODES] ?? [];
                    $conditionalComponentFieldNodesSplObjectStorage = $data_properties[DataProperties::CONDITIONAL_COMPONENT_FIELD_NODES] ?? new SplObjectStorage();
                    $this->combineIDsDatafields(
                        $engineState->relationalTypeOutputKeyIDFieldSets,
                        $relationalTypeResolver,
                        $relationalTypeOutputKey,
                        $typeDBObjectIDs,
                        $directComponentFieldNodes,
                        $conditionalComponentFieldNodesSplObjectStorage,
                    );

                    // Add the IDs to the possibly-already produced IDs for this typeResolver
                    $this->initializeTypeResolverEntry($engineState->dbdata, $relationalTypeOutputKey, $component_path_key);
                    $engineState->dbdata[$relationalTypeOutputKey][$component_path_key][DataProperties::IDS] = array_merge(
                        $engineState->dbdata[$relationalTypeOutputKey][$component_path_key][DataProperties::IDS],
                        $typeDBObjectIDs
                    );

                    // The supplementary dbobject data is independent of the typeResolver of the block.
                    // Even if it is STATIC, the extend ids must be loaded. That's why we load the extend now,
                    // Before checking below if the checkpoint failed or if the block content must not be loaded.
                    // Eg: Locations Map for the Create Individual Profile: it allows to pre-select locations,
                    // these ones must be fetched even if the block has a static typeResolver
                    // If it has extend, add those ids under its relationalTypeOutputKey
                    $dataload_extend_settings = $processor->getModelSupplementaryDBObjectDataComponentTree($component, $model_props);
                    if ($datasource === DataSources::MUTABLEONREQUEST) {
                        $dataload_extend_settings = array_merge_recursive(
                            $dataload_extend_settings,
                            $processor->getMutableonrequestSupplementaryDBObjectDataComponentTree($component, $props)
                        );
                    }
                    foreach ($dataload_extend_settings as $extendTypeOutputKey => $extend_data_properties) {
                        // Get the info for the subcomponent typeResolver
                        $extend_data_fields = $extend_data_properties[DataProperties::DIRECT_COMPONENT_FIELD_NODES] ?? [];
                        $extend_conditional_data_fields = $extend_data_properties[DataProperties::CONDITIONAL_COMPONENT_FIELD_NODES] ?? new SplObjectStorage();
                        $extend_ids = $extend_data_properties[DataProperties::IDS];
                        $extend_typeResolver = $extend_data_properties[DataProperties::RESOLVER];
                        $this->combineIDsDatafields(
                            $engineState->relationalTypeOutputKeyIDFieldSets,
                            $extend_typeResolver,
                            $extendTypeOutputKey,
                            $extend_ids,
                            $extend_data_fields,
                            $extend_conditional_data_fields,
                        );

                        // This is needed to add the typeResolver-extend IDs, for if nobody else creates an entry for this typeResolver
                        $this->initializeTypeResolverEntry($engineState->dbdata, $extendTypeOutputKey, $component_path_key);
                    }

                    // Keep iterating for its subcomponents
                    $this->integrateSubcomponentDataProperties($engineState->dbdata, $data_properties, $relationalTypeOutputKey, $component_path_key);
                }
            }

            // Save the results on either the static or mutableonrequest branches
            $datasetcomponentdata = $datasetcomponentmeta = null;
            if ($datasource === DataSources::IMMUTABLE) {
                $datasetcomponentdata = &$immutable_datasetcomponentdata;
                if ($add_meta) {
                    $datasetcomponentmeta = &$immutable_datasetcomponentmeta;
                }
                $engineState->componentdata = &$immutable_componentdata;
            } elseif ($datasource === DataSources::MUTABLEONMODEL) {
                $datasetcomponentdata = &$mutableonmodel_datasetcomponentdata;
                if ($add_meta) {
                    $datasetcomponentmeta = &$mutableonmodel_datasetcomponentmeta;
                }
                $engineState->componentdata = &$mutableonmodel_componentdata;
            } elseif ($datasource === DataSources::MUTABLEONREQUEST) {
                $datasetcomponentdata = &$mutableonrequest_datasetcomponentdata;
                if ($add_meta) {
                    $datasetcomponentmeta = &$mutableonrequest_datasetcomponentmeta;
                }
                $engineState->componentdata = &$mutableonrequest_componentdata;
            }

            // Integrate the objectIDs into $datasetcomponentdata
            // ALWAYS print the $objectIDs, even if its an empty array. This to indicate that this is a dataloading component, so the application in the webplatform knows if to load a new batch of objectIDs, or reuse the ones from the previous component when iterating down
            if ($datasetcomponentdata !== null) {
                $this->assignValueForComponent($datasetcomponentdata, $component_path, $component, DataLoading::DB_OBJECT_IDS, $typeDBObjectIDOrIDs);
            }

            // Save the meta into $datasetcomponentmeta
            if ($add_meta) {
                if ($datasetcomponentmeta !== null) {
                    if ($dataset_meta = $processor->getDatasetmeta($component, $component_props, $data_properties, $dataaccess_checkpoint_validation, $mutation_checkpoint_validation, $executed, $objectIDOrIDs)) {
                        $this->assignValueForComponent($datasetcomponentmeta, $component_path, $component, DataLoading::META, $dataset_meta);
                    }
                }
            }

            // Integrate the feedback into $componentdata
            $this->processAndAddComponentData($component_path, $component, $component_props, $data_properties, $dataaccess_checkpoint_validation, $mutation_checkpoint_validation, $executed, $objectIDs);

            // Allow other components to produce their own feedback using this component's data results
            if ($referencer_componentfullpaths = $interreferenced_componentfullpaths[$componentPathHelpers->stringifyComponentPath(array_merge($component_path, array($component)))] ?? null) {
                foreach ($referencer_componentfullpaths as $referencer_componentPath) {
                    $referencer_component = array_pop($referencer_componentPath);

                    $referencer_props = &$root_props;
                    $referencer_model_props = &$root_model_props;
                    foreach ($referencer_componentPath as $subcomponent) {
                        $subcomponentFullName = $componentHelpers->getComponentFullName($subcomponent);
                        $referencer_props = &$referencer_props[$subcomponentFullName][Props::SUBCOMPONENTS];
                        $referencer_model_props = &$referencer_model_props[$subcomponentFullName][Props::SUBCOMPONENTS];
                    }

                    $referencer_component_props = [];
                    if (
                        in_array(
                            $datasource,
                            array(
                            DataSources::IMMUTABLE,
                            DataSources::MUTABLEONMODEL,
                            ),
                            true
                        )
                    ) {
                        $referencer_component_props = &$referencer_model_props;
                    } elseif ($datasource === DataSources::MUTABLEONREQUEST) {
                        $referencer_component_props = &$referencer_props;
                    }
                    $this->processAndAddComponentData($referencer_componentPath, $referencer_component, $referencer_component_props, $data_properties, $dataaccess_checkpoint_validation, $mutation_checkpoint_validation, $executed, $objectIDs);
                }
            }

            // Allow PoP UserState to add the lazy-loaded userstate data triggers
            App::doAction(
                EngineHookNames::ENGINE_ITERATION_ON_DATALOADING_COMPONENT,
                $component,
                array(&$component_props),
                array(&$data_properties),
                $dataaccess_checkpoint_validation,
                $mutation_checkpoint_validation,
                $executed,
                $objectIDOrIDs,
                array(&$engineState->helperCalculations),
                $this
            );

            // Incorporate the background URLs
            $engineState->backgroundload_urls = array_merge(
                $engineState->backgroundload_urls,
                $processor->getBackgroundurlsMergeddatasetcomponentTree($component, $component_props, $data_properties, $dataaccess_checkpoint_validation, $mutation_checkpoint_validation, $executed, $objectIDs)
            );
        }

        // Reset the filtermanager state and the pathmanager current path
        $this->getComponentFilterManager()->setNeverExclude(false);
        $componentPathManager->setPropagationCurrentPath();

        $ret = [];

        if ($add_componentdata) {
            // If there are multiple URIs, then the results must be returned under the corresponding $model_instance_id for "mutableonmodel", and $url for "mutableonrequest"
            list($has_extra_routes, $model_instance_id, $current_uri) = $this->listExtraRouteVars();

            if ($dataoutputmode === DataOutputModes::SPLITBYSOURCES) {
                /** @phpstan-ignore-next-line */
                if ($immutable_componentdata) {
                    $ret['componentdata']['immutable'] = $immutable_componentdata;
                }
                /** @phpstan-ignore-next-line */
                if ($mutableonmodel_componentdata) {
                    $ret['componentdata']['mutableonmodel'] = $has_extra_routes ? array($model_instance_id => $mutableonmodel_componentdata) : $mutableonmodel_componentdata;
                }
                /** @phpstan-ignore-next-line */
                if ($mutableonrequest_componentdata) {
                    $ret['componentdata']['mutableonrequest'] = $has_extra_routes ? array($current_uri => $mutableonrequest_componentdata) : $mutableonrequest_componentdata;
                }
                /** @phpstan-ignore-next-line */
                if ($immutable_datasetcomponentdata) {
                    $ret['datasetcomponentdata']['immutable'] = $immutable_datasetcomponentdata;
                }
                /** @phpstan-ignore-next-line */
                if ($mutableonmodel_datasetcomponentdata) {
                    $ret['datasetcomponentdata']['mutableonmodel'] = $has_extra_routes ? array($model_instance_id => $mutableonmodel_datasetcomponentdata) : $mutableonmodel_datasetcomponentdata;
                }
                /** @phpstan-ignore-next-line */
                if ($mutableonrequest_datasetcomponentdata) {
                    $ret['datasetcomponentdata']['mutableonrequest'] = $has_extra_routes ? array($current_uri => $mutableonrequest_datasetcomponentdata) : $mutableonrequest_datasetcomponentdata;
                }

                if ($add_meta) {
                    /** @phpstan-ignore-next-line */
                    if ($immutable_datasetcomponentmeta) {
                        $ret['datasetcomponentmeta']['immutable'] = $immutable_datasetcomponentmeta;
                    }
                    /** @phpstan-ignore-next-line */
                    if ($mutableonmodel_datasetcomponentmeta) {
                        $ret['datasetcomponentmeta']['mutableonmodel'] = $has_extra_routes ? array($model_instance_id => $mutableonmodel_datasetcomponentmeta) : $mutableonmodel_datasetcomponentmeta;
                    }
                    /** @phpstan-ignore-next-line */
                    if ($mutableonrequest_datasetcomponentmeta) {
                        $ret['datasetcomponentmeta']['mutableonrequest'] = $has_extra_routes ? array($current_uri => $mutableonrequest_datasetcomponentmeta) : $mutableonrequest_datasetcomponentmeta;
                    }
                }
            } elseif ($dataoutputmode === DataOutputModes::COMBINED) {
                // If everything is combined, then it belongs under "mutableonrequest"
                if (
                    $combined_componentdata = array_merge_recursive(
                        $immutable_componentdata,
                        $mutableonmodel_componentdata,
                        $mutableonrequest_componentdata
                    )
                ) {
                    $ret['componentdata'] = $has_extra_routes ? array($current_uri => $combined_componentdata) : $combined_componentdata;
                }
                if (
                    $combined_datasetcomponentdata = array_merge_recursive(
                        $immutable_datasetcomponentdata,
                        $mutableonmodel_datasetcomponentdata,
                        $mutableonrequest_datasetcomponentdata
                    )
                ) {
                    $ret['datasetcomponentdata'] = $has_extra_routes ? array($current_uri => $combined_datasetcomponentdata) : $combined_datasetcomponentdata;
                }
                if ($add_meta) {
                    if (
                        $combined_datasetcomponentmeta = array_merge_recursive(
                            $immutable_datasetcomponentmeta,
                            $mutableonmodel_datasetcomponentmeta,
                            $mutableonrequest_datasetcomponentmeta
                        )
                    ) {
                        $ret['datasetcomponentmeta'] = $has_extra_routes ? array($current_uri => $combined_datasetcomponentmeta) : $combined_datasetcomponentmeta;
                    }
                }
            }
        }

        // Allow PoP UserState to add the lazy-loaded userstate data triggers
        App::doAction(
            EngineHookNames::ENGINE_ITERATION_END,
            $root_component,
            array(&$root_model_props),
            array(&$root_props),
            array(&$engineState->helperCalculations),
            $this
        );

        return $ret;
    }

    /**
     * Drain $engineState->relationalTypeOutputKeyIDFieldSets into the supplied
     * accumulators. The drain runs to completion (i.e. continues until the queue
     * is empty *at this moment*), but does NOT reset any accumulator. Callers
     * may invoke this method multiple times within a single request — each call
     * processes whatever has been queued since the previous call. This is the
     * primitive that future Multiple Query Execution per-operation drains will
     * be built on; today there is a single caller in processAndGenerateData()
     * that drains once and then formats.
     *
     * The "already loaded id fields" cache lives on EngineState so that
     * subsequent drains within the same pass do not re-fetch fields already
     * loaded by an earlier drain.
     *
     * @param array<string,array<string,array<string,SplObjectStorage<FieldInterface,array<mixed>>>>> $schemaFeedbackEntries
     * @param array<string,array<string,array<string,SplObjectStorage<FieldInterface,array<mixed>>>>> $objectFeedbackEntries
     * @param array<string,array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>>> $databases
     * @param array<string,array<string,array<string|int,SplObjectStorage<FieldInterface,array<string|int>>>>> $unionTypeOutputKeyIDs
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,array<string|int>>>> $combinedUnionTypeOutputKeyIDs
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>> $previouslyResolvedIDFieldValues
     * @param array<string,mixed> $messages
     */
    protected function generateDatabases(
        array &$schemaFeedbackEntries,
        array &$objectFeedbackEntries,
        array &$databases,
        array &$unionTypeOutputKeyIDs,
        array &$combinedUnionTypeOutputKeyIDs,
        array &$previouslyResolvedIDFieldValues,
        array &$messages,
    ): void {
        $engineState = App::getEngineState();
        // Cross-drain cache of already-fetched typeOutputKey/ID/fields,
        // so subsequent drains do not re-fetch fields already loaded.
        $already_loaded_id_fields = &$engineState->already_loaded_id_fields;

        $databaseEntryManager = $this->getDatabaseEntryManager();

        // Iterate while there are dataloaders with data to be processed
        while (!empty($engineState->relationalTypeOutputKeyIDFieldSets)) {
            // Move the pointer to the first element, and get it
            reset($engineState->relationalTypeOutputKeyIDFieldSets);
            $relationalTypeOutputKey = key($engineState->relationalTypeOutputKeyIDFieldSets);
            /** @var RelationalTypeResolverInterface */
            $relationalTypeResolver = $engineState->relationalTypeOutputKeyIDFieldSets[$relationalTypeOutputKey][self::DATA_PROP_RELATIONAL_TYPE_RESOLVER];
            /** @var array<string|int,EngineIterationFieldSet> */
            $idFieldSet = $engineState->relationalTypeOutputKeyIDFieldSets[$relationalTypeOutputKey][self::DATA_PROP_ID_FIELD_SET];

            // Remove the typeResolver element from the array, so it doesn't process it anymore
            // Do it immediately, so that subcomponents can load new IDs for this current typeResolver (eg: posts => related)
            unset($engineState->relationalTypeOutputKeyIDFieldSets[$relationalTypeOutputKey]);

            // If no ids to execute, then skip
            if (empty($idFieldSet)) {
                continue;
            }

            // Store the loaded IDs/fields in an object, to avoid fetching them again in later iterations on the same typeResolver
            $already_loaded_id_fields[$relationalTypeOutputKey] ??= [];
            foreach ($idFieldSet as $id => $fieldSet) {
                $already_loaded_id_fields[$relationalTypeOutputKey][$id] = array_merge(
                    $already_loaded_id_fields[$relationalTypeOutputKey][$id] ?? [],
                    $fieldSet->fields,
                    // Conditional items must also be in direct, so no need to check to cache them
                    // iterator_to_array($fieldSet->conditionalFields)
                );
            }

            $typeOutputKey = $relationalTypeResolver->getTypeOutputKey();
            $engineIterationFeedbackStore = new EngineIterationFeedbackStore();

            // Execute the typeResolver for all combined ids
            /** @var array<string|int,SplObjectStorage<FieldInterface,mixed>> */
            $iterationResolvedIDFieldValues = [];
            $isUnionTypeResolver = $relationalTypeResolver instanceof UnionTypeResolverInterface;
            $idObjects = $relationalTypeResolver->fillObjects(
                $idFieldSet,
                $combinedUnionTypeOutputKeyIDs,
                $previouslyResolvedIDFieldValues,
                $iterationResolvedIDFieldValues,
                $messages,
                $engineIterationFeedbackStore,
            );

            /**
             * Save in the database under the corresponding database-key
             * (this way, different dataloaders, like 'list-users' and 'author',
             * can both save their results under database key 'users'.
             *
             * Plugin PoP User Login: Also save those results which depend
             * on the logged-in user. These are treated separately because:
             *
             *   1: They contain personal information, so it must be erased
             *      from the front-end as soon as the user logs out
             *   2: These results make the page state-full,
             *      so this page is not cacheable
             *
             * By splitting the results into state-full and state-less,
             * we can split all functionality into cacheable and non-cacheable,
             * thus caching most of the website even for logged-in users
             */
            if ($iterationResolvedIDFieldValues) {
                // If the type is union, then add the type corresponding to each object on its ID
                $resolvedIDFieldValues = $databaseEntryManager->moveEntriesWithIDUnderDBName($iterationResolvedIDFieldValues, $relationalTypeResolver);
                foreach ($resolvedIDFieldValues as $dbName => $entries) {
                    $databases[$dbName] ??= [];
                    $this->addDatasetToDatabase($databases[$dbName], $relationalTypeResolver, $typeOutputKey, $entries, $idObjects);

                    /**
                     * Populate the $previouslyResolvedIDFieldValues, pointing to the newly
                     * fetched resolvedIDFieldValues (but without the dbName!)
                     *
                     * Passing $previouslyResolvedIDFieldValues instead of $databases
                     * makes it read-only: Directives can only read the values...
                     * if they want to modify them, the modification is done on
                     * $previouslyResolvedIDFieldValues, so it carries no risks
                     */
                    foreach ($entries as $id => $fieldValues) {
                        /** @var SplObjectStorage<FieldInterface,mixed> */
                        $previouslyResolvedFieldValues = $previouslyResolvedIDFieldValues[$typeOutputKey][$id] ?? new SplObjectStorage();
                        $previouslyResolvedFieldValues->addAll($fieldValues);
                        $previouslyResolvedIDFieldValues[$typeOutputKey][$id] = $previouslyResolvedFieldValues;
                    }
                }
            }

            // Important: query like this: obtain keys first instead of iterating directly on array,
            // because it will keep adding elements
            $typeResolver_dbdata = $engineState->dbdata[$relationalTypeOutputKey];
            foreach (array_keys($typeResolver_dbdata) as $component_path_key) {
                $typeResolver_data = &$engineState->dbdata[$relationalTypeOutputKey][$component_path_key];

                unset($engineState->dbdata[$relationalTypeOutputKey][$component_path_key]);

                // Check if it has subcomponents, and then bring this data
                if ($subcomponents_data_properties = $typeResolver_data[DataProperties::SUBCOMPONENTS]) {
                    $typeResolverIDs = $typeResolver_data[DataProperties::IDS];
                    // The unionTypeResolver doesn't know how to resolver the subcomponents, since the fields
                    // (eg: "authors") are attached to the target typeResolver, not to the unionTypeResolver
                    // Then, iterate through all the target typeResolvers, and have each of them process their data
                    if ($isUnionTypeResolver) {
                        // If the type data resolver is union, the typeOutputKey where the value is stored
                        // is contained in the ID itself, with format typeOutputKey/ID.
                        // We must extract this information: assign the typeOutputKey to $typeOutputKey,
                        // and remove the typeOutputKey from the ID.
                        // If the Dataloader failed loading the object, the original ID as int
                        // may have been stored, so cast it always to string
                        $targetObjectIDItems = [];
                        $objectTypeResolver_ids = [];
                        foreach ($typeResolverIDs as $composedID) {
                            list(
                                $typeOutputKey,
                                $id
                            ) = UnionTypeHelpers::extractObjectTypeAndID((string)$composedID);
                            // It's null if the Dataloader couldn't load the item with the given ID
                            $targetObjectIDItems[$id] = $idObjects[$composedID] ?? null;
                            $objectTypeResolver_ids[] = $id;
                        }

                        // If it's a unionTypeResolver, get the typeResolver for each object
                        // to obtain the subcomponent typeResolver
                        /** @var UnionTypeResolverInterface $relationalTypeResolver */
                        $targetObjectTypeResolvers = $relationalTypeResolver->getObjectIDTargetTypeResolvers($objectTypeResolver_ids);
                        $iterationObjectTypeResolverNameDataItems = [];
                        foreach ($objectTypeResolver_ids as $id) {
                            $targetObjectTypeResolver = $targetObjectTypeResolvers[$id];
                            // If there's no resolver, it's an error: the ID can't be processed by anyone
                            if ($targetObjectTypeResolver === null) {
                                continue;
                            }
                            $objectTypeResolverName = $targetObjectTypeResolver->getNamespacedTypeName();
                            $iterationObjectTypeResolverNameDataItems[$objectTypeResolverName] ??= [
                                'targetObjectTypeResolver' => $targetObjectTypeResolver,
                                'objectIDs' => [],
                            ];
                            $iterationObjectTypeResolverNameDataItems[$objectTypeResolverName]['objectIDs'][] = $id;
                        }
                        foreach ($iterationObjectTypeResolverNameDataItems as $iterationObjectTypeResolverName => $iterationObjectTypeResolverDataItems) {
                            $targetObjectTypeResolver = $iterationObjectTypeResolverDataItems['targetObjectTypeResolver'];
                            $targetObjectIDs = $iterationObjectTypeResolverDataItems['objectIDs'];
                            $this->processSubcomponentData($relationalTypeResolver, $targetObjectTypeResolver, $targetObjectIDs, $component_path_key, $databases, $subcomponents_data_properties, $already_loaded_id_fields, $unionTypeOutputKeyIDs, $combinedUnionTypeOutputKeyIDs);
                        }
                    } else {
                        /** @var ObjectTypeResolverInterface $relationalTypeResolver */
                        $this->processSubcomponentData($relationalTypeResolver, $relationalTypeResolver, $typeResolverIDs, $component_path_key, $databases, $subcomponents_data_properties, $already_loaded_id_fields, $unionTypeOutputKeyIDs, $combinedUnionTypeOutputKeyIDs);
                    }
                }
            }

            /**
             * Transfer the feedback entries from the FeedbackStore
             * to temporary variables for processing.
             */
            $this->transferFeedback(
                $idObjects,
                $engineIterationFeedbackStore,
                $objectFeedbackEntries,
                $schemaFeedbackEntries,
            );
            // }
        }
    }

    /**
     * Format the accumulated databases (built up across one or more
     * generateDatabases() drains) into the output-shaped array merged
     * into the engine response.
     *
     * @param array<string,array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>>> $databases
     * @param array<string,array<string,array<string|int,SplObjectStorage<FieldInterface,array<string|int>>>>> $unionTypeOutputKeyIDs
     * @return array<string,mixed>
     */
    protected function formatAccumulatedDatabasesForOutput(
        array $databases,
        array $unionTypeOutputKeyIDs,
    ): array {
        $ret = [];
        $this->maybeCombineAndAddDatabaseEntries($ret, 'databases', $databases);
        $this->maybeCombineAndAddDatabaseEntries($ret, 'unionTypeOutputKeyIDs', $unionTypeOutputKeyIDs);
        return $ret;
    }

    /**
     * @param array<string|int,object> $idObjects
     * @param array<string,array<string,array<string,SplObjectStorage<FieldInterface,array<mixed>>>>> $objectFeedbackEntries
     * @param array<string,array<string,array<string,SplObjectStorage<FieldInterface,array<mixed>>>>> $schemaFeedbackEntries
     */
    private function transferFeedback(
        array $idObjects,
        EngineIterationFeedbackStore $engineIterationFeedbackStore,
        array &$objectFeedbackEntries,
        array &$schemaFeedbackEntries,
    ): void {
        $this->getFeedbackEntryManager()->transferObjectFeedback(
            $idObjects,
            $engineIterationFeedbackStore->objectResolutionFeedbackStore,
            $objectFeedbackEntries,
        );
        $this->getFeedbackEntryManager()->transferSchemaFeedback(
            $engineIterationFeedbackStore->schemaFeedbackStore,
            $schemaFeedbackEntries,
        );
    }

    /**
     * @param array<string,array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>>> $databases
     * @param array<string,array<string,array<string|int,SplObjectStorage<FieldInterface,array<string|int>>>>> $unionTypeOutputKeyIDs
     * @param array<string,array<string|int,SplObjectStorage<FieldInterface,array<string|int>>>> $combinedUnionTypeOutputKeyIDs
     * @param array<string|int> $typeResolverIDs
     * @param array<string,array<string|int,FieldInterface[]>> $already_loaded_id_fields
     * @param SplObjectStorage<ComponentFieldNodeInterface,array<string,mixed>> $subcomponents_data_properties
     */
    protected function processSubcomponentData(
        RelationalTypeResolverInterface $relationalTypeResolver,
        ObjectTypeResolverInterface $targetObjectTypeResolver,
        array $typeResolverIDs,
        string $component_path_key,
        array &$databases,
        SplObjectStorage $subcomponents_data_properties,
        array &$already_loaded_id_fields,
        array &$unionTypeOutputKeyIDs,
        array &$combinedUnionTypeOutputKeyIDs,
    ): void {
        $dataloadHelperService = $this->getDataloadHelperService();
        $engineState = App::getEngineState();
        $targetTypeOutputKey = $targetObjectTypeResolver->getTypeOutputKey();
        /** @var ComponentFieldNodeInterface $componentFieldNode */
        foreach ($subcomponents_data_properties as $componentFieldNode) {
            /** @var array<string,mixed> */
            $subcomponent_data_properties = $subcomponents_data_properties[$componentFieldNode];
            $field = $componentFieldNode->getField();
            /**
             * Retrieve the subcomponent typeResolver from the current typeResolver.
             *
             * Watch out! When dealing with the UnionDataLoader, we attempt to get
             * the subcomponentType for that field twice: first from the UnionTypeResolver
             * and, if it doesn't handle it, only then from the TargetTypeResolver.
             *
             * This is for the very specific use of the "self" field:
             * When referencing "self" from a UnionTypeResolver, we don't know what type
             * it's going to be the result, hence we need to add the type
             * to entry "unionTypeOutputKeyIDs".
             *
             * However, for the targetObjectTypeResolver, "self" is processed by itself,
             * not by a UnionTypeResolver, hence it would never add the type under
             * entry "unionTypeOutputKeyIDs".
             *
             * The UnionTypeResolver should only handle 2 connection fields: "id" and "self"
             */
            $subcomponentTypeResolver = $dataloadHelperService->getTypeResolverFromSubcomponentField(
                $relationalTypeResolver,
                $field,
            );
            if ($subcomponentTypeResolver === null && $relationalTypeResolver !== $targetObjectTypeResolver) {
                $subcomponentTypeResolver = $dataloadHelperService->getTypeResolverFromSubcomponentField(
                    $targetObjectTypeResolver,
                    $field,
                );
            }
            /**
             * If the typeResolver does not exist, it's because of
             * nested fields requested on leaf fields:
             *
             *   `{ id { id } }`
             *
             * The corresponding error is already added in @validate
             */
            if ($subcomponentTypeResolver === null) {
                continue;
            }
            $subcomponentTypeOutputKey = $subcomponentTypeResolver->getTypeOutputKey();
            // The array_merge_recursive when there are at least 2 levels will make the data_fields to be duplicated, so remove duplicates now.
            // Dedup `ComponentFieldNodeInterface[]` by `__toString` (= field uniqueID)
            // via a `[uniqueID => node]` map, avoiding `array_unique`'s repeated string casts.
            $subcomponent_direct_fields = self::dedupComponentFieldNodes(
                $subcomponent_data_properties[DataProperties::DIRECT_COMPONENT_FIELD_NODES] ?? []
            );
            /** @var SplObjectStorage<ComponentFieldNodeInterface,ComponentFieldNodeInterface[]> */
            $subcomponent_conditional_fields_storage = $subcomponent_data_properties[DataProperties::CONDITIONAL_COMPONENT_FIELD_NODES] ?? new SplObjectStorage();
            if ($subcomponent_direct_fields || $subcomponent_conditional_fields_storage->count() > 0) {
                $subcomponentIsUnionTypeResolver = $subcomponentTypeResolver instanceof UnionTypeResolverInterface;

                /** @var array<string|int,FieldInterface[]> */
                $subcomponent_already_loaded_id_fields = [];
                if ($already_loaded_id_fields && ($already_loaded_id_fields[$subcomponentTypeOutputKey] ?? null)) {
                    $subcomponent_already_loaded_id_fields = $already_loaded_id_fields[$subcomponentTypeOutputKey];
                }
                /**
                 * Walk `$typeResolverIDs × $databases` once and collect a flat
                 * list of entries `[$dbName, $id, $idsList, $isArray]`, plus
                 * the unique-IDs set used to build `$typedSubcomponentIDs`.
                 *
                 * Replaces the previous design which:
                 *   - Built a 3-level nested `$subcomponentIDs[$dbName][$typeOutputKey][$id]`
                 *     scratch structure (three array-of-array nesting levels of
                 *     overhead per entry).
                 *   - Then walked it 4-deep just to collect the unique-IDs set.
                 *   - Then walked it 3-deep again to do the typed-IDs lookup
                 *     and per-entry writes.
                 *
                 * The flat-entries form does the work in a single collection
                 * pass + single processing pass. `$targetTypeOutputKey` is
                 * loop-invariant within this call so it doesn't need to be
                 * repeated per entry.
                 *
                 * @var list<array{0:string,1:string|int,2:array<int,string|int|null>,3:bool}>
                 */
                $entries = [];
                /** @var array<string|int,bool> */
                $allSubcomponentIDsSet = [];
                foreach ($typeResolverIDs as $id) {
                    // $databases may contain more than 1 DB shipped by pop-engine/ ("primary"). Eg: PoP User Login adds db "userstate"
                    // Fetch the field_ids from all these DBs
                    foreach ($databases as $dbName => $database) {
                        $database_field_ids = $database[$targetTypeOutputKey][$id][$field] ?? null;
                        if (!$database_field_ids) {
                            continue;
                        }
                        if (is_array($database_field_ids)) {
                            $idsList = $database_field_ids;
                            $isArray = true;
                        } else {
                            $idsList = [$database_field_ids];
                            $isArray = false;
                        }
                        foreach ($idsList as $database_field_id) {
                            if ($database_field_id !== null) {
                                $allSubcomponentIDsSet[$database_field_id] = true;
                            }
                        }
                        $entries[] = [$dbName, $id, $idsList, $isArray];
                    }
                }
                if ($entries === []) {
                    // No subcomponent IDs to process for this field — skip the
                    // type-qualification call and avoid allocating empty
                    // intermediate arrays.
                    continue;
                }
                /**
                 * We don't want to store the typeOutputKey/ID inside the relationalID,
                 * because that can lead to problems when dealing with the relations
                 * in the application (better keep it only to the ID).
                 * So, instead, we store the typeOutputKey/ID values in another object
                 * "$unionTypeOutputKeyIDs".
                 * Then, whenever it's a union type data resolver, we obtain the values
                 * for the relationship under this other object.
                 */
                /** @var array<string|int,string> */
                $typedSubcomponentIDs = [];
                /** @var array<string|int> */
                $allSubcomponentIDs = array_keys($allSubcomponentIDsSet);
                /** @var array<string|int> */
                $qualifiedSubcomponentIDs = $subcomponentTypeResolver->getQualifiedDBObjectIDOrIDs($allSubcomponentIDs);
                // Create a map, from ID to TypedID
                $allSubcomponentIDsCount = count($allSubcomponentIDs);
                for ($i = 0; $i < $allSubcomponentIDsCount; $i++) {
                    $typedSubcomponentIDs[$allSubcomponentIDs[$i]] = $qualifiedSubcomponentIDs[$i];
                }

                /** @var array<string|int> */
                $field_ids = [];
                foreach ($entries as [$dbName, $id, $idsList, $isArray]) {
                    // Transform the IDs, adding their type
                    // Do it always, for UnionTypeResolvers and non-union ones.
                    // This is because if it's a relational field that comes after a UnionTypeResolver, its typeOutputKey could not be inferred (since it depends from the resolvedObject, and can't be obtained in the settings, where "outputKeys" is obtained and which doesn't depend on data items)
                    // Eg: /?query=content.comments.id. In this case, "content" is handled by UnionTypeResolver, and "comments" would not be found since its entry can't be added under "datasetcomponentsettings.outputKeys", since the component (of class AbstractRelationalFieldQueryDataComponentProcessor) with a UnionTypeResolver can't resolve the 'succeeding-typeResolver' to set to its subcomponents
                    // Having 'succeeding-typeResolver' being NULL, then it is not able to locate its data
                    $typed_database_field_ids = [];
                    foreach ($idsList as $database_field_id) {
                        $typed_database_field_ids[] = $database_field_id === null ? null : $typedSubcomponentIDs[$database_field_id];
                    }
                    // `$isArray` was determined when collecting; no need to re-check
                    // `databases[]->offsetExists($field) && is_array(...)` here.
                    $unionEntryValue = $isArray ? $typed_database_field_ids : $typed_database_field_ids[0];
                    // @phpstan-ignore-next-line
                    $unionTypeOutputKeyIDs[$dbName][$targetTypeOutputKey][$id] ??= new SplObjectStorage();
                    // @phpstan-ignore-next-line
                    $unionTypeOutputKeyIDs[$dbName][$targetTypeOutputKey][$id][$field] = $unionEntryValue;
                    // @phpstan-ignore-next-line
                    $combinedUnionTypeOutputKeyIDs[$targetTypeOutputKey][$id] ??= new SplObjectStorage();
                    // @phpstan-ignore-next-line
                    $combinedUnionTypeOutputKeyIDs[$targetTypeOutputKey][$id][$field] = $unionEntryValue;

                    // For union resolvers, append the typed IDs; otherwise append raw.
                    $idsToAppend = $subcomponentIsUnionTypeResolver ? $typed_database_field_ids : $idsList;
                    foreach ($idsToAppend as $database_field_id) {
                        $field_ids[] = $database_field_id;
                    }
                }
                if ($field_ids) {
                    /**
                     * Group `$field_ids` by the direct/conditional fields they
                     * end up needing, so `combineIDsDatafields` can be called
                     * once per group instead of once per ID.
                     *
                     * - IDs without an `$subcomponent_already_loaded_id_fields`
                     *   entry all share `$subcomponent_direct_fields` /
                     *   `$subcomponent_conditional_fields_storage` — collect
                     *   them and dispatch a single `combineIDsDatafields` call.
                     * - IDs *with* an already-loaded entry have the shared
                     *   fields filtered against that entry, producing
                     *   per-ID arrays. They get their own (filtered) call.
                     *
                     * `combineIDsDatafields` does the same per-ID work
                     * inside its `foreach ($ids as $id)` loop regardless
                     * of how the IDs are grouped — the grouping is purely
                     * for amortizing per-call overhead and (in the common
                     * "no already-loaded" case) skipping the per-ID
                     * filter+rebuild work entirely.
                     *
                     * @var list<string|int>
                     */
                    $idsWithoutAlreadyLoaded = [];
                    if ($subcomponent_already_loaded_id_fields === []) {
                        // Fast path: with no already-loaded data, every
                        // `$field_id` goes to the batched dispatch.
                        $idsWithoutAlreadyLoaded = $field_ids;
                    } else {
                        foreach ($field_ids as $field_id) {
                            // Do not add again the IDs/Fields already loaded
                            $subcomponent_already_loaded_data_fields = $subcomponent_already_loaded_id_fields[$field_id] ?? null;
                            if ($subcomponent_already_loaded_data_fields === null) {
                                $idsWithoutAlreadyLoaded[] = $field_id;
                                continue;
                            }
                            /**
                             * Build a uniqueID-keyed set of already-loaded fields once
                             * per $field_id, then use `isset` (O(1)) for membership.
                             *
                             * @var array<string,true>
                             */
                            $alreadyLoadedFieldUniqueIDs = [];
                            foreach ($subcomponent_already_loaded_data_fields as $alreadyLoadedField) {
                                $alreadyLoadedFieldUniqueIDs[$alreadyLoadedField->getUniqueID()] = true;
                            }
                            // Filter direct fields with an explicit foreach instead
                            // of `array_filter` + closure (no per-call closure ctx).
                            $id_subcomponent_direct_fields = [];
                            foreach ($subcomponent_direct_fields as $componentFieldNode) {
                                if (isset($alreadyLoadedFieldUniqueIDs[$componentFieldNode->getField()->getUniqueID()])) {
                                    continue;
                                }
                                $id_subcomponent_direct_fields[] = $componentFieldNode;
                            }
                            /** @var SplObjectStorage<ComponentFieldNodeInterface,ComponentFieldNodeInterface[]> */
                            $id_subcomponent_conditional_fields_storage = new SplObjectStorage();
                            foreach ($subcomponent_conditional_fields_storage as $conditionComponentFieldNode) {
                                /** @var ComponentFieldNodeInterface $conditionComponentFieldNode */
                                $conditionComponentFieldNodes = $subcomponent_conditional_fields_storage[$conditionComponentFieldNode];
                                /** @var ComponentFieldNodeInterface[] $conditionComponentFieldNodes */
                                $id_subcomponent_conditional_data_fields_storage = [];
                                foreach ($conditionComponentFieldNodes as $componentFieldNode) {
                                    /** @var ComponentFieldNodeInterface $componentFieldNode */
                                    if (isset($alreadyLoadedFieldUniqueIDs[$componentFieldNode->getField()->getUniqueID()])) {
                                        continue;
                                    }
                                    $id_subcomponent_conditional_data_fields_storage[] = $componentFieldNode;
                                }
                                $id_subcomponent_conditional_fields_storage[$conditionComponentFieldNode] = $id_subcomponent_conditional_data_fields_storage;
                            }

                            /**
                             * Important: do ALWAYS execute the lines below, even if
                             * $id_subcomponent_direct_fields is empty.
                             * That is because we can load additional data for an object
                             * that was already loaded in a previous iteration.
                             * Eg: /api/?query=posts(id:1).author.posts.comments.post.author.posts.title
                             * In this case, property "title" at the end would not be fetched otherwise
                             * (that post was already loaded at the beginning)
                             */
                            $this->combineIDsDatafields(
                                $engineState->relationalTypeOutputKeyIDFieldSets, // @phpstan-ignore-line
                                $subcomponentTypeResolver,
                                $subcomponentTypeOutputKey,
                                [$field_id],
                                $id_subcomponent_direct_fields,
                                $id_subcomponent_conditional_fields_storage,
                            );
                        }
                    }
                    /**
                     * Common-case batched dispatch: all IDs without an
                     * already-loaded entry share the same direct/conditional
                     * fields, so a single `combineIDsDatafields` call covers
                     * them all. (See block comment above for rationale.)
                     */
                    if ($idsWithoutAlreadyLoaded !== []) {
                        $this->combineIDsDatafields(
                            $engineState->relationalTypeOutputKeyIDFieldSets, // @phpstan-ignore-line
                            $subcomponentTypeResolver,
                            $subcomponentTypeOutputKey,
                            $idsWithoutAlreadyLoaded,
                            $subcomponent_direct_fields,
                            $subcomponent_conditional_fields_storage,
                        );
                    }
                    $this->initializeTypeResolverEntry($engineState->dbdata, $subcomponentTypeOutputKey, $component_path_key);
                    /**
                     * Dedup-on-insert: avoids the previous
                     * `array_merge(... ?? [], $field_ids)` + later
                     * `array_unique` pair, which allocated *two*
                     * fresh arrays of size O(existing + field_ids)
                     * per outer iteration on a quadratic accumulator
                     * — a primary memory hotspot in this function.
                     *
                     * Build a `<id,true>` set once from the existing
                     * IDs and append-in-place only previously-unseen
                     * IDs. Preserves first-occurrence order, which
                     * `array_unique` also did.
                     */
                    $existingIDs = $engineState->dbdata[$subcomponentTypeOutputKey][$component_path_key][DataProperties::IDS];
                    /** @var array<string|int,true> */
                    $seenIDs = $existingIDs === [] ? [] : array_flip($existingIDs);
                    foreach ($field_ids as $field_id) {
                        if (isset($seenIDs[$field_id])) {
                            continue;
                        }
                        $seenIDs[$field_id] = true;
                        $engineState->dbdata[$subcomponentTypeOutputKey][$component_path_key][DataProperties::IDS][] = $field_id;
                    }
                    $this->integrateSubcomponentDataProperties($engineState->dbdata, $subcomponent_data_properties, $subcomponentTypeOutputKey, $component_path_key);
                }

                if ($engineState->dbdata[$subcomponentTypeOutputKey][$component_path_key] ?? null) {
                    // IDS are already deduped on insert above — no `array_unique` needed.
                    $engineState->dbdata[$subcomponentTypeOutputKey][$component_path_key][DataProperties::DIRECT_COMPONENT_FIELD_NODES] = self::dedupComponentFieldNodes(
                        $engineState->dbdata[$subcomponentTypeOutputKey][$component_path_key][DataProperties::DIRECT_COMPONENT_FIELD_NODES]
                    );
                }
            }
        }
    }

    /**
     * @param array<string,array<string,array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>>>> $ret
     * @param array<string,array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>>> $entries
     */
    protected function maybeCombineAndAddDatabaseEntries(array &$ret, string $name, array $entries): void
    {
        // Do not add the "database", "userstatedatabase" entries unless there are values in them
        // Otherwise, it messes up integrating the current databases in the webplatform with those from the response when deep merging them
        if ($entries === []) {
            return;
        }

        /** @var DatabasesOutputModes */
        $dboutputmode = App::getState('dboutputmode');

        // Combine all the databases or send them separate
        if ($dboutputmode === DatabasesOutputModes::SPLITBYDATABASES) {
            $ret[$name] = $entries;
            return;
        }

        // Filter to make sure there are entries
        if ($entries = array_filter($entries)) {
            /** @var array<string,array<string|int,SplObjectStorage<FieldInterface,mixed>>> */
            $combined_databases = [];
            foreach ($entries as $database_name => $database) {
                // Combine them on an ID by ID basis, because doing [2 => [...], 3 => [...]]), which is wrong
                foreach ($database as $typeOutputKey => $resolvedIDFieldValues) {
                    foreach ($resolvedIDFieldValues as $dbobject_id => $fieldValues) {
                        /** @var SplObjectStorage<FieldInterface,mixed> */
                        $combinedDatabasesSplObjectStorage = $combined_databases[$typeOutputKey][$dbobject_id] ?? new SplObjectStorage();
                        $combinedDatabasesSplObjectStorage->addAll($fieldValues);
                        $combined_databases[$typeOutputKey][$dbobject_id] = $combinedDatabasesSplObjectStorage;
                    }
                }
            }
            // @phpstan-ignore-next-line
            $ret[$name] = $combined_databases;
        }
    }

    /**
     * @param Component[] $component_path
     * @param array<string,mixed> $props
     * @param array<string,mixed> $data_properties
     * @param array<string|int> $objectIDs
     * @param array<string,mixed>|null $executed
     */
    protected function processAndAddComponentData(
        array $component_path,
        Component $component,
        array &$props,
        array $data_properties,
        ?FeedbackItemResolution $dataaccess_checkpoint_validation,
        ?FeedbackItemResolution $mutation_checkpoint_validation,
        ?array $executed,
        array $objectIDs
    ): void {
        $processor = $this->getComponentProcessorManager()->getComponentProcessor($component);
        $engineState = App::getEngineState();

        // Integrate the feedback into $componentdata
        if ($engineState->componentdata !== null) {
            $componentdata = &$engineState->componentdata;

            // Add the feedback into the object
            if ($feedback = $processor->getDataFeedbackDatasetcomponentTree($component, $props, $data_properties, $dataaccess_checkpoint_validation, $mutation_checkpoint_validation, $executed, $objectIDs)) {
                /** @var ModuleInfo */
                $moduleInfo = App::getModule(Module::class)->getInfo();
                $subcomponentsOutputProperty = $moduleInfo->getSubcomponentsOutputProperty();

                $componentHelpers = $this->getComponentHelpers();

                // Advance the position of the array into the current component
                foreach ($component_path as $subcomponent) {
                    $subcomponentOutputName = $componentHelpers->getComponentOutputName($subcomponent);
                    $componentdata[$subcomponentOutputName][$subcomponentsOutputProperty] = $componentdata[$subcomponentOutputName][$subcomponentsOutputProperty] ?? [];
                    $componentdata = &$componentdata[$subcomponentOutputName][$subcomponentsOutputProperty];
                }
                // Merge the feedback in
                $componentdata = array_merge_recursive(
                    $componentdata,
                    $feedback
                );
            }
        }
    }

    /**
     * @param array<string,array<string,array<string,mixed>>> $dbdata
     */
    private function initializeTypeResolverEntry(
        array &$dbdata,
        string $relationalTypeOutputKey,
        string $component_path_key
    ): void {
        if (!isset($dbdata[$relationalTypeOutputKey][$component_path_key])) {
            $dbdata[$relationalTypeOutputKey][$component_path_key] = array(
                DataProperties::IDS => [],
                DataProperties::DIRECT_COMPONENT_FIELD_NODES => [],
                DataProperties::SUBCOMPONENTS => new SplObjectStorage(),
            );
        }
    }

    /**
     * @param array<string,array<string,array<string,mixed>>> $dbdata
     * @param array<string,mixed> $data_properties
     */
    private function integrateSubcomponentDataProperties(
        array &$dbdata,
        array $data_properties,
        string $relationalTypeOutputKey,
        string $component_path_key
    ): void {
        // Process the subcomponents
        // If it has subcomponents, bring its data to, after executing getData on the primary typeResolver, execute getData also on the subcomponent typeResolver
        if ($subcomponents_data_properties = $data_properties[DataProperties::SUBCOMPONENTS] ?? null) {
            /** @var SplObjectStorage<ComponentFieldNodeInterface,array<string,mixed>> $subcomponents_data_properties */
            $dbdata[$relationalTypeOutputKey][$component_path_key][DataProperties::SUBCOMPONENTS] ??= new SplObjectStorage();
            /** @var SplObjectStorage<ComponentFieldNodeInterface,array<string,mixed>> */
            $dbDataSubcomponentsSplObjectStorage = $dbdata[$relationalTypeOutputKey][$component_path_key][DataProperties::SUBCOMPONENTS];
            /**
             * Merge them into the data.
             * Watch out! Can't do `array_merge_recursive` because:
             *
             *   - SplObjectStorage items (under 'conditional-component-field-nodes') are all deleted!
             *   - 'direct-component-field-nodes' items are duplicated
             *
             * So then iterate the 3 entries, and merge them individually
             */
            foreach ($subcomponents_data_properties as $componentFieldNode) {
                /** @var ComponentFieldNodeInterface $componentFieldNode */
                $componentFieldNodeData = $subcomponents_data_properties[$componentFieldNode];
                $dbDataSubcomponentsSplObjectStorage[$componentFieldNode] ??= [];
                $dbDataSubcomponentsFieldSplObjectStorage = $dbDataSubcomponentsSplObjectStorage[$componentFieldNode];
                if (isset($componentFieldNodeData[DataProperties::DIRECT_COMPONENT_FIELD_NODES])) {
                    $dbDataSubcomponentsFieldSplObjectStorage[DataProperties::DIRECT_COMPONENT_FIELD_NODES] = self::dedupComponentFieldNodes(array_merge(
                        $dbDataSubcomponentsFieldSplObjectStorage[DataProperties::DIRECT_COMPONENT_FIELD_NODES] ?? [],
                        $componentFieldNodeData[DataProperties::DIRECT_COMPONENT_FIELD_NODES]
                    ));
                }
                if (isset($componentFieldNodeData[DataProperties::CONDITIONAL_COMPONENT_FIELD_NODES])) {
                    $dbDataSubcomponentsFieldSplObjectStorage[DataProperties::CONDITIONAL_COMPONENT_FIELD_NODES] ??= new SplObjectStorage();
                    /** @var SplObjectStorage<ComponentFieldNodeInterface,ComponentFieldNodeInterface[]> */
                    $componentFieldNodeConditionalFieldsSplObjectStorage = $componentFieldNodeData[DataProperties::CONDITIONAL_COMPONENT_FIELD_NODES];
                    foreach ($componentFieldNodeConditionalFieldsSplObjectStorage as $conditionField) {
                        /** @var ComponentFieldNodeInterface $conditionField */
                        $conditionalComponentFieldNodes = $componentFieldNodeConditionalFieldsSplObjectStorage[$conditionField];
                        /** @var ComponentFieldNodeInterface[] $conditionalComponentFieldNodes */
                        $dbDataSubcomponentsFieldSplObjectStorage[DataProperties::CONDITIONAL_COMPONENT_FIELD_NODES][$conditionField] = array_merge(
                            $dbDataSubcomponentsFieldSplObjectStorage[DataProperties::CONDITIONAL_COMPONENT_FIELD_NODES][$conditionField] ?? [],
                            $conditionalComponentFieldNodes
                        );
                    }
                }
                if (isset($componentFieldNodeData[DataProperties::SUBCOMPONENTS])) {
                    $dbDataSubcomponentsFieldSplObjectStorage[DataProperties::SUBCOMPONENTS] ??= new SplObjectStorage();
                    /** @var SplObjectStorage<ComponentFieldNodeInterface,array<string,mixed>> */
                    $componentFieldNodeDataSubcomponents = $componentFieldNodeData[DataProperties::SUBCOMPONENTS];
                    $dbDataSubcomponentsFieldSplObjectStorage[DataProperties::SUBCOMPONENTS]->addAll($componentFieldNodeDataSubcomponents);
                }
                $dbDataSubcomponentsSplObjectStorage[$componentFieldNode] = $dbDataSubcomponentsFieldSplObjectStorage;
            }
            $dbdata[$relationalTypeOutputKey][$component_path_key][DataProperties::SUBCOMPONENTS] = $dbDataSubcomponentsSplObjectStorage;
        }
    }

    /**
     * Deduplicate a `ComponentFieldNodeInterface[]` list by `__toString`
     * (= underlying field's `getUniqueID()`), via a `[uniqueID => node]`
     * map. Equivalent in semantics to `array_values(array_unique($nodes))`
     * but avoids `array_unique`'s repeated string casts on a hot path.
     *
     * @param ComponentFieldNodeInterface[] $componentFieldNodes
     * @return ComponentFieldNodeInterface[]
     */
    private static function dedupComponentFieldNodes(array $componentFieldNodes): array
    {
        $componentFieldNodesByUniqueID = [];
        foreach ($componentFieldNodes as $componentFieldNode) {
            $uniqueID = $componentFieldNode->getField()->getUniqueID();
            if (!isset($componentFieldNodesByUniqueID[$uniqueID])) {
                $componentFieldNodesByUniqueID[$uniqueID] = $componentFieldNode;
            }
        }
        return array_values($componentFieldNodesByUniqueID);
    }
}
