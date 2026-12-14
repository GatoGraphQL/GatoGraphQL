<?php

declare(strict_types=1);

namespace PoP\EngineWP\Hooks;

use PoP\ComponentModel\HelperServices\ApplicationStateHelperServiceInterface;
use PoP\EngineWP\HelperServices\TemplateHelpersInterface;
use PoP\Root\App;
use PoP\Root\Hooks\AbstractHookSet;

use function add_filter;

class TemplateHookSet extends AbstractHookSet
{
    private ?ApplicationStateHelperServiceInterface $applicationStateHelperService = null;
    private ?TemplateHelpersInterface $templateHelpers = null;

    final protected function getApplicationStateHelperService(): ApplicationStateHelperServiceInterface
    {
        if ($this->applicationStateHelperService === null) {
            /** @var ApplicationStateHelperServiceInterface */
            $applicationStateHelperService = $this->instanceManager->getInstance(ApplicationStateHelperServiceInterface::class);
            $this->applicationStateHelperService = $applicationStateHelperService;
        }
        return $this->applicationStateHelperService;
    }
    final protected function getTemplateHelpers(): TemplateHelpersInterface
    {
        if ($this->templateHelpers === null) {
            /** @var TemplateHelpersInterface */
            $templateHelpers = $this->instanceManager->getInstance(TemplateHelpersInterface::class);
            $this->templateHelpers = $templateHelpers;
        }
        return $this->templateHelpers;
    }

    protected function init(): void
    {
        /**
         * The hook set is initialized once per AppThread, but WordPress hooks are global
         * to the request
         */
        if (!App::isMainAppThread()) {
            return;
        }

        add_filter(
            'template_include',
            $this->getTemplate(...),
            PHP_INT_MAX // Execute last
        );
    }

    public function getTemplate(?string $template): ?string
    {
        /**
         * `App::isStateInitialized()` is needed to avoid conflicts with other plugins,
         * such as the "All In One Security" plugin.
         * @see https://github.com/GatoGraphQL/GatoGraphQL/issues/3283
         */
        if (!App::isInitialized() || !App::isStateInitialized()) {
            return $template;
        }
        if ($this->useTemplate()) {
            return $this->getTemplateHelpers()->getGenerateDataAndPrepareAndSendResponseTemplateFile();
        }
        return $template;
    }

    /**
     * If doing JSON, return the template which prints the encoded JSON
     */
    protected function useTemplate(): bool
    {
        return $this->getApplicationStateHelperService()->doingJSON();
    }
}
