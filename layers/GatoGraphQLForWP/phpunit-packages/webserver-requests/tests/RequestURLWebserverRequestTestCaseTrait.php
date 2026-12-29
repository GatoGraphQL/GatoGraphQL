<?php

declare(strict_types=1);

namespace PHPUnitForGatoGraphQL\WebserverRequests;

use function ltrim;
use function array_merge;
use function sprintf;

/**
 * Test that accepting a URL produces the expected status code
 */
trait RequestURLWebserverRequestTestCaseTrait
{
    /**
     * @return int|string
     */
    abstract public function dataName();

    protected function doTestEnabledOrDisabledPath(
        string $clientEndpoint,
        int $expectedStatusCode,
        ?string $expectedContentType,
        bool $enabled,
    ): void {
        $client = static::getClient();
        $clientEndpointURL = static::getWebserverHomeURL() . '/' . ltrim($clientEndpoint, '/');
        $options = array_merge(
            static::getRequestBasicOptions(),
            [
                'verify' => false,
                // Don't throw exception with 404
                'http_errors' => false,
            ],
        );
        $response = $client->get($clientEndpointURL, $options);

        // Disabled clients: they may assert it produced a 404
        $actualStatusCode = $response->getStatusCode();
        $this->assertEquals(
            $expectedStatusCode,
            $actualStatusCode,
            sprintf(
                'Failed asserting that expected status code \'%s\' matches actual status code \'%s\' when requesting URL \'%s\'',
                $expectedStatusCode,
                $actualStatusCode,
                $clientEndpointURL
            )
        );

        if (
            $expectedContentType !== null
            && $expectedContentType !== '' // Avoid PHPStan error with "non-empty-string"
        ) {
            $this->assertStringStartsWith(
                $expectedContentType,
                $response->getHeaderLine('content-type')
            );
        }

        // Enable clients: must return a custom header, check it is there
        $customHeader = $this->getCustomHeader();
        if ($customHeader !== null) {
            $hasCustomHeader = $response->hasHeader($customHeader);
            $this->assertTrue($enabled ? $hasCustomHeader : !$hasCustomHeader);
        }
    }

    protected function getCustomHeader(): ?string
    {
        return null;
    }

    /**
     * @return array<string,mixed>
     */
    abstract protected static function getRequestBasicOptions(): array;
}
