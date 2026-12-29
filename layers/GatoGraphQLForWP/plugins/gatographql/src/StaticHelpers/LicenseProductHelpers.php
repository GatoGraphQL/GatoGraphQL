<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\StaticHelpers;

use function array_map;
use function in_array;
use function strval;

class LicenseProductHelpers
{
    /**
     * A license belongs to the extension when the store's product ID is one
     * that the extension declares, so renaming the product in the store keeps
     * the license valid. When the store gives no product ID (eg: Lemon
     * Squeezy), or the extension declares none, the product names must match.
     *
     * @param array<string,string|int> $extensionMarketplaceProductIDs Key: marketplaceVersion, value: ID
     */
    public static function doesLicenseBelongToExtension(
        string $licenseProductName,
        string|int|null $licenseProductID,
        string $extensionProductName,
        array $extensionMarketplaceProductIDs,
    ): bool {
        if ($licenseProductID !== null && $licenseProductID !== '' && $extensionMarketplaceProductIDs !== []) {
            return in_array(
                (string) $licenseProductID,
                array_map(strval(...), $extensionMarketplaceProductIDs),
                true
            );
        }
        return $licenseProductName === $extensionProductName;
    }
}
