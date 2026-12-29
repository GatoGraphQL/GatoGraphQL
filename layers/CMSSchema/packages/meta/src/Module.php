<?php

declare(strict_types=1);

namespace PoPCMSSchema\Meta;

use PoP\Root\Module\ModuleInterface;
use PoP\Root\Module\AbstractModule;

use function dirname;

class Module extends AbstractModule
{
    /**
     * @return array<class-string<ModuleInterface>>
     */
    public function getDependedModuleClasses(): array
    {
        return [
            \PoP\Engine\Module::class,
            \PoPCMSSchema\SchemaCommons\Module::class,
            \PoPSchema\ExtendedSchemaCommons\Module::class,
        ];
    }

    /**
     * Initialize services
     *
     * @param array<class-string<ModuleInterface>> $skipSchemaModuleClasses
     */
    protected function initializeContainerServices(
        bool $skipSchema,
        array $skipSchemaModuleClasses,
    ): void {
        $this->initServices(dirname(__DIR__));
        $this->initSchemaServices(dirname(__DIR__), $skipSchema);
    }
}
