<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\ConditionalOnContext\Admin\SystemServices\TableActions;

use GatoGraphQL\GatoGraphQL\Facades\UserSettingsManagerFacade;
use GatoGraphQL\GatoGraphQL\Settings\UserSettingsManagerInterface;
use GatoGraphQL\GatoGraphQL\StaticHelpers\CapabilityHelpers;
use PoP\Root\App;

use function add_action;
use function count;
use function current_user_can;
use function __;
use function in_array;
use function is_string;
use function esc_html;
use function esc_sql;
use function wp_verify_nonce;
use function admin_url;
use function sprintf;
use function sanitize_key;
use function wp_die;
use function esc_url;
use function flush_rewrite_rules;

/**
 * Module List Table Action
 */
class ModuleListTableAction extends AbstractListTableAction
{
    public final const ACTION_ENABLE = 'enable';
    public final const ACTION_DISABLE = 'disable';
    public final const INPUT_BULK_ACTION_IDS = 'bulk-action-items';
    public final const INPUT_BULK_ACTION_NONCE = 'bulk-action-nonce';
    public final const NONCE_ACTION = 'gatographql_enable_or_disable_module';
    public final const BULK_NONCE_ACTION = 'gatographql_bulk_enable_or_disable_modules';

    private bool $processed = false;
    /**
     * @var string[]
     */
    private array $mutatedModuleIDs = [];
    private bool $mutatedEnabled = false;

    private ?UserSettingsManagerInterface $userSettingsManager = null;

    final protected function getUserSettingsManager(): UserSettingsManagerInterface
    {
        return $this->userSettingsManager ??= UserSettingsManagerFacade::getInstance();
    }

    /**
     * If executing an operation, print a success message
     */
    public function initialize(): void
    {
        /**
         * The service is initialized once per AppThread, but WordPress hooks are global
         * to the request
         */
        if (!App::isMainAppThread()) {
            return;
        }

        add_action('admin_notices', $this->maybeAddAdminNotice(...));
    }

    /**
     * Show an admin notice with the successful message
     * Executing this function from within `setModulesEnabledValue` is too late,
     * since hook "admin_notices" will have been executed by then
     * Then, deduce if there will be an operation, and always say "successful"
     */
    public function maybeAddAdminNotice(): void
    {
        // If processes, `maybeProcessAction` has already been executed,
        // so we have the results to show in the admin notice
        $message = null;
        if ($this->processed) {
            /**
             * Executing at the beginning (in Plugin.php): Add a precise message
             */
            if (!empty($this->mutatedModuleIDs)) {
                if (count($this->mutatedModuleIDs) === 1 && $this->mutatedEnabled) {
                    $message = __('Module enabled successfully', 'gatographql');
                } elseif (count($this->mutatedModuleIDs) > 1 && $this->mutatedEnabled) {
                    $message = __('Modules enabled successfully', 'gatographql');
                } elseif (count($this->mutatedModuleIDs) === 1 && !$this->mutatedEnabled) {
                    $message = __('Module disabled successfully', 'gatographql');
                } elseif (count($this->mutatedModuleIDs) > 1 && !$this->mutatedEnabled) {
                    $message = __('Modules disabled successfully', 'gatographql');
                }
            }
        } else {
            /**
             * Executed at the end (in ModuleListTable.php, `prepare_items`): Add a generic message
             */
            // See if executing any of the actions
            $actions = $this->getActions();
            $isBulkAction = in_array(App::request('action'), $actions) || in_array(App::request('action2'), $actions);
            $isSingleAction = in_array($this->currentAction(), $actions);
            if ($isBulkAction || $isSingleAction) {
                $message = __('Operation successful', 'gatographql');
            }
        }
        if ($message !== null) {
            ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php echo esc_html($message) ?></p>
                </div>
            <?php
        }
    }

    /**
     * Process bulk and single actions.
     * This function can be executed only once, from either the Plugin class or the table
     */
    public function maybeProcessAction(): void
    {
        // Process only once
        if ($this->processed) {
            return;
        }
        $this->processed = true;

        /**
         * This may run before WordPress checks who can access the page,
         * so the same capability must be checked here
         */
        if (!current_user_can(CapabilityHelpers::getSettingsMenuPageRequiredCapability())) {
            return;
        }

        $actions = $this->getActions();
        $isBulkAction = in_array(App::request('action'), $actions) || in_array(App::request('action2'), $actions);
        /**
         * The Bulk takes precedence, because it's executed as a POST on the current URL
         * Then, the URL can contain an ?action=... which was just executed,
         * and we don't want to execute it again
         */
        if ($isBulkAction) {
            $this->validateNonce(App::request(self::INPUT_BULK_ACTION_NONCE), self::BULK_NONCE_ACTION);
            $moduleIDs = (array) esc_sql(App::getRequest()->request->all()[self::INPUT_BULK_ACTION_IDS] ?? []);
            if ($moduleIDs !== []) {
                // Enable or disable
                if (App::request('action') === self::ACTION_ENABLE || App::request('action2') === self::ACTION_ENABLE) {
                    $this->setModulesEnabledValue($moduleIDs, true);
                } elseif (App::request('action') === self::ACTION_DISABLE || App::request('action2') === self::ACTION_DISABLE) {
                    $this->setModulesEnabledValue($moduleIDs, false);
                }
            }
            return;
        }
        $isSingleAction = in_array($this->currentAction(), $actions);
        if ($isSingleAction) {
            $this->validateNonce(App::request('_wpnonce') ?? App::query('_wpnonce'), self::NONCE_ACTION);
            if ($moduleID = App::query('item')) {
                // Enable or disable
                if (self::ACTION_ENABLE === $this->currentAction()) {
                    $this->setModulesEnabledValue([$moduleID], true);
                } elseif (self::ACTION_DISABLE === $this->currentAction()) {
                    $this->setModulesEnabledValue([$moduleID], false);
                }
            }
        }
    }

    /**
     * Stop the request if the nonce is missing or not valid
     */
    protected function validateNonce(mixed $nonce, string $nonceAction): void
    {
        if (is_string($nonce) && wp_verify_nonce($nonce, $nonceAction)) {
            return;
        }
        $noParamsCurrentURL = admin_url(sprintf(
            'admin.php?page=%s',
            sanitize_key(App::query('page', ''))
        ));
        wp_die(
            sprintf(
                __('This URL is either stale or not valid. Please <a href="%s">click here to reload the page</a>, and try again', 'gatographql'),
                esc_url($noParamsCurrentURL)
            ),
            403
        );
    }

    /**
     * Enable or Disable a list of modules
     *
     * @param string[] $moduleIDs
     */
    protected function setModulesEnabledValue(array $moduleIDs, bool $isEnabled): void
    {
        $moduleIDValues = [];
        foreach ($moduleIDs as $moduleID) {
            $moduleIDValues[$moduleID] = $isEnabled;
        }
        $this->getUserSettingsManager()->setModulesEnabled($moduleIDValues);

        // Flags to indicate that data was mutated, which and how
        $this->mutatedModuleIDs = $moduleIDs;
        $this->mutatedEnabled = $isEnabled;

        // If modifying a CPT, must flush the rewrite rules
        // But do it at the end! Once the new configuration has been applied
        add_action(
            'init',
            function (): void {
                flush_rewrite_rules();

                // Update the timestamp
                $this->getUserSettingsManager()->storeContainerTimestamp();
            },
            PHP_INT_MAX
        );
    }

    /**
     * @return string[]
     */
    public function getActions(): array
    {
        return [
            self::ACTION_ENABLE,
            self::ACTION_DISABLE,
        ];
    }
}
