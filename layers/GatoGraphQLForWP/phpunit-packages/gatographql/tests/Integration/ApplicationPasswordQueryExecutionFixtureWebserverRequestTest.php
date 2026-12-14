<?php

declare(strict_types=1);

namespace PHPUnitForGatoGraphQL\GatoGraphQL\Integration;

use GuzzleHttp\RequestOptions;

use function str_starts_with;
use function sprintf;
use function base64_encode;

class ApplicationPasswordQueryExecutionFixtureWebserverRequestTest extends AbstractApplicationPasswordQueryExecutionFixtureWebserverRequestTestCase
{
    protected static function getFixtureFolder(): string
    {
        return __DIR__ . '/fixture-application-password';
    }

    protected static function getEndpoint(): string
    {
        return 'graphql';
    }

    /**
     * Make the authentication fail
     *
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    protected function customizeRequestOptions(array $options): array
    {
        $options = parent::customizeRequestOptions($options);

        $dataName = $this->getDataName();
        if (str_starts_with($dataName, 'error/')) {
            $options[RequestOptions::HEADERS]['Authorization'] = sprintf(
                'Basic %s',
                base64_encode('admin:___fail___')
            );
        }

        return $options;
    }
}
