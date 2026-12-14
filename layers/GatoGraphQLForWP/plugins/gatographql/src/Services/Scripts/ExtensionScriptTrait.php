<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Services\Scripts;

use GatoGraphQL\GatoGraphQL\PluginApp;
use GatoGraphQL\GatoGraphQL\PluginSkeleton\ExtensionInterface;

use function trim;

trait ExtensionScriptTrait
{
    /**
     * @phpstan-return class-string<ExtensionInterface>
     */
    abstract protected function getExtensionClass(): string;

    protected function getPluginDir(): string
    {
        return PluginApp::getExtension($this->getExtensionClass())->getPluginDir();
    }

    protected function getPluginURL(): string
    {
        // Remove the trailing slash
        return trim(PluginApp::getExtension($this->getExtensionClass())->getPluginURL(), '/');
    }
}
