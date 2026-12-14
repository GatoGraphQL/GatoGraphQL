<?php

declare(strict_types=1);

namespace PHPUnitForGatoGraphQL\GatoGraphQL\Integration;

use function str_ends_with;
use function array_filter;
use function array_merge;
use function array_diff_key;

trait ModifyValueFixtureEndpointWebserverRequestTestCaseTrait
{
    protected static function isOriginalTestCase(string $dataName): bool
    {
        return str_ends_with($dataName, ':0');
    }

    /**
     * Use the ending ":0" to denote the "before" test, i.e.
     * testing that the current value in the DB produces a certain
     * result
     */
    protected static function executeSetUpTearDownUnlessIsOriginalTestCase(string $dataName): bool
    {
        return !static::isOriginalTestCase($dataName);
    }

    /**
     * Execute the original test case first, just to make it
     * easier to understand the flow when running `phpunit`.
     *
     * The execution order now becomes:
     *
     *   1. fixtureName:0
     *   2. fixtureName
     *   .. fixtureName:anythingElse
     *
     * @param array<string,mixed> $providerItems
     * @return array<string,mixed>
     */
    protected static function reorderProviderEndpointEntriesToExecuteOriginalTestFirst(array $providerItems): array
    {
        $originalTestProviderItems = array_filter(
            $providerItems,
            fn (string $fixtureName) => static::isOriginalTestCase($fixtureName),
            ARRAY_FILTER_USE_KEY
        );
        if ($originalTestProviderItems === []) {
            return $providerItems;
        }
        return array_merge(
            $originalTestProviderItems,
            array_diff_key(
                $providerItems,
                $originalTestProviderItems,
            )
        );
    }
}
