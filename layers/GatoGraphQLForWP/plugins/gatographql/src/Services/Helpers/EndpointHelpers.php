<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Services\Helpers;

use GatoGraphQL\GatoGraphQL\Enums\AdminGraphQLEndpointGroups;
use GatoGraphQL\GatoGraphQL\Constants\HookNames;
use GatoGraphQL\GatoGraphQL\Constants\RequestParams;
use GatoGraphQL\GatoGraphQL\Services\Menus\PluginMenu;
use PoP\ComponentModel\Configuration\RequestHelpers;
use PoP\Root\App;
use PoP\Root\Services\AbstractBasicService;

use function apply_filters;
use function array_map;
use function is_string;
use function is_admin;
use function admin_url;
use function sprintf;
use function add_query_arg;
use function in_array;
use function array_merge;

class EndpointHelpers extends AbstractBasicService
{
    /** @var string[]|null */
    private ?array $supportedAdminGraphQLEndpointGroups = null;

    private ?PluginMenu $pluginMenu = null;

    final protected function getPluginMenu(): PluginMenu
    {
        if ($this->pluginMenu === null) {
            /** @var PluginMenu */
            $pluginMenu = $this->instanceManager->getInstance(PluginMenu::class);
            $this->pluginMenu = $pluginMenu;
        }
        return $this->pluginMenu;
    }

    /**
     * Indicate if we are requesting the wp-admin endpoint, which
     * powers the GraphiQL/Voyager clients, and can also be invoked
     * by 3rd-party plugins and developers to fetch data for their
     * blocks on the WordPress editor, under:
     *
     *   /wp-admin/edit.php?page=gatographql&action=run_query
     */
    public function isRequestingAdminGraphQLEndpoint(): bool
    {
        return is_admin()
            && 'POST' === App::server('REQUEST_METHOD')
            && App::query('page') === $this->getPluginMenu()->getName()
            && App::query(RequestParams::ACTION) === RequestParams::ACTION_EXECUTE_QUERY;
    }

    /**
     * Indicate if we are requesting the internal wp-admin endpoint
     * used on the WordPress editor to power this plugin's blocks
     * (for the different CPTs: SchemaConfig, ACLs, CCLs, etc), under:
     *
     *   /wp-admin/edit.php?page=gatographql&action=run_query&endpoint_group=pluginOwnUse
     */
    public function isRequestingAdminPluginOwnUseGraphQLEndpoint(): bool
    {
        return $this->isRequestingAdminGraphQLEndpoint()
            && $this->getRequestedPredefinedAdminGraphQLEndpointGroup() === AdminGraphQLEndpointGroups::PLUGIN_OWN_USE;
    }

    /**
     * Indicate if we are requesting the internal wp-admin endpoint
     * used on the WordPress editor to power developer's blocks
     * for their own sites, under:
     *
     *   /wp-admin/edit.php?page=gatographql&action=run_query&endpoint_group=blockEditor
     */
    public function isRequestingAdminBlockEditorGraphQLEndpoint(): bool
    {
        return $this->isRequestingAdminGraphQLEndpoint()
            && $this->getRequestedPredefinedAdminGraphQLEndpointGroup() === AdminGraphQLEndpointGroups::BLOCK_EDITOR;
    }

    /**
     * Indicate if we are requesting the wp-admin endpoint that
     * fetches data for Persisted Queries, under:
     *
     *   /wp-admin/edit.php?page=gatographql&action=run_query&endpoint_group=persistedQuery&persisted_query_id=...
     */
    public function isRequestingAdminPersistedQueryGraphQLEndpoint(): bool
    {
        return $this->isRequestingAdminGraphQLEndpoint()
            && $this->getRequestedPredefinedAdminGraphQLEndpointGroup() === AdminGraphQLEndpointGroups::PERSISTED_QUERY;
            // && App::getRequest()->query->has(RequestParams::PERSISTED_QUERY_ID);
    }

    /**
     * Indicate if we are requesting the default admin endpoint
     */
    public function isRequestingDefaultAdminGraphQLEndpoint(): bool
    {
        if (!$this->isRequestingAdminGraphQLEndpoint()) {
            return false;
        }
        return $this->getAdminGraphQLEndpointGroup() === AdminGraphQLEndpointGroups::DEFAULT->value;
    }

    /**
     * Indicate if we are requesting a custom admin endpoint
     */
    public function isRequestingCustomAdminGraphQLEndpoint(): bool
    {
        if (!$this->isRequestingAdminGraphQLEndpoint()) {
            return false;
        }

        $endpointGroup = $this->getAdminGraphQLEndpointGroup();
        if ($this->isPredefinedAdminGraphQLEndpointGroup($endpointGroup)) {
            return false;
        }

        return true;
    }

    /**
     * Indicate if we are requesting any admin endpoint
     * except persisted queries.
     */
    public function isRequestingNonPersistedQueryAdminGraphQLEndpoint(): bool
    {
        return $this->isRequestingAdminGraphQLEndpoint()
            && !$this->isRequestingAdminPersistedQueryGraphQLEndpoint();
    }

    /**
     * GraphQL single endpoint to be used in wp-admin
     */
    public function getAdminGraphQLEndpoint(
        ?string $endpointGroup = null,
    ): string {
        $endpoint = admin_url(sprintf(
            'edit.php?page=%s&%s=%s',
            $this->getPluginMenu()->getName(),
            RequestParams::ACTION,
            RequestParams::ACTION_EXECUTE_QUERY
        ));

        if ($endpointGroup !== null) {
            $endpoint = add_query_arg(
                RequestParams::ENDPOINT_GROUP,
                $endpointGroup,
                $endpoint
            );
        }

        // Add mandatory params from the request, and maybe enable XDebug
        return RequestHelpers::addRequestParamsToEndpoint($endpoint);
    }

    /**
     * Admin GraphQL endpoint group. If not provided,
     * the (empty) string represents the default group,
     * used by the private GraphiQL client.
     */
    public function getAdminGraphQLEndpointGroup(): string
    {
        /** @var string */
        $endpointGroup = App::query(RequestParams::ENDPOINT_GROUP, AdminGraphQLEndpointGroups::DEFAULT->value);

        /**
         * If the endpointGroup is not supported, use the
         * default one.
         */
        if (!in_array($endpointGroup, $this->getSupportedAdminGraphQLEndpointGroups())) {
            return AdminGraphQLEndpointGroups::DEFAULT->value;
        }
        return $endpointGroup;
    }

    /**
     * @return string[]
     */
    public function getSupportedAdminGraphQLEndpointGroups(): array
    {
        if ($this->supportedAdminGraphQLEndpointGroups === null) {
            $this->supportedAdminGraphQLEndpointGroups = $this->doGetSupportedAdminGraphQLEndpointGroups();
        }
        return $this->supportedAdminGraphQLEndpointGroups;
    }

    /**
     * @return string[]
     */
    private function doGetSupportedAdminGraphQLEndpointGroups(): array
    {
        $supportedAdminEndpointGroups =  apply_filters(
            HookNames::SUPPORTED_ADMIN_ENDPOINT_GROUPS,
            []
        );
        // Mandatory groups, add them after the filter
        return array_merge(
            $supportedAdminEndpointGroups,
            array_map(
                fn (AdminGraphQLEndpointGroups $endpointGroup): string => $endpointGroup->value,
                $this->getPredefinedAdminGraphQLEndpointGroups()
            )
        );
    }

    /**
     * @return AdminGraphQLEndpointGroups[]
     */
    protected function getPredefinedAdminGraphQLEndpointGroups(): array
    {
        return [
            AdminGraphQLEndpointGroups::DEFAULT,
            AdminGraphQLEndpointGroups::PERSISTED_QUERY,
            AdminGraphQLEndpointGroups::PLUGIN_OWN_USE,
            AdminGraphQLEndpointGroups::BLOCK_EDITOR,
        ];
    }

    protected function isPredefinedAdminGraphQLEndpointGroup(string $endpointGroup): bool
    {
        $predefinedEndpointGroup = AdminGraphQLEndpointGroups::tryFrom($endpointGroup);
        return $predefinedEndpointGroup !== null
            && in_array($predefinedEndpointGroup, $this->getPredefinedAdminGraphQLEndpointGroups(), true);
    }

    /**
     * The predefined endpoint group requested via the URL param,
     * or `null` if none was requested, or it is a custom one.
     */
    private function getRequestedPredefinedAdminGraphQLEndpointGroup(): ?AdminGraphQLEndpointGroups
    {
        $endpointGroup = App::query(RequestParams::ENDPOINT_GROUP);
        if (!is_string($endpointGroup)) {
            return null;
        }
        return AdminGraphQLEndpointGroups::tryFrom($endpointGroup);
    }

    /**
     * GraphQL endpoint to be used in the WordPress editor.
     * It has the full schema, including "admin" fields.
     */
    public function getAdminPluginOwnUseGraphQLEndpoint(): string
    {
        return $this->getAdminGraphQLEndpoint(AdminGraphQLEndpointGroups::PLUGIN_OWN_USE->value);
    }

    /**
     * GraphQL endpoint to be used by developers to feed data
     * to blocks in their own sites.
     */
    public function getAdminBlockEditorGraphQLEndpoint(): string
    {
        return $this->getAdminGraphQLEndpoint(AdminGraphQLEndpointGroups::BLOCK_EDITOR->value);
    }

    /**
     * GraphQL endpoint to be used in the admin, when editing Persisted Queries
     */
    public function getAdminPersistedQueryGraphQLEndpoint(
        string|int $persistedQueryEndpointID,
    ): string {
        return add_query_arg(
            [
                RequestParams::PERSISTED_QUERY_ID => $persistedQueryEndpointID,
            ],
            $this->getAdminGraphQLEndpoint(AdminGraphQLEndpointGroups::PERSISTED_QUERY->value)
        );
    }

    public function getAdminPersistedQueryID(): ?string
    {
        if ($this->getRequestedPredefinedAdminGraphQLEndpointGroup() !== AdminGraphQLEndpointGroups::PERSISTED_QUERY) {
            return null;
        }

        /** @var string|null */
        $persistedQueryEndpointID = App::query(RequestParams::PERSISTED_QUERY_ID);
        if ($persistedQueryEndpointID === null) {
            return null;
        }
        return $persistedQueryEndpointID;
    }
}
