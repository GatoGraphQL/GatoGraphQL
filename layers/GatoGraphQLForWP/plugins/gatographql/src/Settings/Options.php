<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Settings;

/**
 * Option names.
 *
 * They must be namespaced (via the OptionNamespacer service),
 * so that they all start with "gatographql-"
 */
class Options
{
    /**
     * Option name under which to store the endpoint and client paths, defined by the user
     */
    public final const ENDPOINT_CONFIGURATION = 'endpoint-configuration';
    /**
     * Option name under which to store the "Schema Configuration" values, defined by the user
     */
    public final const SCHEMA_CONFIGURATION = 'schema-configuration';
    /**
     * Option name under which to store the "Schema Type Configuration" values, defined by the user
     */
    public final const SCHEMA_TYPE_CONFIGURATION = 'schema-type-configuration';
    /**
     * Option name under which to store the server configuration, defined by the user
     */
    public final const SERVER_CONFIGURATION = 'server-configuration';
    /**
     * Option name under which to store the Plugin Configuration, defined by the user
     */
    public final const PLUGIN_CONFIGURATION = 'plugin-configuration';
    /**
     * Option name under which to store the Service Configuration, defined by the user
     */
    public final const SERVICE_CONFIGURATION = 'service-configuration';
    /**
     * Option name under which to store the Plugin Integration Configuration, defined by the user
     */
    public final const PLUGIN_INTEGRATION_CONFIGURATION = 'plugin-integration-configuration';
    /**
     * Option name under which to store the License Keys, defined by the user
     */
    public final const API_KEYS = 'api-keys';
    /**
     * Option name for Plugin Management.
     *
     * This option won't be actually stored to DB, but it's
     * still needed to render the corresponding form.
     */
    public final const PLUGIN_MANAGEMENT = 'plugin-management';
    /**
     * Option name for the "External Tools" category.
     *
     * This option won't be actually stored to DB, but it's
     * still needed to render the corresponding form.
     */
    public final const EXTERNAL_TOOLS = 'external-tools';
    /**
     * Option name under which to store the enabled/disabled Modules
     */
    public final const MODULES = 'modules';
    /**
     * Option name under which to store the timestamps from the last
     * settings/modules write to the DB
     */
    public final const TIMESTAMPS = 'timestamps';
    /**
     * Option name under which to store JSON data for options
     */
    public final const JSON_DATA = 'json-data';
    /**
     * Option name under which to store the Log entries count
     */
    public final const LOG_COUNTS = 'log-counts';
    /**
     * Option name under which to store transient data, to calculate
     * operations between request and request
     */
    public final const TRANSIENTS = 'transients';
    /**
     * Store the license data for all bundles/extensions that
     * have been activated
     */
    public final const COMMERCIAL_EXTENSION_ACTIVATED_LICENSE_ENTRIES = 'commercial-extension-activated-license-entries';
    /**
     * Option name under which to store the permissions granted
     * to roles and users
     */
    public final const PERMISSION_GRANTS = 'permission-grants';
}
