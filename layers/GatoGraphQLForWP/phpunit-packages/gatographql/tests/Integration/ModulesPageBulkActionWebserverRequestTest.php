<?php

declare(strict_types=1);

namespace PHPUnitForGatoGraphQL\GatoGraphQL\Integration;

use function preg_match;

class ModulesPageBulkActionWebserverRequestTest extends AbstractModulesPageBulkActionWebserverRequestTestCase
{
    public function testBulkActionFromTheFormChangesTheModules(): void
    {
        $isEnabled = $this->isModuleEnabled();
        $formParams = ['bulk-action-nonce' => $this->getBulkActionNonce()];

        try {
            $response = $this->submitBulkAction(!$isEnabled, $formParams);
            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame(!$isEnabled, $this->isModuleEnabled());
        } finally {
            $this->submitBulkAction($isEnabled, $formParams);
        }
        $this->assertSame($isEnabled, $this->isModuleEnabled());
    }

    public function testBulkActionWithoutTheNonceIsRefused(): void
    {
        $isEnabled = $this->isModuleEnabled();
        $response = $this->submitBulkAction(!$isEnabled);
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame($isEnabled, $this->isModuleEnabled());
    }

    protected function getBulkActionNonce(): string
    {
        $response = static::getClient()->get($this->getModulesPageURL(), static::getRequestBasicOptions());
        $this->assertSame(
            1,
            preg_match('/name="bulk-action-nonce" value="([a-z0-9]+)"/', $response->getBody()->__toString(), $matches),
            'The form on the Modules page must print a single nonce for the bulk actions'
        );
        return $matches[1] ?? '';
    }
}
