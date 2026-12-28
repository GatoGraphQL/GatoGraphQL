<?php

declare(strict_types=1);

namespace PHPUnitForGatoGraphQL\GatoGraphQL\Integration;

use GuzzleHttp\RequestOptions;
use PHPUnitForGatoGraphQL\GatoGraphQL\Constants\RESTAPIEndpoints;
use PHPUnitForGatoGraphQL\WebserverRequests\AbstractWebserverRequestTestCase;
use PHPUnitForGatoGraphQL\WebserverRequests\WordPressAuthenticatedUserWebserverRequestTestCaseTrait;
use Psr\Http\Message\ResponseInterface;

use function array_merge;
use function json_decode;
use function sprintf;

/**
 * The bulk actions on the Modules page
 */
abstract class AbstractModulesPageBulkActionWebserverRequestTestCase extends AbstractWebserverRequestTestCase
{
    use WordPressAuthenticatedUserWebserverRequestTestCaseTrait;

    protected const MODULE_ID = 'gatographql_gatographql_schema-editing-access';

    protected function getModulesPageURL(): string
    {
        return static::getWebserverHomeURL() . '/wp-admin/admin.php?page=gatographql_modules';
    }

    protected function isModuleEnabled(): bool
    {
        $response = static::getClient()->get(
            static::getWebserverHomeURL() . '/' . sprintf(RESTAPIEndpoints::MODULE, self::MODULE_ID),
            static::getRequestBasicOptions()
        );
        $this->assertSame(200, $response->getStatusCode());
        /** @var array<string,mixed> */
        $module = json_decode($response->getBody()->__toString(), true);
        $this->assertIsBool($module['isEnabled'] ?? null);
        return $module['isEnabled'];
    }

    /**
     * @param array<string,string> $formParams
     */
    protected function submitBulkAction(bool $enable, array $formParams = []): ResponseInterface
    {
        $options = static::getRequestBasicOptions();
        $options[RequestOptions::HTTP_ERRORS] = false;
        $options[RequestOptions::FORM_PARAMS] = array_merge(
            [
                'action' => $enable ? 'enable' : 'disable',
                'bulk-action-items' => [self::MODULE_ID],
            ],
            $formParams
        );
        return static::getClient()->post($this->getModulesPageURL(), $options);
    }
}
