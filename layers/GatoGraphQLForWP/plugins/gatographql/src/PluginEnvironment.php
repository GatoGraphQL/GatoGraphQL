<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL;

use GatoGraphQL\GatoGraphQL\StaticHelpers\PluginEnvironmentHelpers;

use function getenv;
use function strtolower;
use function rtrim;
use function constant;

use const DIRECTORY_SEPARATOR;

class PluginEnvironment
{
    public final const DISABLE_CONTAINER_CACHING = 'DISABLE_CONTAINER_CACHING';
    public final const CONTAINER_CACHE_DIR = 'CONTAINER_CACHE_DIR';
    public final const SETTINGS_OPTION_ENABLE_RESTRICTIVE_DEFAULT_BEHAVIOR = 'SETTINGS_OPTION_ENABLE_RESTRICTIVE_DEFAULT_BEHAVIOR';

    /**
     * If the information is provided by either environment variable
     * or constant in wp-config.php, use it.
     * By default, do cache (also for DEV)
     */
    public static function isContainerCachingEnabled(): bool
    {
        $envValue = getenv(self::DISABLE_CONTAINER_CACHING);
        if ($envValue !== false) {
            return strtolower($envValue) !== "true";
        }

        if (PluginEnvironmentHelpers::isWPConfigConstantDefined(self::DISABLE_CONTAINER_CACHING)) {
            return !PluginEnvironmentHelpers::getWPConfigConstantValue(self::DISABLE_CONTAINER_CACHING);
        }

        return true;
    }

    public static function getGatoGraphQLDynamicFileStorageDir(): string
    {
        $mainPlugin = PluginApp::getMainPlugin();

        $baseCacheDir = null;
        $envValue = getenv(self::CONTAINER_CACHE_DIR);
        if ($envValue !== false) {
            $baseCacheDir = rtrim($envValue, '/');
        } elseif (PluginEnvironmentHelpers::isWPConfigConstantDefined(self::CONTAINER_CACHE_DIR)) {
            $baseCacheDir = rtrim(PluginEnvironmentHelpers::getWPConfigConstantValue(self::CONTAINER_CACHE_DIR), '/');
        } else {
            $baseCacheDir = constant('WP_CONTENT_DIR');
        }

        $dirName = $mainPlugin->getPluginWPContentFolderName();
        return $baseCacheDir . DIRECTORY_SEPARATOR . $dirName;
    }

    /**
     * If the cache dir is provided by either environment variable
     * or constant in wp-config.php, use it.
     * Otherwise, set the default to wp-content/gatographql/cache
     *
     * This method is invoked when initializing the plugin, before
     * the main Plugin class is registered. Then, the folder cannot
     * be inject via the Plugin, and the static "gatographql" must
     * always be used.
     */
    public static function getCacheDir(): string
    {
        return static::getGatoGraphQLDynamicFileStorageDir() . DIRECTORY_SEPARATOR . 'cache';

        // This is under wp-content/plugins/gatographql/cache
        // return dirname(__FILE__, 2) . \DIRECTORY_SEPARATOR . 'cache';
    }

    /**
     * Store under the folder chosen for the (standalone) plugin
     */
    public static function getLogsDir(): string
    {
        return static::getGatoGraphQLDynamicFileStorageDir() . DIRECTORY_SEPARATOR . 'logs';
    }
}
