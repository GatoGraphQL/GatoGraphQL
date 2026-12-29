<?php

declare(strict_types=1);

namespace PoPWPSchema\CommentMeta;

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
            \PoPCMSSchema\CommentMetaWP\Module::class,
            \PoPWPSchema\Comments\Module::class,
            \PoPWPSchema\Meta\Module::class,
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
