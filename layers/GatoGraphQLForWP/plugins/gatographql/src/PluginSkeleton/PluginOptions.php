<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\PluginSkeleton;

/**
 * Plugin Option names.
 *
 * They must be namespaced (via the OptionNamespacer service),
 * so that they all start with "gatographql-"
 */
class PluginOptions
{
    /**
     * Store the plugin/extension versions in the Options table,
     * to track when each of them is installed/updated.
     *
     * It is stored as an array of "plugin/extension baseName" => "version"
     */
    public final const PLUGIN_VERSIONS = 'plugin-versions';
    /**
     * A hash of the versions the plugin and its extensions had the last
     * time the plugin compared them with the stored ones.
     *
     * The plugin checks for an update on every request, wp-admin or not,
     * so that an update made through WP-CLI, or by WordPress in the
     * background, installs its setup data without waiting for someone to
     * open wp-admin. This short value is autoloaded, so that checking costs
     * no query while nothing has changed, and the plugin reads the full
     * list of versions (which is not autoloaded) only when the hash differs.
     */
    public final const PLUGIN_VERSIONS_FINGERPRINT = 'plugin-versions-fingerprint';
    /**
     * Store what the plugin has installed on the site, and everything
     * needed to remove it again.
     *
     * `uninstall.php` runs with WordPress loaded but the plugin not
     * bootstrapped, so it has no services with which to work out which
     * tables and custom post types the plugin installed. It knows its own
     * namespace, which is a compile-time constant, and this option, which
     * that namespace names, carries everything else.
     *
     * @see PluginUninstaller
     */
    public final const INSTALLED_DATA = 'installed-data';
}
