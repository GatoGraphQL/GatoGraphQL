<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\StaticHelpers;

use GatoGraphQL\GatoGraphQL\Marketplace\Constants\MarketplaceVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LicenseProductHelpersTest extends TestCase
{
    /**
     * @return array<string,array{0:string,1:string|int|null,2:string,3:array<string,string|int>,4:bool}>
     */
    public static function provideLicensesAndExtensions(): array
    {
        $productIDs = [MarketplaceVersion::V2_FLUENTCART => 287];
        return [
            'same ID and name' => ['Shop - WooCommerce', '287', 'Shop - WooCommerce', $productIDs, true],
            'product renamed in the store' => ['Shop - WooCommerce (renamed)', '287', 'Shop - WooCommerce', $productIDs, true],
            'extension renamed in the code' => ['Shop - WooCommerce', 287, 'Renamed - WooCommerce', $productIDs, true],
            'license of another product with the same name' => ['Shop - WooCommerce', '300', 'Shop - WooCommerce', $productIDs, false],
            'store without product IDs, same name' => ['Shop - WooCommerce', null, 'Shop - WooCommerce', $productIDs, true],
            'store without product IDs, another name' => ['Shop - Other', null, 'Shop - WooCommerce', $productIDs, false],
            'extension without product IDs, same name' => ['Shop - WooCommerce', '287', 'Shop - WooCommerce', [], true],
            'extension without product IDs, another name' => ['Shop - Other', '287', 'Shop - WooCommerce', [], false],
        ];
    }

    /**
     * @param array<string,string|int> $extensionMarketplaceProductIDs
     */
    #[DataProvider('provideLicensesAndExtensions')]
    public function testMatchesTheLicenseByProductIDThenByName(
        string $licenseProductName,
        string|int|null $licenseProductID,
        string $extensionProductName,
        array $extensionMarketplaceProductIDs,
        bool $expected,
    ): void {
        $this->assertSame(
            $expected,
            LicenseProductHelpers::doesLicenseBelongToExtension(
                $licenseProductName,
                $licenseProductID,
                $extensionProductName,
                $extensionMarketplaceProductIDs,
            )
        );
    }
}
