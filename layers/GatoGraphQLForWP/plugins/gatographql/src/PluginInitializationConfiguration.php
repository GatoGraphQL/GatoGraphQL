<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL;

use GatoGraphQL\GatoGraphQL\Enums\AdminGraphQLEndpointGroups;
use GatoGraphQL\GatoGraphQL\Constants\GlobalFieldsSchemaExposure;
use GatoGraphQL\GatoGraphQL\Constants\ModuleSettingOptions;
use GatoGraphQL\GatoGraphQL\Facades\Instances\PluginOptionsFormHandlerFacade;
use GatoGraphQL\GatoGraphQL\Facades\Registries\SystemModuleRegistryFacade;
use GatoGraphQL\GatoGraphQL\Facades\UserSettingsManagerFacade;
use GatoGraphQL\GatoGraphQL\ModuleResolvers\CachingFunctionalityModuleResolver;
use GatoGraphQL\GatoGraphQL\ModuleResolvers\ClientFunctionalityModuleResolver;
use GatoGraphQL\GatoGraphQL\ModuleResolvers\EndpointFunctionalityModuleResolver;
use GatoGraphQL\GatoGraphQL\ModuleResolvers\MetaSchemaTypeModuleResolver;
use GatoGraphQL\GatoGraphQL\ModuleResolvers\MutationSchemaTypeModuleResolver;
use GatoGraphQL\GatoGraphQL\ModuleResolvers\PluginGeneralSettingsFunctionalityModuleResolver;
use GatoGraphQL\GatoGraphQL\ModuleResolvers\SchemaConfigurationFunctionalityModuleResolver;
use GatoGraphQL\GatoGraphQL\ModuleResolvers\SchemaTypeModuleResolver;
use GatoGraphQL\GatoGraphQL\PluginSkeleton\AbstractMainPluginInitializationConfiguration;
use GraphQLByPoP\GraphQLClientsForWP\Environment as GraphQLClientsForWPEnvironment;
use GraphQLByPoP\GraphQLClientsForWP\Module as GraphQLClientsForWPModule;
use GraphQLByPoP\GraphQLEndpointForWP\Environment as GraphQLEndpointForWPEnvironment;
use GraphQLByPoP\GraphQLEndpointForWP\Module as GraphQLEndpointForWPModule;
use GraphQLByPoP\GraphQLServer\Configuration\MutationPayloadTypeOptions;
use GraphQLByPoP\GraphQLServer\Configuration\MutationSchemes;
use GraphQLByPoP\GraphQLServer\Environment as GraphQLServerEnvironment;
use GraphQLByPoP\GraphQLServer\Module as GraphQLServerModule;
use PoPCMSSchema\Categories\Environment as CategoriesEnvironment;
use PoPCMSSchema\Categories\Module as CategoriesModule;
use PoPCMSSchema\CommentMeta\Environment as CommentMetaEnvironment;
use PoPCMSSchema\CommentMeta\Module as CommentMetaModule;
use PoPCMSSchema\Comments\Environment as CommentsEnvironment;
use PoPCMSSchema\Comments\Module as CommentsModule;
use PoPCMSSchema\CustomPostMeta\Environment as CustomPostMetaEnvironment;
use PoPCMSSchema\CustomPostMeta\Module as CustomPostMetaModule;
use PoPCMSSchema\CustomPosts\Environment as CustomPostsEnvironment;
use PoPCMSSchema\CustomPosts\Module as CustomPostsModule;
use PoPCMSSchema\Media\Environment as MediaEnvironment;
use PoPCMSSchema\Media\Module as MediaModule;
use PoPCMSSchema\Menus\Environment as MenusEnvironment;
use PoPCMSSchema\Menus\Module as MenusModule;
use PoPCMSSchema\Meta\Environment as MetaEnvironment;
use PoPCMSSchema\Meta\Module as MetaModule;
use PoPCMSSchema\Pages\Environment as PagesEnvironment;
use PoPCMSSchema\Pages\Module as PagesModule;
use PoPCMSSchema\Posts\Environment as PostsEnvironment;
use PoPCMSSchema\Posts\Module as PostsModule;
use PoPCMSSchema\Settings\Environment as SettingsEnvironment;
use PoPCMSSchema\Settings\Module as SettingsModule;
use PoPCMSSchema\Tags\Environment as TagsEnvironment;
use PoPCMSSchema\Tags\Module as TagsModule;
use PoPCMSSchema\TaxonomyMeta\Environment as TaxonomyMetaEnvironment;
use PoPCMSSchema\TaxonomyMeta\Module as TaxonomyMetaModule;
use PoPCMSSchema\UserAvatars\Environment as UserAvatarsEnvironment;
use PoPCMSSchema\UserAvatars\Module as UserAvatarsModule;
use PoPCMSSchema\UserMeta\Environment as UserMetaEnvironment;
use PoPCMSSchema\UserMeta\Module as UserMetaModule;
use PoPCMSSchema\UserRoles\Environment as UserRolesEnvironment;
use PoPCMSSchema\UserRoles\Module as UserRolesModule;
use PoPCMSSchema\Users\Environment as UsersEnvironment;
use PoPCMSSchema\Users\Module as UsersModule;
use PoPAPI\API\Environment as APIEnvironment;
use PoPAPI\API\Module as APIModule;
use PoPSchema\Logger\Environment as LoggerEnvironment;
use PoPSchema\Logger\Module as LoggerModule;
use PoPSchema\SchemaCommons\Enums\Behaviors;
use PoPWPSchema\Blocks\Environment as BlocksEnvironment;
use PoPWPSchema\Blocks\Module as BlocksModule;
use PoP\ComponentModel\Engine\EngineHookNames;
use PoP\ComponentModel\Environment as ComponentModelEnvironment;
use PoP\ComponentModel\Feedback\FeedbackCategories;
use PoP\ComponentModel\Module as ComponentModelModule;
use PoP\Engine\Environment as EngineEnvironment;
use PoP\Engine\Module as EngineModule;
use PoP\GraphQLParser\Environment as GraphQLParserEnvironment;
use PoP\GraphQLParser\Module as GraphQLParserModule;
use PoP\GuzzleHTTP\Environment as GuzzleHTTPEnvironment;
use PoP\GuzzleHTTP\Module as GuzzleHTTPModule;
use PoP\Root\Environment as RootEnvironment;
use PoP\Root\Module\ModuleInterface;

use function get_post_types;
use function get_taxonomies;
use function home_url;
use function array_keys;
use function array_filter;
use function array_merge;
use function array_map;
use function trim;
use function get_option;
use function is_multisite;
use function is_subdomain_install;
use function array_merge_recursive;

/**
 * Sets the configuration in all the PoP components from the main plugin.
 */
class PluginInitializationConfiguration extends AbstractMainPluginInitializationConfiguration
{
    protected function isContainerCachingEnabled(): bool
    {
        return PluginEnvironment::isContainerCachingEnabled();
    }

    /**
     * Define the values for certain environment constants from the plugin settings
     *
     * @return array<mixed[]>
     */
    protected function getEnvironmentConstantsFromSettingsMapping(): array
    {
        $moduleRegistry = SystemModuleRegistryFacade::getInstance();
        $pluginOptionsFormHandler = PluginOptionsFormHandlerFacade::getInstance();
        return [
            // Client IP Server's Property Name
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::CLIENT_IP_ADDRESS_SERVER_PROPERTY_NAME,
                'module' => PluginGeneralSettingsFunctionalityModuleResolver::SERVER_IP_CONFIGURATION,
                'option' => PluginGeneralSettingsFunctionalityModuleResolver::OPTION_CLIENT_IP_ADDRESS_SERVER_PROPERTY_NAME,
            ],
            // Cache parsed GraphQL queries?
            [
                'class' => APIModule::class,
                'envVariable' => APIEnvironment::USE_PARSED_AST_CACHE,
                'module' => CachingFunctionalityModuleResolver::CACHING,
                'option' => CachingFunctionalityModuleResolver::OPTION_USE_PARSED_AST_CACHE,
            ],
            // Editing Access Scheme
            [
                'class' => Module::class,
                'envVariable' => Environment::EDITING_ACCESS_SCHEME,
                'module' => PluginGeneralSettingsFunctionalityModuleResolver::SCHEMA_EDITING_ACCESS,
                'option' => PluginGeneralSettingsFunctionalityModuleResolver::OPTION_EDITING_ACCESS_SCHEME,
            ],
            // Enable schema tutorial page?
            [
                'class' => Module::class,
                'envVariable' => Environment::ENABLE_SCHEMA_TUTORIAL_PAGE,
                'module' => PluginGeneralSettingsFunctionalityModuleResolver::GENERAL,
                'option' => PluginGeneralSettingsFunctionalityModuleResolver::OPTION_ENABLE_SCHEMA_TUTORIAL,
            ],
            // Enable Logs?
            [
                'class' => LoggerModule::class,
                'envVariable' => LoggerEnvironment::ENABLE_LOGS,
                'module' => PluginGeneralSettingsFunctionalityModuleResolver::LOGS,
                'option' => PluginGeneralSettingsFunctionalityModuleResolver::OPTION_ENABLE_LOGS,
            ],
            [
                'class' => LoggerModule::class,
                'envVariable' => LoggerEnvironment::ENABLE_LOGS_BY_SEVERITY,
                'module' => PluginGeneralSettingsFunctionalityModuleResolver::LOGS,
                'option' => PluginGeneralSettingsFunctionalityModuleResolver::OPTION_ENABLE_LOGS_BY_SEVERITY,
                'callback' => fn (array $value) => array_keys(array_filter($value)),
            ],
            // Enable Log Count Badges?
            [
                'class' => Module::class,
                'envVariable' => Environment::ENABLE_LOG_COUNT_BADGES,
                'module' => PluginGeneralSettingsFunctionalityModuleResolver::LOGS,
                'option' => PluginGeneralSettingsFunctionalityModuleResolver::OPTION_ENABLE_LOG_COUNT_BADGES,
            ],
            [
                'class' => Module::class,
                'envVariable' => Environment::ENABLE_LOG_COUNT_BADGES_BY_SEVERITY,
                'module' => PluginGeneralSettingsFunctionalityModuleResolver::LOGS,
                'option' => PluginGeneralSettingsFunctionalityModuleResolver::OPTION_ENABLE_LOG_COUNT_BADGES_BY_SEVERITY,
                'callback' => fn (array $value) => array_keys(array_filter($value)),
            ],
            [
                'class' => Module::class,
                'envVariable' => Environment::ENABLE_REVERSE_LOG_ORDER,
                'module' => PluginGeneralSettingsFunctionalityModuleResolver::LOGS,
                'option' => PluginGeneralSettingsFunctionalityModuleResolver::OPTION_ENABLE_REVERSE_LOG_ORDER,
            ],
            // Install Plugin Setup Data
            [
                'class' => Module::class,
                'envVariable' => Environment::INSTALL_PLUGIN_SETUP_DATA,
                'module' => PluginGeneralSettingsFunctionalityModuleResolver::GENERAL,
                'option' => PluginGeneralSettingsFunctionalityModuleResolver::OPTION_INSTALL_PLUGIN_SETUP_DATA,
            ],
            // GraphQL single endpoint slug
            [
                'class' => GraphQLEndpointForWPModule::class,
                'envVariable' => GraphQLEndpointForWPEnvironment::GRAPHQL_API_ENDPOINT,
                'module' => EndpointFunctionalityModuleResolver::SINGLE_ENDPOINT,
                'option' => ModuleSettingOptions::PATH,
                'callback' => fn ($value) => $pluginOptionsFormHandler->getURLPathSettingValue(
                    $value,
                    EndpointFunctionalityModuleResolver::SINGLE_ENDPOINT,
                    ModuleSettingOptions::PATH
                ),
                'condition' => 'any',
            ],
            // GraphiQL client slug
            [
                'class' => GraphQLClientsForWPModule::class,
                'envVariable' => GraphQLClientsForWPEnvironment::GRAPHIQL_CLIENT_ENDPOINT,
                'module' => ClientFunctionalityModuleResolver::GRAPHIQL_FOR_SINGLE_ENDPOINT,
                'option' => ModuleSettingOptions::PATH,
                'callback' => fn ($value) => $pluginOptionsFormHandler->getURLPathSettingValue(
                    $value,
                    ClientFunctionalityModuleResolver::GRAPHIQL_FOR_SINGLE_ENDPOINT,
                    ModuleSettingOptions::PATH
                ),
                'condition' => 'any',
            ],
            // Voyager client slug
            [
                'class' => GraphQLClientsForWPModule::class,
                'envVariable' => GraphQLClientsForWPEnvironment::VOYAGER_CLIENT_ENDPOINT,
                'module' => ClientFunctionalityModuleResolver::INTERACTIVE_SCHEMA_FOR_SINGLE_ENDPOINT,
                'option' => ModuleSettingOptions::PATH,
                'callback' => fn ($value) => $pluginOptionsFormHandler->getURLPathSettingValue(
                    $value,
                    ClientFunctionalityModuleResolver::INTERACTIVE_SCHEMA_FOR_SINGLE_ENDPOINT,
                    ModuleSettingOptions::PATH
                ),
                'condition' => 'any',
            ],
            // Enable "multi-field directives"?
            // No need to enable it for the ACL/CCL config
            [
                'class' => GraphQLParserModule::class,
                'envVariable' => GraphQLParserEnvironment::ENABLE_MULTIFIELD_DIRECTIVES,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MULTIFIELD_DIRECTIVES,
                'option' => ModuleSettingOptions::DEFAULT_VALUE,
            ],
            // Enable "composable directives"?
            // No need to enable it for the ACL/CCL config
            [
                'class' => GraphQLParserModule::class,
                'envVariable' => GraphQLParserEnvironment::ENABLE_COMPOSABLE_DIRECTIVES,
                'module' => SchemaConfigurationFunctionalityModuleResolver::COMPOSABLE_DIRECTIVES,
                'option' => ModuleSettingOptions::DEFAULT_VALUE,
            ],
            // `@start` and `@end` are helper directives to compose
            // directives, hence they follow the same setting
            [
                'class' => GraphQLParserModule::class,
                'envVariable' => GraphQLParserEnvironment::ENABLE_START_END_HELPER_DIRECTIVES,
                'module' => SchemaConfigurationFunctionalityModuleResolver::COMPOSABLE_DIRECTIVES,
                'option' => ModuleSettingOptions::DEFAULT_VALUE,
            ],
            // Use namespacing?
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::NAMESPACE_TYPES_AND_INTERFACES,
                'module' => SchemaConfigurationFunctionalityModuleResolver::SCHEMA_NAMESPACING,
                'option' => ModuleSettingOptions::DEFAULT_VALUE,
            ],
            // Response headers
            [
                'module' => SchemaConfigurationFunctionalityModuleResolver::RESPONSE_HEADERS,
                'option' => ModuleSettingOptions::ENTRIES,
                'hookCallback' => function (string $module, string $option): void {
                    App::addFilter(
                        EngineHookNames::HEADERS,
                        /**
                         * @param array<string,string> $headers
                         * @return array<string,string>
                         */
                        function (array $headers) use ($module, $option): array {
                            $userSettingsManager = UserSettingsManagerFacade::getInstance();
                            $value = $userSettingsManager->getSetting($module, $option);
                            $value = PluginStaticHelpers::getResponseHeadersFromEntries($value);
                            return array_merge(
                                $headers,
                                $value
                            );
                        }
                    );
                }
            ],
            // Expose "self" fields in the schema?
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::ENABLE_SELF_FIELD,
                'module' => SchemaConfigurationFunctionalityModuleResolver::SCHEMA_SELF_FIELDS,
                'option' => ModuleSettingOptions::DEFAULT_VALUE,
            ],
            // Pass a null up to the nearest nullable parent, as in the GraphQL spec?
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::PROPAGATE_NULL_TO_NEAREST_NULLABLE_PARENT,
                'module' => SchemaConfigurationFunctionalityModuleResolver::GRAPHQL_SPEC_COMPLIANCE,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_PROPAGATE_NULL_TO_NEAREST_NULLABLE_PARENT,
            ],
            // Coerce scalar and enum values, as in the GraphQL spec?
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::COERCE_OUTPUT_VALUES,
                'module' => SchemaConfigurationFunctionalityModuleResolver::GRAPHQL_SPEC_COMPLIANCE,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_COERCE_OUTPUT_VALUES,
            ],
            // Add the response path to errors, as in the GraphQL spec?
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::ADD_RESPONSE_PATH_TO_ERRORS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::GRAPHQL_SPEC_COMPLIANCE,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_ADD_RESPONSE_PATH_TO_ERRORS,
            ],
            // Return no data on request errors, as in the GraphQL spec?
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::RETURN_NO_DATA_ON_REQUEST_ERRORS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::GRAPHQL_SPEC_COMPLIANCE,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_RETURN_NO_DATA_ON_REQUEST_ERRORS,
            ],
            // Expose global fields?
            [
                'class' => GraphQLServerModule::class,
                'envVariable' => GraphQLServerEnvironment::EXPOSE_GLOBAL_FIELDS_IN_GRAPHQL_SCHEMA,
                'module' => SchemaConfigurationFunctionalityModuleResolver::GLOBAL_FIELDS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_DEFAULT_SCHEMA_EXPOSURE,
                'callback' => fn ($value) => $value !== GlobalFieldsSchemaExposure::DO_NOT_EXPOSE,
            ],
            // Expose global fields in root type only?
            [
                'class' => GraphQLServerModule::class,
                'envVariable' => GraphQLServerEnvironment::EXPOSE_GLOBAL_FIELDS_IN_ROOT_TYPE_ONLY_IN_GRAPHQL_SCHEMA,
                'module' => SchemaConfigurationFunctionalityModuleResolver::GLOBAL_FIELDS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_DEFAULT_SCHEMA_EXPOSURE,
                'callback' => fn ($value) => $value === GlobalFieldsSchemaExposure::EXPOSE_IN_ROOT_TYPE_ONLY,
            ],
            // Enable nested mutations?
            // Only assign for Admin clients. For configuration it is assigned always, via the Fixed endpoint
            [
                'class' => GraphQLServerModule::class,
                'envVariable' => GraphQLServerEnvironment::ENABLE_NESTED_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::NESTED_MUTATIONS,
                'option' => ModuleSettingOptions::DEFAULT_VALUE,
                'callback' => fn ($value) => $moduleRegistry->isModuleEnabled(SchemaConfigurationFunctionalityModuleResolver::NESTED_MUTATIONS) && $value !== MutationSchemes::STANDARD,
            ],
            // Disable redundant mutation fields in the root type?
            [
                'class' => EngineModule::class,
                'envVariable' => EngineEnvironment::DISABLE_REDUNDANT_ROOT_TYPE_MUTATION_FIELDS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::NESTED_MUTATIONS,
                'option' => ModuleSettingOptions::DEFAULT_VALUE,
                'callback' => fn ($value) => $moduleRegistry->isModuleEnabled(SchemaConfigurationFunctionalityModuleResolver::NESTED_MUTATIONS) && $value === MutationSchemes::NESTED_WITHOUT_REDUNDANT_ROOT_FIELDS,
            ],
            // Post default/max limits, add to CustomPostUnion
            [
                'class' => PostsModule::class,
                'envVariable' => PostsEnvironment::POST_LIST_DEFAULT_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_POSTS,
                'optionModule' => SchemaTypeModuleResolver::SCHEMA_POSTS,
                'option' => ModuleSettingOptions::LIST_DEFAULT_LIMIT,
            ],
            [
                'class' => PostsModule::class,
                'envVariable' => PostsEnvironment::POST_LIST_MAX_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_POSTS,
                'optionModule' => SchemaTypeModuleResolver::SCHEMA_POSTS,
                'option' => ModuleSettingOptions::LIST_MAX_LIMIT,
            ],
            // User default/max limits
            [
                'class' => UsersModule::class,
                'envVariable' => UsersEnvironment::USER_LIST_DEFAULT_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_USERS,
                'option' => ModuleSettingOptions::LIST_DEFAULT_LIMIT,
            ],
            [
                'class' => UsersModule::class,
                'envVariable' => UsersEnvironment::USER_LIST_MAX_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_USERS,
                'option' => ModuleSettingOptions::LIST_MAX_LIMIT,
            ],
            [
                'class' => UsersModule::class,
                'envVariable' => UsersEnvironment::TREAT_USER_EMAIL_AS_SENSITIVE_DATA,
                'module' => SchemaTypeModuleResolver::SCHEMA_USERS,
                'option' => SchemaTypeModuleResolver::OPTION_TREAT_USER_EMAIL_AS_SENSITIVE_DATA,
            ],
            // Comment default/max limits
            [
                'class' => CommentsModule::class,
                'envVariable' => CommentsEnvironment::ROOT_COMMENT_LIST_DEFAULT_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_COMMENTS,
                'option' => SchemaTypeModuleResolver::OPTION_ROOT_COMMENT_LIST_DEFAULT_LIMIT,
            ],
            [
                'class' => CommentsModule::class,
                'envVariable' => CommentsEnvironment::CUSTOMPOST_COMMENT_OR_COMMENT_RESPONSE_LIST_DEFAULT_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_COMMENTS,
                'option' => SchemaTypeModuleResolver::OPTION_CUSTOMPOST_COMMENT_OR_COMMENT_RESPONSE_LIST_DEFAULT_LIMIT,
            ],
            [
                'class' => CommentsModule::class,
                'envVariable' => CommentsEnvironment::COMMENT_LIST_MAX_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_COMMENTS,
                'option' => ModuleSettingOptions::LIST_MAX_LIMIT,
            ],
            [
                'class' => CommentsModule::class,
                'envVariable' => CommentsEnvironment::TREAT_COMMENT_STATUS_AS_SENSITIVE_DATA,
                'module' => SchemaTypeModuleResolver::SCHEMA_COMMENTS,
                'option' => SchemaTypeModuleResolver::OPTION_TREAT_COMMENT_STATUS_AS_SENSITIVE_DATA,
            ],
            [
                'class' => CommentsModule::class,
                'envVariable' => CommentsEnvironment::TREAT_COMMENT_RAW_CONTENT_AS_SENSITIVE_DATA,
                'module' => SchemaTypeModuleResolver::SCHEMA_COMMENTS,
                'option' => SchemaTypeModuleResolver::OPTION_TREAT_COMMENT_RAW_CONTENT_AS_SENSITIVE_DATA,
            ],
            // Media default/max limits
            [
                'class' => MediaModule::class,
                'envVariable' => MediaEnvironment::MEDIA_LIST_DEFAULT_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_MEDIA,
                'option' => ModuleSettingOptions::LIST_DEFAULT_LIMIT,
            ],
            [
                'class' => MediaModule::class,
                'envVariable' => MediaEnvironment::MEDIA_LIST_MAX_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_MEDIA,
                'option' => ModuleSettingOptions::LIST_MAX_LIMIT,
            ],
            // Menu default/max limits
            [
                'class' => MenusModule::class,
                'envVariable' => MenusEnvironment::MENU_LIST_DEFAULT_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_MENUS,
                'optionModule' => SchemaTypeModuleResolver::SCHEMA_MENUS,
                'option' => ModuleSettingOptions::LIST_DEFAULT_LIMIT,
            ],
            [
                'class' => MenusModule::class,
                'envVariable' => MenusEnvironment::MENU_LIST_MAX_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_MENUS,
                'optionModule' => SchemaTypeModuleResolver::SCHEMA_MENUS,
                'option' => ModuleSettingOptions::LIST_MAX_LIMIT,
            ],
            [
                'class' => MenusModule::class,
                'envVariable' => MenusEnvironment::TREAT_MENUITEM_RAW_LABEL_AS_SENSITIVE_DATA,
                'module' => SchemaTypeModuleResolver::SCHEMA_MENUS,
                'option' => SchemaTypeModuleResolver::OPTION_TREAT_MENUITEM_RAW_LABEL_AS_SENSITIVE_DATA,
            ],
            // Tag default/max limits
            [
                'class' => TagsModule::class,
                'envVariable' => TagsEnvironment::TAG_LIST_DEFAULT_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_TAGS,
                'option' => ModuleSettingOptions::LIST_DEFAULT_LIMIT,
            ],
            [
                'class' => TagsModule::class,
                'envVariable' => TagsEnvironment::TAG_LIST_MAX_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_TAGS,
                'option' => ModuleSettingOptions::LIST_MAX_LIMIT,
            ],
            [
                'class' => TagsModule::class,
                'envVariable' => TagsEnvironment::QUERYABLE_TAG_TAXONOMIES,
                'module' => SchemaTypeModuleResolver::SCHEMA_TAGS,
                'option' => ModuleSettingOptions::TAG_TAXONOMIES,
            ],
            // Categories default/max limits
            [
                'class' => CategoriesModule::class,
                'envVariable' => CategoriesEnvironment::CATEGORY_LIST_DEFAULT_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_CATEGORIES,
                'option' => ModuleSettingOptions::LIST_DEFAULT_LIMIT,
            ],
            [
                'class' => CategoriesModule::class,
                'envVariable' => CategoriesEnvironment::CATEGORY_LIST_MAX_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_CATEGORIES,
                'option' => ModuleSettingOptions::LIST_MAX_LIMIT,
            ],
            [
                'class' => CategoriesModule::class,
                'envVariable' => CategoriesEnvironment::QUERYABLE_CATEGORY_TAXONOMIES,
                'module' => SchemaTypeModuleResolver::SCHEMA_CATEGORIES,
                'option' => ModuleSettingOptions::CATEGORY_TAXONOMIES,
            ],
            // Page default/max limits, add to CustomPostUnion
            [
                'class' => PagesModule::class,
                'envVariable' => PagesEnvironment::PAGE_LIST_DEFAULT_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_PAGES,
                'optionModule' => SchemaTypeModuleResolver::SCHEMA_PAGES,
                'option' => ModuleSettingOptions::LIST_DEFAULT_LIMIT,
            ],
            [
                'class' => PagesModule::class,
                'envVariable' => PagesEnvironment::PAGE_LIST_MAX_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_PAGES,
                'optionModule' => SchemaTypeModuleResolver::SCHEMA_PAGES,
                'option' => ModuleSettingOptions::LIST_MAX_LIMIT,
            ],
            // Custom post default/max limits
            [
                'class' => CustomPostsModule::class,
                'envVariable' => CustomPostsEnvironment::CUSTOMPOST_LIST_DEFAULT_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_CUSTOMPOSTS,
                'option' => ModuleSettingOptions::LIST_DEFAULT_LIMIT,
            ],
            [
                'class' => CustomPostsModule::class,
                'envVariable' => CustomPostsEnvironment::CUSTOMPOST_LIST_MAX_LIMIT,
                'module' => SchemaTypeModuleResolver::SCHEMA_CUSTOMPOSTS,
                'option' => ModuleSettingOptions::LIST_MAX_LIMIT,
            ],
            [
                'class' => CustomPostsModule::class,
                'envVariable' => CustomPostsEnvironment::TREAT_CUSTOMPOST_STATUS_AS_SENSITIVE_DATA,
                'module' => SchemaTypeModuleResolver::SCHEMA_CUSTOMPOSTS,
                'option' => SchemaTypeModuleResolver::OPTION_TREAT_CUSTOMPOST_STATUS_AS_SENSITIVE_DATA,
            ],
            [
                'class' => CustomPostsModule::class,
                'envVariable' => CustomPostsEnvironment::TREAT_CUSTOMPOST_RAW_CONTENT_FIELDS_AS_SENSITIVE_DATA,
                'module' => SchemaTypeModuleResolver::SCHEMA_CUSTOMPOSTS,
                'option' => SchemaTypeModuleResolver::OPTION_TREAT_CUSTOMPOST_RAW_CONTENT_FIELDS_AS_SENSITIVE_DATA,
            ],
            [
                'class' => \PoPWPSchema\CustomPosts\Module::class,
                'envVariable' => \PoPWPSchema\CustomPosts\Environment::TREAT_CUSTOMPOST_EDIT_URL_AS_SENSITIVE_DATA,
                'module' => SchemaTypeModuleResolver::SCHEMA_CUSTOMPOSTS,
                'option' => SchemaTypeModuleResolver::OPTION_TREAT_CUSTOMPOST_EDIT_URL_AS_SENSITIVE_DATA,
            ],
            // Custom post, if there is only one custom type, use it instead of the Union
            [
                'class' => CustomPostsModule::class,
                'envVariable' => CustomPostsEnvironment::USE_SINGLE_TYPE_INSTEAD_OF_CUSTOMPOST_UNION_TYPE,
                'module' => SchemaTypeModuleResolver::SCHEMA_CUSTOMPOSTS,
                'option' => SchemaTypeModuleResolver::OPTION_USE_SINGLE_TYPE_INSTEAD_OF_UNION_TYPE,
            ],
            [
                'class' => CustomPostsModule::class,
                'envVariable' => CustomPostsEnvironment::QUERYABLE_CUSTOMPOST_TYPES,
                'module' => SchemaTypeModuleResolver::SCHEMA_CUSTOMPOSTS,
                'option' => ModuleSettingOptions::CUSTOMPOST_TYPES,
            ],
            // Blocks, if there is only one custom type, use it instead of the Union
            [
                'class' => BlocksModule::class,
                'envVariable' => BlocksEnvironment::USE_SINGLE_TYPE_INSTEAD_OF_BLOCK_UNION_TYPE,
                'module' => SchemaTypeModuleResolver::SCHEMA_BLOCKS,
                'option' => SchemaTypeModuleResolver::OPTION_USE_SINGLE_TYPE_INSTEAD_OF_UNION_TYPE,
            ],
            // Blocks: treat the block type registry as sensitive data
            [
                'class' => BlocksModule::class,
                'envVariable' => BlocksEnvironment::TREAT_BLOCK_TYPES_AS_SENSITIVE_DATA,
                'module' => SchemaTypeModuleResolver::SCHEMA_BLOCKS,
                'option' => SchemaTypeModuleResolver::OPTION_TREAT_BLOCK_TYPES_AS_SENSITIVE_DATA,
            ],
            // White/Blacklisted entries to Root.optionValue
            [
                'class' => SettingsModule::class,
                'envVariable' => SettingsEnvironment::SETTINGS_ENTRIES,
                'module' => SchemaTypeModuleResolver::SCHEMA_SETTINGS,
                'option' => ModuleSettingOptions::ENTRIES,
                // Remove whitespaces, and empty entries (they mess up with regex)
                'callback' => fn (array $value) => array_filter(array_map(trim(...), $value)),
            ],
            [
                'class' => SettingsModule::class,
                'envVariable' => SettingsEnvironment::SETTINGS_BEHAVIOR,
                'module' => SchemaTypeModuleResolver::SCHEMA_SETTINGS,
                'option' => ModuleSettingOptions::BEHAVIOR,
            ],
            // Enable the “sensitive” data: in the admin endpoint it will already
            // be set by configuration. Otherwise, it uses this mapping
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::EXPOSE_SENSITIVE_DATA_IN_SCHEMA,
                'module' => SchemaConfigurationFunctionalityModuleResolver::SCHEMA_EXPOSE_SENSITIVE_DATA,
                'option' => ModuleSettingOptions::DEFAULT_VALUE,
            ],
            // White/Blacklisted entries to CustomPost.meta
            [
                'class' => CustomPostMetaModule::class,
                'envVariable' => CustomPostMetaEnvironment::CUSTOMPOST_META_ENTRIES,
                'module' => MetaSchemaTypeModuleResolver::SCHEMA_CUSTOMPOST_META,
                'option' => ModuleSettingOptions::ENTRIES,
                // Remove whitespaces, and empty entries (they mess up with regex)
                'callback' => fn (array $value) => array_filter(array_map(trim(...), $value)),
            ],
            [
                'class' => CustomPostMetaModule::class,
                'envVariable' => CustomPostMetaEnvironment::CUSTOMPOST_META_BEHAVIOR,
                'module' => MetaSchemaTypeModuleResolver::SCHEMA_CUSTOMPOST_META,
                'option' => ModuleSettingOptions::BEHAVIOR,
            ],
            // White/Blacklisted entries to User.meta
            [
                'class' => UserMetaModule::class,
                'envVariable' => UserMetaEnvironment::USER_META_ENTRIES,
                'module' => MetaSchemaTypeModuleResolver::SCHEMA_USER_META,
                'option' => ModuleSettingOptions::ENTRIES,
                // Remove whitespaces, and empty entries (they mess up with regex)
                'callback' => fn (array $value) => array_filter(array_map(trim(...), $value)),
            ],
            [
                'class' => UserMetaModule::class,
                'envVariable' => UserMetaEnvironment::USER_META_BEHAVIOR,
                'module' => MetaSchemaTypeModuleResolver::SCHEMA_USER_META,
                'option' => ModuleSettingOptions::BEHAVIOR,
            ],
            // White/Blacklisted entries to Comment.meta
            [
                'class' => CommentMetaModule::class,
                'envVariable' => CommentMetaEnvironment::COMMENT_META_ENTRIES,
                'module' => MetaSchemaTypeModuleResolver::SCHEMA_COMMENT_META,
                'option' => ModuleSettingOptions::ENTRIES,
                // Remove whitespaces, and empty entries (they mess up with regex)
                'callback' => fn (array $value) => array_filter(array_map(trim(...), $value)),
            ],
            [
                'class' => CommentMetaModule::class,
                'envVariable' => CommentMetaEnvironment::COMMENT_META_BEHAVIOR,
                'module' => MetaSchemaTypeModuleResolver::SCHEMA_COMMENT_META,
                'option' => ModuleSettingOptions::BEHAVIOR,
            ],
            // White/Blacklisted entries to PostTag.meta and PostCategory.meta
            [
                'class' => TaxonomyMetaModule::class,
                'envVariable' => TaxonomyMetaEnvironment::TAXONOMY_META_ENTRIES,
                'module' => MetaSchemaTypeModuleResolver::SCHEMA_TAXONOMY_META,
                'option' => ModuleSettingOptions::ENTRIES,
                // Remove whitespaces, and empty entries (they mess up with regex)
                'callback' => fn (array $value) => array_filter(array_map(trim(...), $value)),
            ],
            [
                'class' => TaxonomyMetaModule::class,
                'envVariable' => TaxonomyMetaEnvironment::TAXONOMY_META_BEHAVIOR,
                'module' => MetaSchemaTypeModuleResolver::SCHEMA_TAXONOMY_META,
                'option' => ModuleSettingOptions::BEHAVIOR,
            ],
            [
                'class' => UserAvatarsModule::class,
                'envVariable' => UserAvatarsEnvironment::USER_AVATAR_DEFAULT_SIZE,
                'module' => SchemaTypeModuleResolver::SCHEMA_USER_AVATARS,
                'option' => SchemaTypeModuleResolver::OPTION_DEFAULT_AVATAR_SIZE,
            ],
            [
                'class' => UserRolesModule::class,
                'envVariable' => UserRolesEnvironment::TREAT_USER_ROLE_AS_SENSITIVE_DATA,
                'module' => SchemaTypeModuleResolver::SCHEMA_USER_ROLES,
                'option' => SchemaTypeModuleResolver::OPTION_TREAT_USER_ROLE_AS_SENSITIVE_DATA,
            ],
            [
                'class' => UserRolesModule::class,
                'envVariable' => UserRolesEnvironment::TREAT_USER_CAPABILITY_AS_SENSITIVE_DATA,
                'module' => SchemaTypeModuleResolver::SCHEMA_USER_ROLES,
                'option' => SchemaTypeModuleResolver::OPTION_TREAT_USER_CAPABILITY_AS_SENSITIVE_DATA,
            ],
            // Meta keys
            [
                'class' => MetaModule::class,
                'envVariable' => MetaEnvironment::TREAT_ENTITY_META_KEYS_AS_SENSITIVE_DATA,
                'module' => MetaSchemaTypeModuleResolver::SCHEMA_META,
                'option' => MetaSchemaTypeModuleResolver::OPTION_TREAT_META_KEYS_AS_SENSITIVE_DATA,
            ],
            [
                'class' => CommentMetaModule::class,
                'envVariable' => CommentMetaEnvironment::TREAT_COMMENT_META_KEYS_AS_SENSITIVE_DATA,
                'module' => MetaSchemaTypeModuleResolver::SCHEMA_COMMENT_META,
                'option' => MetaSchemaTypeModuleResolver::OPTION_TREAT_META_KEYS_AS_SENSITIVE_DATA,
            ],
            [
                'class' => CustomPostMetaModule::class,
                'envVariable' => CustomPostMetaEnvironment::TREAT_CUSTOMPOST_META_KEYS_AS_SENSITIVE_DATA,
                'module' => MetaSchemaTypeModuleResolver::SCHEMA_CUSTOMPOST_META,
                'option' => MetaSchemaTypeModuleResolver::OPTION_TREAT_META_KEYS_AS_SENSITIVE_DATA,
            ],
            [
                'class' => TaxonomyMetaModule::class,
                'envVariable' => TaxonomyMetaEnvironment::TREAT_TAXONOMY_META_KEYS_AS_SENSITIVE_DATA,
                'module' => MetaSchemaTypeModuleResolver::SCHEMA_TAXONOMY_META,
                'option' => MetaSchemaTypeModuleResolver::OPTION_TREAT_META_KEYS_AS_SENSITIVE_DATA,
            ],
            [
                'class' => UserMetaModule::class,
                'envVariable' => UserMetaEnvironment::TREAT_USER_META_KEYS_AS_SENSITIVE_DATA,
                'module' => MetaSchemaTypeModuleResolver::SCHEMA_USER_META,
                'option' => MetaSchemaTypeModuleResolver::OPTION_TREAT_META_KEYS_AS_SENSITIVE_DATA,
            ],
            // Payloadable types for mutations
            [
                'class' => \PoPCMSSchema\CommentMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CommentMutations\Environment::USE_PAYLOADABLE_COMMENT_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CommentMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CommentMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_COMMENT_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CustomPostCategoryMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CustomPostCategoryMutations\Environment::USE_PAYLOADABLE_CUSTOMPOSTCATEGORY_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CustomPostCategoryMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CustomPostCategoryMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_CUSTOMPOSTCATEGORY_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CustomPostMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CustomPostMutations\Environment::USE_PAYLOADABLE_CUSTOMPOST_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CustomPostMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CustomPostMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_CUSTOMPOST_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CustomPostTagMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CustomPostTagMutations\Environment::USE_PAYLOADABLE_CUSTOMPOSTTAG_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CustomPostTagMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CustomPostTagMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_CUSTOMPOSTTAG_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CustomPostMediaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CustomPostMediaMutations\Environment::USE_PAYLOADABLE_CUSTOMPOSTMEDIA_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CustomPostMediaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CustomPostMediaMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_CUSTOMPOSTMEDIA_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\UserStateMutations\Module::class,
                'envVariable' => \PoPCMSSchema\UserStateMutations\Environment::USE_PAYLOADABLE_USERSTATE_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\UserStateMutations\Module::class,
                'envVariable' => \PoPCMSSchema\UserStateMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_USERSTATE_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\MediaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\MediaMutations\Environment::USE_PAYLOADABLE_MEDIA_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\MediaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\MediaMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_MEDIA_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\UserMutations\Module::class,
                'envVariable' => \PoPCMSSchema\UserMutations\Environment::USE_PAYLOADABLE_USER_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\UserMutations\Module::class,
                'envVariable' => \PoPCMSSchema\UserMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_USER_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\UserMetaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\UserMetaMutations\Environment::USE_PAYLOADABLE_USER_META_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\UserMetaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\UserMetaMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_USER_META_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CustomPostMetaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CustomPostMetaMutations\Environment::USE_PAYLOADABLE_CUSTOMPOST_META_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CustomPostMetaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CustomPostMetaMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_CUSTOMPOST_META_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CommentMetaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CommentMetaMutations\Environment::USE_PAYLOADABLE_COMMENT_META_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CommentMetaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CommentMetaMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_COMMENT_META_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CategoryMetaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CategoryMetaMutations\Environment::USE_PAYLOADABLE_CATEGORY_META_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CategoryMetaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CategoryMetaMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_CATEGORY_META_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\TagMetaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\TagMetaMutations\Environment::USE_PAYLOADABLE_TAG_META_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\TagMetaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\TagMetaMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_TAG_META_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CategoryMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CategoryMutations\Environment::USE_PAYLOADABLE_CATEGORY_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\CategoryMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CategoryMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_CATEGORY_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\TagMutations\Module::class,
                'envVariable' => \PoPCMSSchema\TagMutations\Environment::USE_PAYLOADABLE_TAG_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\TagMutations\Module::class,
                'envVariable' => \PoPCMSSchema\TagMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_TAG_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\MenuMutations\Module::class,
                'envVariable' => \PoPCMSSchema\MenuMutations\Environment::USE_PAYLOADABLE_MENU_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value !== MutationPayloadTypeOptions::DO_NOT_USE_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            [
                'class' => \PoPCMSSchema\MenuMutations\Module::class,
                'envVariable' => \PoPCMSSchema\MenuMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_MENU_MUTATIONS,
                'module' => SchemaConfigurationFunctionalityModuleResolver::MUTATIONS,
                'option' => SchemaConfigurationFunctionalityModuleResolver::OPTION_USE_PAYLOADABLE_MUTATIONS_DEFAULT_VALUE,
                'callback' => fn ($value) => $value === MutationPayloadTypeOptions::USE_AND_QUERY_PAYLOAD_TYPES_FOR_MUTATIONS,
            ],
            // Sensitive data
            [
                'class' => \PoPCMSSchema\CustomPostUserMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CustomPostUserMutations\Environment::TREAT_AUTHOR_INPUT_IN_CUSTOMPOST_MUTATION_AS_SENSITIVE_DATA,
                'module' => MutationSchemaTypeModuleResolver::SCHEMA_CUSTOMPOST_USER_MUTATIONS,
                'option' => MutationSchemaTypeModuleResolver::OPTION_TREAT_AUTHOR_INPUT_IN_CUSTOMPOST_MUTATION_AS_SENSITIVE_DATA,
            ],
            [
                'class' => \PoPCMSSchema\MediaMutations\Module::class,
                'envVariable' => \PoPCMSSchema\MediaMutations\Environment::REJECT_UNSAFE_URLS,
                'module' => MutationSchemaTypeModuleResolver::SCHEMA_MEDIA_MUTATIONS,
                'option' => MutationSchemaTypeModuleResolver::OPTION_REJECT_UNSAFE_URLS,
            ],
        ];
    }

    /**
     * Define the values for certain environment constants from the plugin settings
     * @return array<int,array{"class": class-string<ModuleInterface>, envVariable: string, callback: callable}>
     */
    protected function getEnvironmentConstantsFromCallbacksMapping(): array
    {
        return [
            [
                'class' => \PoPCMSSchema\CommentMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CommentMutations\Environment::MUST_USER_BE_LOGGED_IN_TO_ADD_COMMENT,
                'callback' => fn () => get_option('comment_registration') === '1',
            ],
            [
                'class' => \PoPCMSSchema\CommentMutations\Module::class,
                'envVariable' => \PoPCMSSchema\CommentMutations\Environment::REQUIRE_COMMENTER_NAME_AND_EMAIL,
                'callback' => fn () => get_option('require_name_email') === '1',
            ],
            /**
             * For a Multisite network based on subfolders,
             * remove the subfolder path from the REQUEST_URI
             */
            [
                'class' => \PoPCMSSchema\SchemaCommons\Module::class,
                'envVariable' => \PoPCMSSchema\SchemaCommons\Environment::OVERRIDE_REQUEST_URI,
                'callback' => fn () => is_multisite() && !is_subdomain_install(),
            ],
        ];
    }

    /**
     * All the environment variables to override
     * @return array<int,array{class: class-string<ModuleInterface>, envVariable: string}>
     */
    protected function getEnvVariablesToWPConfigConstantsMapping(): array
    {
        return [
            [
                'class' => Module::class,
                'envVariable' => Environment::ENABLE_SCHEMA_TUTORIAL_PAGE,
            ],
            [
                'class' => LoggerModule::class,
                'envVariable' => LoggerEnvironment::ENABLE_LOGS,
            ],
            [
                'class' => LoggerModule::class,
                'envVariable' => LoggerEnvironment::ENABLE_LOGS_BY_SEVERITY,
            ],
            [
                'class' => Module::class,
                'envVariable' => Environment::INSTALL_PLUGIN_SETUP_DATA,
            ],
            [
                'class' => Module::class,
                'envVariable' => Environment::ADD_EXCERPT_AS_DESCRIPTION,
            ],
            [
                'class' => GraphQLEndpointForWPModule::class,
                'envVariable' => GraphQLEndpointForWPEnvironment::GRAPHQL_API_ENDPOINT,
            ],
            [
                'class' => GraphQLClientsForWPModule::class,
                'envVariable' => GraphQLClientsForWPEnvironment::GRAPHIQL_CLIENT_ENDPOINT,
            ],
            [
                'class' => GraphQLClientsForWPModule::class,
                'envVariable' => GraphQLClientsForWPEnvironment::VOYAGER_CLIENT_ENDPOINT,
            ],
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::NAMESPACE_TYPES_AND_INTERFACES,
            ],
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::EXPOSE_SENSITIVE_DATA_IN_SCHEMA,
            ],
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::PROPAGATE_NULL_TO_NEAREST_NULLABLE_PARENT,
            ],
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::COERCE_OUTPUT_VALUES,
            ],
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::ADD_RESPONSE_PATH_TO_ERRORS,
            ],
            [
                'class' => ComponentModelModule::class,
                'envVariable' => ComponentModelEnvironment::RETURN_NO_DATA_ON_REQUEST_ERRORS,
            ],
        ];
    }

    /**
     * Get the fixed configuration for all components required in the plugin
     *
     * @return array<class-string<ModuleInterface>,array<string,mixed>> [key]: Module class, [value]: Configuration
     */
    protected function getPredefinedModuleClassConfiguration(): array
    {
        $moduleRegistry = SystemModuleRegistryFacade::getInstance();
        $mainPluginURL = PluginApp::getMainPlugin()->getPluginURL();

        $moduleClassConfiguration = [];
        $moduleClassConfiguration[\PoP\Root\Module::class] = [
            /**
             * Can pass state for "variables" and "actions"
             */
            RootEnvironment::ENABLE_PASSING_STATE_VIA_REQUEST => true,
        ];
        $moduleClassConfiguration[ComponentModelModule::class] = [
            ComponentModelEnvironment::ENABLE_FEEDBACK_CATEGORY_EXTENSIONS => [
                FeedbackCategories::WARNING,
                // FeedbackCategories::NOTICE,
                // FeedbackCategories::SUGGESTION,
            ],
            ComponentModelEnvironment::ENABLE_TYPENAME_GLOBAL_FIELDS => false,
            /**
             * Enable Mutations?
             */
            ComponentModelEnvironment::ENABLE_MUTATIONS => $moduleRegistry->isModuleEnabled(SchemaConfigurationFunctionalityModuleResolver::MUTATIONS),
        ];
        $moduleClassConfiguration[GraphQLClientsForWPModule::class] = [
            GraphQLClientsForWPEnvironment::GRAPHQL_CLIENTS_COMPONENT_URL => $mainPluginURL . 'vendor/graphql-by-pop/graphql-clients-for-wp',
        ];
        $moduleClassConfiguration[\PoPAPI\APIEndpointsForWP\Module::class] = [
            // Disable the Native endpoint
            \PoPAPI\APIEndpointsForWP\Environment::DISABLE_NATIVE_API_ENDPOINT => true,
        ];
        $moduleClassConfiguration[CustomPostsModule::class] = [
            // The default queryable custom post types are defined by this plugin
            CustomPostsEnvironment::DISABLE_PACKAGES_ADDING_DEFAULT_QUERYABLE_CUSTOMPOST_TYPES => true,
        ];
        $moduleClassConfiguration[GuzzleHTTPModule::class] = [
            // Set the referer
            GuzzleHTTPEnvironment::GUZZLE_REQUEST_REFERER => home_url(),
        ];
        $moduleClassConfiguration[LoggerModule::class] = [
            LoggerEnvironment::LOGS_DIR => PluginEnvironment::getLogsDir(),
        ];

        return $moduleClassConfiguration;
    }

    /**
     * Get the fixed configuration for all components required in the plugin
     * when requesting some specific group in the admin endpoint
     *
     * @param AdminGraphQLEndpointGroups|null $endpointGroup `null` when requesting a custom admin endpoint group
     * @return array<class-string<ModuleInterface>,array<string,mixed>> [key]: Module class, [value]: Configuration
     */
    protected function doGetPredefinedAdminEndpointModuleClassConfiguration(?AdminGraphQLEndpointGroups $endpointGroup): array
    {
        /** @var array<class-string<ModuleInterface>,array<string,mixed>> */
        $moduleClassConfiguration = [
            ComponentModelModule::class => [
                // Show exception messages in the admin endpoints
                ComponentModelEnvironment::SEND_EXCEPTION_ERROR_MESSAGES => true,
                ComponentModelEnvironment::SEND_EXCEPTION_TRACES => true,
            ]
        ];

        /**
         * The internal GraphQL server receives the configuration
         * of the default admin endpoint. Its responses are processed
         * by the plugin and its extensions, which expect the shape
         * of the response that does not follow the GraphQL spec
         * compliance options, so never enable them there.
         */
        if (AppHelpers::isInternalGraphQLServerAppThread()) {
            $moduleClassConfiguration[ComponentModelModule::class][ComponentModelEnvironment::PROPAGATE_NULL_TO_NEAREST_NULLABLE_PARENT] = false;
            $moduleClassConfiguration[ComponentModelModule::class][ComponentModelEnvironment::COERCE_OUTPUT_VALUES] = false;
            $moduleClassConfiguration[ComponentModelModule::class][ComponentModelEnvironment::ADD_RESPONSE_PATH_TO_ERRORS] = false;
            $moduleClassConfiguration[ComponentModelModule::class][ComponentModelEnvironment::RETURN_NO_DATA_ON_REQUEST_ERRORS] = false;
        }
        if ($endpointGroup === AdminGraphQLEndpointGroups::PLUGIN_OWN_USE) {
            /** @var array<class-string<ModuleInterface>,array<string,mixed>> */
            return array_merge_recursive(
                $moduleClassConfiguration,
                [
                    GraphQLParserModule::class => [
                        // No need for these, then directly disable them to have a clear state on the config
                        GraphQLParserEnvironment::ENABLE_COMPOSABLE_DIRECTIVES => false,
                        GraphQLParserEnvironment::ENABLE_START_END_HELPER_DIRECTIVES => false,
                        GraphQLParserEnvironment::ENABLE_MULTIFIELD_DIRECTIVES => false,
                    ],
                    ComponentModelModule::class => [
                        // Enable the "self" fields
                        ComponentModelEnvironment::ENABLE_SELF_FIELD => true,
                        // Enable the “sensitive” data
                        ComponentModelEnvironment::EXPOSE_SENSITIVE_DATA_IN_SCHEMA => true,
                        // The plugin's own clients expect the response without the GraphQL spec compliance options
                        ComponentModelEnvironment::PROPAGATE_NULL_TO_NEAREST_NULLABLE_PARENT => false,
                        ComponentModelEnvironment::COERCE_OUTPUT_VALUES => false,
                        ComponentModelEnvironment::ADD_RESPONSE_PATH_TO_ERRORS => false,
                        ComponentModelEnvironment::RETURN_NO_DATA_ON_REQUEST_ERRORS => false,
                    ],
                    GraphQLServerModule::class => [
                        // Expose global fields
                        GraphQLServerEnvironment::EXPOSE_GLOBAL_FIELDS_IN_GRAPHQL_SCHEMA => true,
                        GraphQLServerEnvironment::EXPOSE_GLOBAL_FIELDS_IN_ROOT_TYPE_ONLY_IN_GRAPHQL_SCHEMA => false,
                        // Enable Nested mutations
                        GraphQLServerEnvironment::ENABLE_NESTED_MUTATIONS => true,
                    ],
                    EngineModule::class => [
                        // Do not disable redundant mutation fields in the root type
                        EngineEnvironment::DISABLE_REDUNDANT_ROOT_TYPE_MUTATION_FIELDS => false,
                    ],

                    // Do not use the Payloadable types for mutations
                    \PoPCMSSchema\CommentMutations\Module::class => [
                        \PoPCMSSchema\CommentMutations\Environment::USE_PAYLOADABLE_COMMENT_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\CustomPostCategoryMutations\Module::class => [
                        \PoPCMSSchema\CustomPostCategoryMutations\Environment::USE_PAYLOADABLE_CUSTOMPOSTCATEGORY_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\CustomPostMutations\Module::class => [
                        \PoPCMSSchema\CustomPostMutations\Environment::USE_PAYLOADABLE_CUSTOMPOST_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\CustomPostTagMutations\Module::class => [
                        \PoPCMSSchema\CustomPostTagMutations\Environment::USE_PAYLOADABLE_CUSTOMPOSTTAG_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\CustomPostMediaMutations\Module::class => [
                        \PoPCMSSchema\CustomPostMediaMutations\Environment::USE_PAYLOADABLE_CUSTOMPOSTMEDIA_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\UserStateMutations\Module::class => [
                        \PoPCMSSchema\UserStateMutations\Environment::USE_PAYLOADABLE_USERSTATE_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\MediaMutations\Module::class => [
                        \PoPCMSSchema\MediaMutations\Environment::USE_PAYLOADABLE_MEDIA_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\UserMutations\Module::class => [
                        \PoPCMSSchema\UserMutations\Environment::USE_PAYLOADABLE_USER_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\UserMetaMutations\Module::class => [
                        \PoPCMSSchema\UserMetaMutations\Environment::USE_PAYLOADABLE_USER_META_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\CustomPostMetaMutations\Module::class => [
                        \PoPCMSSchema\CustomPostMetaMutations\Environment::USE_PAYLOADABLE_CUSTOMPOST_META_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\CommentMetaMutations\Module::class => [
                        \PoPCMSSchema\CommentMetaMutations\Environment::USE_PAYLOADABLE_COMMENT_META_MUTATIONS => false,
                    ],
                ]
            );
        }

        if ($endpointGroup === AdminGraphQLEndpointGroups::BLOCK_EDITOR) {
            /** @var array<class-string<ModuleInterface>,array<string,mixed>> */
            return array_merge_recursive(
                $moduleClassConfiguration,
                [
                    ComponentModelModule::class => [
                        // Enable the "self" fields
                        ComponentModelEnvironment::ENABLE_SELF_FIELD => true,
                        // Enable the “sensitive” data
                        ComponentModelEnvironment::EXPOSE_SENSITIVE_DATA_IN_SCHEMA => true,
                        // The plugin's own clients expect the response without the GraphQL spec compliance options
                        ComponentModelEnvironment::PROPAGATE_NULL_TO_NEAREST_NULLABLE_PARENT => false,
                        ComponentModelEnvironment::COERCE_OUTPUT_VALUES => false,
                        ComponentModelEnvironment::ADD_RESPONSE_PATH_TO_ERRORS => false,
                        ComponentModelEnvironment::RETURN_NO_DATA_ON_REQUEST_ERRORS => false,
                    ],
                    GraphQLParserModule::class => [
                        GraphQLParserEnvironment::ENABLE_COMPOSABLE_DIRECTIVES => true,
                        GraphQLParserEnvironment::ENABLE_START_END_HELPER_DIRECTIVES => true,
                        GraphQLParserEnvironment::ENABLE_MULTIFIELD_DIRECTIVES => true,
                    ],
                    GraphQLServerModule::class => [
                        // Expose global fields
                        GraphQLServerEnvironment::EXPOSE_GLOBAL_FIELDS_IN_GRAPHQL_SCHEMA => true,
                        GraphQLServerEnvironment::EXPOSE_GLOBAL_FIELDS_IN_ROOT_TYPE_ONLY_IN_GRAPHQL_SCHEMA => true,
                        // Enable Nested mutations
                        GraphQLServerEnvironment::ENABLE_NESTED_MUTATIONS => false,
                    ],

                    /**
                     * Allow access to all custom post types and taxonomies,
                     * and also set no limit for them.
                     *
                     * Notice that, because we haven't registered this plugin's CPTs yet,
                     * the list here will not contain them. Same with taxonomies.
                     */
                    CustomPostsModule::class => [
                        CustomPostsEnvironment::QUERYABLE_CUSTOMPOST_TYPES => get_post_types(),
                        CustomPostsEnvironment::CUSTOMPOST_LIST_MAX_LIMIT => -1,
                    ],
                    TagsModule::class => [
                        TagsEnvironment::QUERYABLE_TAG_TAXONOMIES => get_taxonomies(['hierarchical' => false]),
                        TagsEnvironment::TAG_LIST_MAX_LIMIT => -1,
                    ],
                    CategoriesModule::class => [
                        CategoriesEnvironment::QUERYABLE_CATEGORY_TAXONOMIES => get_taxonomies(['hierarchical' => true]),
                        CategoriesEnvironment::CATEGORY_LIST_MAX_LIMIT => -1,
                    ],

                    // No limit in retrieving posts/users/etc
                    PostsModule::class => [
                        PostsEnvironment::POST_LIST_MAX_LIMIT => -1,
                    ],
                    UsersModule::class => [
                        UsersEnvironment::USER_LIST_MAX_LIMIT => -1,
                    ],
                    CommentsModule::class => [
                        CommentsEnvironment::COMMENT_LIST_MAX_LIMIT => -1,
                    ],
                    MediaModule::class => [
                        MediaEnvironment::MEDIA_LIST_MAX_LIMIT => -1,
                    ],
                    MenusModule::class => [
                        MenusEnvironment::MENU_LIST_MAX_LIMIT => -1,
                    ],
                    PagesModule::class => [
                        PagesEnvironment::PAGE_LIST_MAX_LIMIT => -1,
                    ],

                    // Allow access to all entries for Root.optionValue
                    SettingsModule::class => [
                        SettingsEnvironment::SETTINGS_ENTRIES => [],
                        SettingsEnvironment::SETTINGS_BEHAVIOR => Behaviors::DENY->value,
                    ],

                    // Allow access to all meta values
                    CustomPostMetaModule::class => [
                        CustomPostMetaEnvironment::CUSTOMPOST_META_ENTRIES => [],
                        CustomPostMetaEnvironment::CUSTOMPOST_META_BEHAVIOR => Behaviors::DENY->value,
                    ],
                    UserMetaModule::class => [
                        UserMetaEnvironment::USER_META_ENTRIES => [],
                        UserMetaEnvironment::USER_META_BEHAVIOR => Behaviors::DENY->value,
                    ],
                    CommentMetaModule::class => [
                        CommentMetaEnvironment::COMMENT_META_ENTRIES => [],
                        CommentMetaEnvironment::COMMENT_META_BEHAVIOR => Behaviors::DENY->value,
                    ],
                    TaxonomyMetaModule::class => [
                        TaxonomyMetaEnvironment::TAXONOMY_META_ENTRIES => [],
                        TaxonomyMetaEnvironment::TAXONOMY_META_BEHAVIOR => Behaviors::DENY->value,
                    ],

                    // Do use the Payloadable types for mutations
                    \PoPCMSSchema\CommentMutations\Module::class => [
                        \PoPCMSSchema\CommentMutations\Environment::USE_PAYLOADABLE_COMMENT_MUTATIONS => true,
                        \PoPCMSSchema\CommentMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_COMMENT_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\CustomPostCategoryMutations\Module::class => [
                        \PoPCMSSchema\CustomPostCategoryMutations\Environment::USE_PAYLOADABLE_CUSTOMPOSTCATEGORY_MUTATIONS => true,
                        \PoPCMSSchema\CustomPostCategoryMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_CUSTOMPOSTCATEGORY_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\CustomPostMutations\Module::class => [
                        \PoPCMSSchema\CustomPostMutations\Environment::USE_PAYLOADABLE_CUSTOMPOST_MUTATIONS => true,
                        \PoPCMSSchema\CustomPostMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_CUSTOMPOST_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\CustomPostTagMutations\Module::class => [
                        \PoPCMSSchema\CustomPostTagMutations\Environment::USE_PAYLOADABLE_CUSTOMPOSTTAG_MUTATIONS => true,
                        \PoPCMSSchema\CustomPostTagMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_CUSTOMPOSTTAG_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\CustomPostMediaMutations\Module::class => [
                        \PoPCMSSchema\CustomPostMediaMutations\Environment::USE_PAYLOADABLE_CUSTOMPOSTMEDIA_MUTATIONS => true,
                        \PoPCMSSchema\CustomPostMediaMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_CUSTOMPOSTMEDIA_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\UserStateMutations\Module::class => [
                        \PoPCMSSchema\UserStateMutations\Environment::USE_PAYLOADABLE_USERSTATE_MUTATIONS => true,
                        \PoPCMSSchema\UserStateMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_USERSTATE_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\MediaMutations\Module::class => [
                        \PoPCMSSchema\MediaMutations\Environment::USE_PAYLOADABLE_MEDIA_MUTATIONS => true,
                        \PoPCMSSchema\MediaMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_MEDIA_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\UserMutations\Module::class => [
                        \PoPCMSSchema\UserMutations\Environment::USE_PAYLOADABLE_USER_MUTATIONS => true,
                        \PoPCMSSchema\UserMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_USER_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\UserMetaMutations\Module::class => [
                        \PoPCMSSchema\UserMetaMutations\Environment::USE_PAYLOADABLE_USER_META_MUTATIONS => true,
                        \PoPCMSSchema\UserMetaMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_USER_META_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\CustomPostMetaMutations\Module::class => [
                        \PoPCMSSchema\CustomPostMetaMutations\Environment::USE_PAYLOADABLE_CUSTOMPOST_META_MUTATIONS => true,
                        \PoPCMSSchema\CustomPostMetaMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_CUSTOMPOST_META_MUTATIONS => false,
                    ],
                    \PoPCMSSchema\CommentMetaMutations\Module::class => [
                        \PoPCMSSchema\CommentMetaMutations\Environment::USE_PAYLOADABLE_COMMENT_META_MUTATIONS => true,
                        \PoPCMSSchema\CommentMetaMutations\Environment::ADD_FIELDS_TO_QUERY_PAYLOADABLE_COMMENT_META_MUTATIONS => false,
                    ],
                ]
            );
        }

        return $moduleClassConfiguration;
    }

    /**
     * Return the opposite value
     */
    protected function opposite(bool $value): bool
    {
        return !$value;
    }

    /**
     * @return array<mixed[]>
     */
    protected function getModuleToModuleClassConfigurationMapping(): array
    {
        return [
            [
                'module' => EndpointFunctionalityModuleResolver::SINGLE_ENDPOINT,
                'class' => GraphQLEndpointForWPModule::class,
                'envVariable' => GraphQLEndpointForWPEnvironment::DISABLE_GRAPHQL_API_ENDPOINT,
                'callback' => $this->opposite(...),
            ],
            [
                'module' => ClientFunctionalityModuleResolver::GRAPHIQL_FOR_SINGLE_ENDPOINT,
                'class' => GraphQLClientsForWPModule::class,
                'envVariable' => GraphQLClientsForWPEnvironment::DISABLE_GRAPHIQL_CLIENT_ENDPOINT,
                'callback' => $this->opposite(...),
            ],
            [
                'module' => ClientFunctionalityModuleResolver::INTERACTIVE_SCHEMA_FOR_SINGLE_ENDPOINT,
                'class' => GraphQLClientsForWPModule::class,
                'envVariable' => GraphQLClientsForWPEnvironment::DISABLE_VOYAGER_CLIENT_ENDPOINT,
                'callback' => $this->opposite(...),
            ],
        ];
    }

    /**
     * Provide the list of modules to check if they are enabled and,
     * if they are not, what component classes must skip initialization
     *
     * @return array<string,array<class-string<ModuleInterface>>>
     */
    protected function getModuleClassesToSkipIfModuleDisabled(): array
    {
        return [
            SchemaTypeModuleResolver::SCHEMA_CUSTOMPOSTS => [
                CustomPostsModule::class,
                \PoPCMSSchema\CustomPostsWP\Module::class,
                \PoPCMSSchema\CustomPostMedia\Module::class,
                \PoPCMSSchema\CustomPostMediaWP\Module::class,
                \PoPWPSchema\CustomPosts\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_POSTS => [
                PostsModule::class,
                \PoPCMSSchema\PostsWP\Module::class,
                \PoPWPSchema\Posts\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_BLOCKS => [
                \PoPWPSchema\Blocks\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_COMMENTS => [
                CommentsModule::class,
                \PoPCMSSchema\CommentsWP\Module::class,
                \PoPWPSchema\Comments\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_USERS => [
                UsersModule::class,
                \PoPCMSSchema\UsersWP\Module::class,
                \PoPCMSSchema\UserState\Module::class,
                \PoPCMSSchema\UserStateWP\Module::class,
                \PoPCMSSchema\UserStateMutations\Module::class,
                \PoPCMSSchema\UserStateMutationsWP\Module::class,
                \PoPWPSchema\Users\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_USER_ROLES => [
                UserRolesModule::class,
                \PoPCMSSchema\UserRolesWP\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_USER_AVATARS => [
                UserAvatarsModule::class,
                \PoPCMSSchema\UserAvatarsWP\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_PAGES => [
                PagesModule::class,
                \PoPCMSSchema\PagesWP\Module::class,
                \PoPWPSchema\Pages\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_MEDIA => [
                \PoPCMSSchema\CustomPostMedia\Module::class,
                \PoPCMSSchema\CustomPostMediaWP\Module::class,
                MediaModule::class,
                \PoPWPSchema\Media\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_SITE => [
                \PoPWPSchema\Site\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_MULTISITE => [
                \PoPWPSchema\Multisite\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_PAGEBUILDER => [
                \PoPWPSchema\PageBuilder\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_TAGS => [
                TagsModule::class,
                \PoPCMSSchema\TagsWP\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_POST_TAGS => [
                \PoPCMSSchema\PostTags\Module::class,
                \PoPCMSSchema\PostTagsWP\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_CATEGORIES => [
                CategoriesModule::class,
                \PoPCMSSchema\CategoriesWP\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_POST_CATEGORIES => [
                \PoPCMSSchema\PostCategories\Module::class,
                \PoPCMSSchema\PostCategoriesWP\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_MENUS => [
                MenusModule::class,
                \PoPCMSSchema\MenusWP\Module::class,
                \PoPWPSchema\Menus\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_MENU_MUTATIONS => [
                \PoPCMSSchema\MenuMutations\Module::class,
                \PoPCMSSchema\MenuMutationsWP\Module::class,
            ],
            SchemaTypeModuleResolver::SCHEMA_SETTINGS => [
                SettingsModule::class,
                \PoPCMSSchema\SettingsWP\Module::class,
                \PoPWPSchema\Settings\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_USER_STATE_MUTATIONS => [
                \PoPCMSSchema\UserStateMutations\Module::class,
                \PoPCMSSchema\UserStateMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_USER_META_MUTATIONS => [
                \PoPCMSSchema\UserMetaMutations\Module::class,
                \PoPCMSSchema\UserMetaMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_USER_MUTATIONS => [
                \PoPCMSSchema\UserMutations\Module::class,
                \PoPCMSSchema\UserMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_CUSTOMPOST_USER_MUTATIONS => [
                \PoPCMSSchema\CustomPostUserMutations\Module::class,
                \PoPCMSSchema\CustomPostUserMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_CUSTOMPOST_MUTATIONS => [
                \PoPCMSSchema\CustomPostMutations\Module::class,
                \PoPCMSSchema\CustomPostMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_CUSTOMPOST_META_MUTATIONS => [
                \PoPCMSSchema\CustomPostMetaMutations\Module::class,
                \PoPCMSSchema\CustomPostMetaMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_PAGE_MUTATIONS => [
                \PoPCMSSchema\PageMutations\Module::class,
                \PoPCMSSchema\PageMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_POST_MUTATIONS => [
                \PoPCMSSchema\PostMutations\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_POST_META_MUTATIONS => [
                \PoPCMSSchema\PostMetaMutations\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_PAGE_META_MUTATIONS => [
                \PoPCMSSchema\PageMetaMutations\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_MEDIA_MUTATIONS => [
                \PoPCMSSchema\MediaMutations\Module::class,
                \PoPCMSSchema\MediaMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_CUSTOMPOSTMEDIA_MUTATIONS => [
                \PoPCMSSchema\CustomPostMediaMutations\Module::class,
                \PoPCMSSchema\CustomPostMediaMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_PAGEMEDIA_MUTATIONS => [
                \PoPCMSSchema\PageMediaMutations\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_POSTMEDIA_MUTATIONS => [
                \PoPCMSSchema\PostMediaMutations\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_TAG_MUTATIONS => [
                \PoPCMSSchema\TagMutations\Module::class,
                \PoPCMSSchema\TagMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_CUSTOMPOST_TAG_MUTATIONS => [
                \PoPCMSSchema\CustomPostTagMutations\Module::class,
                \PoPCMSSchema\CustomPostTagMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_POST_TAG_MUTATIONS => [
                \PoPCMSSchema\PostTagMutations\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_CATEGORY_MUTATIONS => [
                \PoPCMSSchema\CategoryMutations\Module::class,
                \PoPCMSSchema\CategoryMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_CUSTOMPOST_CATEGORY_MUTATIONS => [
                \PoPCMSSchema\CustomPostCategoryMutations\Module::class,
                \PoPCMSSchema\CustomPostCategoryMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_POST_CATEGORY_MUTATIONS => [
                \PoPCMSSchema\PostCategoryMutations\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_CATEGORY_META_MUTATIONS => [
                \PoPCMSSchema\CategoryMetaMutations\Module::class,
                \PoPCMSSchema\CategoryMetaMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_CUSTOMPOST_CATEGORY_META_MUTATIONS => [
                \PoPCMSSchema\CustomPostCategoryMetaMutations\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_POST_CATEGORY_META_MUTATIONS => [
                \PoPCMSSchema\PostCategoryMetaMutations\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_TAG_META_MUTATIONS => [
                \PoPCMSSchema\TagMetaMutations\Module::class,
                \PoPCMSSchema\TagMetaMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_CUSTOMPOST_TAG_META_MUTATIONS => [
                \PoPCMSSchema\CustomPostTagMetaMutations\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_POST_TAG_META_MUTATIONS => [
                \PoPCMSSchema\PostTagMetaMutations\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_COMMENT_MUTATIONS => [
                \PoPCMSSchema\CommentMutations\Module::class,
                \PoPCMSSchema\CommentMutationsWP\Module::class,
            ],
            MutationSchemaTypeModuleResolver::SCHEMA_COMMENT_META_MUTATIONS => [
                \PoPCMSSchema\CommentMetaMutations\Module::class,
                \PoPCMSSchema\CommentMetaMutationsWP\Module::class,
            ],
            MetaSchemaTypeModuleResolver::SCHEMA_CUSTOMPOST_META => [
                CustomPostMetaModule::class,
                \PoPCMSSchema\CustomPostMetaWP\Module::class,
                \PoPWPSchema\CustomPostMeta\Module::class,
            ],
            MetaSchemaTypeModuleResolver::SCHEMA_USER_META => [
                UserMetaModule::class,
                \PoPCMSSchema\UserMetaWP\Module::class,
                \PoPWPSchema\UserMeta\Module::class,
            ],
            MetaSchemaTypeModuleResolver::SCHEMA_COMMENT_META => [
                CommentMetaModule::class,
                \PoPCMSSchema\CommentMetaWP\Module::class,
                \PoPWPSchema\CommentMeta\Module::class,
            ],
            MetaSchemaTypeModuleResolver::SCHEMA_TAXONOMY_META => [
                TaxonomyMetaModule::class,
                \PoPCMSSchema\TaxonomyMetaWP\Module::class,
                \PoPWPSchema\TaxonomyMeta\Module::class,
            ],
        ];
    }
}
