<?php

declare(strict_types=1);

namespace PHPUnitForGatoGraphQL\GatoGraphQL\Integration;

use GuzzleHttp\RequestOptions;
use PHPUnitForGatoGraphQL\WebserverRequests\Environment;

class NonAdminModulesPageBulkActionWebserverRequestTest extends AbstractModulesPageBulkActionWebserverRequestTestCase
{
    protected static function getLoginUsername(): string
    {
        return Environment::getIntegrationTestsAuthenticatedEditorUserUsername();
    }

    protected static function getLoginPassword(): string
    {
        return Environment::getIntegrationTestsAuthenticatedEditorUserPassword();
    }

    /**
     * The login redirects to the plugin's page, which an editor can't access
     *
     * @return array<string,mixed>
     */
    protected static function getWebserverPingOptions(): array
    {
        $options = parent::getWebserverPingOptions();
        $options[RequestOptions::ALLOW_REDIRECTS] = false;
        return $options;
    }

    public function testBulkActionByAnEditorIsRefused(): void
    {
        $isEnabled = $this->isModuleEnabled();
        $response = $this->submitBulkAction(!$isEnabled);
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame($isEnabled, $this->isModuleEnabled());
    }
}
