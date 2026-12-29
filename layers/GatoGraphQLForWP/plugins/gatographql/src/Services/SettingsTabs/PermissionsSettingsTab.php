<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Services\SettingsTabs;

use GatoGraphQL\GatoGraphQL\App;
use GatoGraphQL\GatoGraphQL\Constants\RequestParams;
use GatoGraphQL\GatoGraphQL\PluginApp;
use GatoGraphQL\GatoGraphQL\Registries\PermissionRegistryInterface;
use GatoGraphQL\GatoGraphQL\Security\PermissionManagerInterface;
use GatoGraphQL\GatoGraphQL\Security\Permissions\PermissionInterface;
use GatoGraphQL\GatoGraphQL\StaticHelpers\PermissionGrantHelpers;
use WP_User;

use function __;
use function add_query_arg;
use function add_settings_error;
use function admin_url;
use function array_filter;
use function array_intersect;
use function array_keys;
use function array_map;
use function array_values;
use function checked;
use function count;
use function current_user_can;
use function esc_attr;
use function esc_html;
use function esc_html__;
use function esc_html_e;
use function esc_url;
use function get_settings_errors;
use function get_user_by;
use function get_userdata;
use function in_array;
use function intval;
use function is_array;
use function is_email;
use function is_string;
use function is_user_member_of_blog;
use function sanitize_text_field;
use function set_transient;
use function sprintf;
use function strval;
use function submit_button;
use function translate_user_role;
use function user_can;
use function wp_die;
use function wp_nonce_field;
use function wp_roles;
use function wp_safe_redirect;
use function wp_unslash;
use function wp_verify_nonce;

/**
 * The tab in the Settings page where the administrators grant the
 * plugin's permissions to roles and to single users.
 *
 * It is not a settings category, as nobody else can be let in: whoever
 * grants permissions could grant themselves all of them.
 */
class PermissionsSettingsTab extends AbstractSettingsTab
{
    private const ID = 'permissions';

    /**
     * The user to show in the tab, before they hold any permission
     */
    public final const PARAM_USER = 'permissions-user';

    private const FIELD_GRANTS = 'grants';
    private const FIELD_HOLDERS = 'holders';
    private const FIELD_USER = 'user';
    private const FIELD_PAGE = 'settings-page';

    private ?PermissionRegistryInterface $permissionRegistry = null;
    private ?PermissionManagerInterface $permissionManager = null;

    final protected function getPermissionRegistry(): PermissionRegistryInterface
    {
        if ($this->permissionRegistry === null) {
            /** @var PermissionRegistryInterface */
            $permissionRegistry = $this->instanceManager->getInstance(PermissionRegistryInterface::class);
            $this->permissionRegistry = $permissionRegistry;
        }
        return $this->permissionRegistry;
    }
    final protected function getPermissionManager(): PermissionManagerInterface
    {
        if ($this->permissionManager === null) {
            /** @var PermissionManagerInterface */
            $permissionManager = $this->instanceManager->getInstance(PermissionManagerInterface::class);
            $this->permissionManager = $permissionManager;
        }
        return $this->permissionManager;
    }

    public function getID(): string
    {
        return self::ID;
    }

    public function isShown(): bool
    {
        return current_user_can('manage_options')
            && $this->getPermissionRegistry()->getPermissions() !== [];
    }

    public function getName(): string
    {
        return __('Permissions', 'gatographql');
    }

    public function getStoreGrantsActionName(): string
    {
        return PluginApp::getMainPlugin()->getPluginNamespace() . '_store_permission_grants';
    }

    public function getAddUserActionName(): string
    {
        return PluginApp::getMainPlugin()->getPluginNamespace() . '_add_permissions_user';
    }

    public function print(string $settingsPage): void
    {
        $roleNames = $this->getGrantableRoleNames();
        $users = $this->getShownUsers();
        $grants = $this->getPermissionManager()->getGrants();
        $requestedUserID = $this->getRequestedUserID();

        $holders = [];
        foreach ($roleNames as $role => $roleName) {
            $holders[] = [
                'type' => PermissionGrantHelpers::ROLES,
                'key' => (string) $role,
                'name' => $roleName,
                'title' => sprintf(
                    /* translators: %s is the name of a role, eg: "Editor" */
                    __('Everyone with the role %s', 'gatographql'),
                    $roleName
                ),
                'capabilities' => $grants[PermissionGrantHelpers::ROLES][$role] ?? [],
                'roles' => [],
            ];
        }
        foreach ($users as $user) {
            $holders[] = [
                'type' => PermissionGrantHelpers::USERS,
                'key' => (string) $user->ID,
                'name' => $user->display_name,
                'title' => sprintf(
                    /* translators: 1: the name of a user, 2: their username */
                    __('Only %1$s (%2$s)', 'gatographql'),
                    $user->display_name,
                    $user->user_login
                ),
                'capabilities' => $grants[PermissionGrantHelpers::USERS][$user->ID] ?? [],
                'roles' => $user->roles,
            ];
        }

        $activeHolderID = null;
        foreach ($holders as $holder) {
            $holderID = $this->getHolderID($holder['type'], $holder['key']);
            if ($activeHolderID === null || ($holder['type'] === PermissionGrantHelpers::USERS && $holder['key'] === (string) $requestedUserID)) {
                $activeHolderID = $holderID;
            }
        }
        ?>
        <div class="gato-permissions">
            <p class="gato-permissions__intro">
                <?php esc_html_e('Choose who else can use each part of the plugin. Administrators can use all of them, and only they can open this tab.', 'gatographql') ?>
            </p>
            <form
                method="post"
                action="<?php echo esc_url(admin_url('admin-post.php')) ?>"
                class="gato-settings-form"
                data-category-id="<?php echo esc_attr($this->getID()) ?>"
                data-category-name="<?php echo esc_attr($this->getName()) ?>"
                data-save-with-others="0"
            >
                <input type="hidden" name="action" value="<?php echo esc_attr($this->getStoreGrantsActionName()) ?>">
                <input type="hidden" name="<?php echo esc_attr(self::FIELD_PAGE) ?>" value="<?php echo esc_attr($settingsPage) ?>">
                <?php wp_nonce_field($this->getStoreGrantsActionName()) ?>
                <div class="gato-permissions__holders" data-js-only hidden role="group" aria-label="<?php echo esc_attr(__('Who you grant the permissions to', 'gatographql')) ?>">
                    <?php foreach ($holders as $holder) : ?>
                        <?php $holderID = $this->getHolderID($holder['type'], $holder['key']) ?>
                        <button
                            type="button"
                            class="button"
                            aria-pressed="<?php echo $holderID === $activeHolderID ? 'true' : 'false' ?>"
                            aria-controls="<?php echo esc_attr($holderID) ?>"
                        ><?php echo esc_html($holder['name']) ?><span class="gato-permissions__count"><?php echo esc_html((string) $this->countGranted($holder['capabilities'])) ?></span></button>
                    <?php endforeach; ?>
                </div>
                <?php
                foreach ($holders as $holder) {
                    $this->printHolder($holder, $roleNames, $grants[PermissionGrantHelpers::ROLES]);
                }
                submit_button(__('Save Permissions', 'gatographql'));
                ?>
            </form>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')) ?>" class="gato-permissions__add-user">
                <input type="hidden" name="action" value="<?php echo esc_attr($this->getAddUserActionName()) ?>">
                <input type="hidden" name="<?php echo esc_attr(self::FIELD_PAGE) ?>" value="<?php echo esc_attr($settingsPage) ?>">
                <?php wp_nonce_field($this->getAddUserActionName()) ?>
                <label for="gato-permissions-user"><?php esc_html_e('Grant permissions to one person only:', 'gatographql') ?></label>
                <input type="text" id="gato-permissions-user" name="<?php echo esc_attr(self::FIELD_USER) ?>" class="regular-text" autocomplete="off" required placeholder="<?php echo esc_attr(__('Username or email', 'gatographql')) ?>">
                <button type="submit" class="button"><?php esc_html_e('Choose permissions', 'gatographql') ?></button>
                <p class="description"><?php esc_html_e('The person needs an account that can enter the WordPress admin, such as an Editor.', 'gatographql') ?></p>
            </form>
        </div>
        <?php
    }

    /**
     * @param array{type:string,key:string,name:string,title:string,capabilities:string[],roles:string[]} $holder
     * @param array<string,string> $roleNames
     * @param array<string,string[]> $roleGrants
     */
    protected function printHolder(array $holder, array $roleNames, array $roleGrants): void
    {
        $holderID = $this->getHolderID($holder['type'], $holder['key']);
        ?>
        <div id="<?php echo esc_attr($holderID) ?>" class="gato-permissions__holder gato-card">
            <div class="gato-card__head">
                <h2 class="gato-card__title"><?php echo esc_html($holder['title']) ?></h2>
            </div>
            <input type="hidden" name="<?php echo esc_attr(sprintf('%s[%s][]', self::FIELD_HOLDERS, $holder['type'])) ?>" value="<?php echo esc_attr($holder['key']) ?>">
            <?php
            foreach ($this->getPermissionRegistry()->getPermissions() as $capability => $permission) {
                $grantingRoleNames = [];
                foreach ($holder['roles'] as $role) {
                    if (in_array($capability, $roleGrants[$role] ?? [], true)) {
                        $grantingRoleNames[] = $roleNames[$role] ?? $role;
                    }
                }
                $this->printPermission($holder, $holderID, $permission, $grantingRoleNames);
            }
            ?>
        </div>
        <?php
    }

    /**
     * @param array{type:string,key:string,name:string,title:string,capabilities:string[],roles:string[]} $holder
     * @param string[] $grantingRoleNames
     */
    protected function printPermission(array $holder, string $holderID, PermissionInterface $permission, array $grantingRoleNames): void
    {
        $capability = $permission->getCapability();
        $id = $holderID . '-' . $capability;
        ?>
        <div class="gato-setting">
            <div class="gato-setting__main">
                <div class="gato-setting__title"><label for="<?php echo esc_attr($id) ?>"><?php echo esc_html($permission->getName()) ?></label></div>
                <div class="gato-setting__description"><?php echo esc_html($permission->getDescription()) ?></div>
                <?php if ($grantingRoleNames !== []) : ?>
                    <div class="gato-setting__description">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: 1: the name of a user, 2: the name of a role, eg: "Editor" */
                            __('%1$s already has it through the role %2$s.', 'gatographql'),
                            $holder['name'],
                            $grantingRoleNames[0]
                        ));
                        ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="gato-setting__control">
                <label class="gato-switch">
                    <input
                        type="checkbox"
                        class="gato-switch__input"
                        id="<?php echo esc_attr($id) ?>"
                        name="<?php echo esc_attr(sprintf('%s[%s][%s][%s]', self::FIELD_GRANTS, $holder['type'], $holder['key'], $capability)) ?>"
                        value="<?php echo esc_attr($capability) ?>"
                        <?php checked(in_array($capability, $holder['capabilities'], true)) ?>
                    />
                    <span class="gato-switch__track" aria-hidden="true"><span class="gato-switch__knob"></span></span>
                    <span class="gato-switch__state" aria-hidden="true"><span class="gato-switch__on"><?php esc_html_e('On', 'gatographql') ?></span><span class="gato-switch__off"><?php esc_html_e('Off', 'gatographql') ?></span></span>
                </label>
            </div>
        </div>
        <?php
    }

    protected function getHolderID(string $type, string $key): string
    {
        return sprintf('gato-permissions-%s-%s', $type, $key);
    }

    /**
     * @param string[] $capabilities
     */
    protected function countGranted(array $capabilities): int
    {
        return count(array_intersect(array_keys($this->getPermissionRegistry()->getPermissions()), $capabilities));
    }

    /**
     * Every role but those that already hold all the permissions.
     *
     * @return array<string,string>
     */
    protected function getGrantableRoleNames(): array
    {
        $wpRoles = wp_roles();
        $roleNames = [];
        foreach ($wpRoles->get_names() as $role => $roleName) {
            if ($wpRoles->get_role((string) $role)?->has_cap('manage_options')) {
                continue;
            }
            $roleNames[(string) $role] = translate_user_role($roleName);
        }
        return $roleNames;
    }

    /**
     * @return WP_User[]
     */
    protected function getShownUsers(): array
    {
        $userIDs = array_keys($this->getPermissionManager()->getGrants()[PermissionGrantHelpers::USERS]);
        $requestedUserID = $this->getRequestedUserID();
        if ($requestedUserID !== null && !in_array($requestedUserID, $userIDs, true)) {
            $userIDs[] = $requestedUserID;
        }
        $users = [];
        foreach ($userIDs as $userID) {
            $user = get_userdata($userID);
            if ($user === false || !$this->canGrantToUser($user)) {
                continue;
            }
            $users[] = $user;
        }
        return $users;
    }

    protected function canGrantToUser(WP_User $user): bool
    {
        return is_user_member_of_blog($user->ID) && !user_can($user, 'manage_options');
    }

    protected function getRequestedUserID(): ?int
    {
        $userID = (int) App::query(self::PARAM_USER, 0);
        return $userID > 0 ? $userID : null;
    }

    public function storeGrants(): void
    {
        $post = $this->getVerifiedRequest($this->getStoreGrantsActionName());

        $holders = is_array($post[self::FIELD_HOLDERS] ?? null) ? $post[self::FIELD_HOLDERS] : [];
        $shownHolders = [
            PermissionGrantHelpers::ROLES => array_values(array_intersect(
                array_map(strval(...), array_keys($this->getGrantableRoleNames())),
                $this->getStrings($holders[PermissionGrantHelpers::ROLES] ?? null)
            )),
            PermissionGrantHelpers::USERS => array_values(array_filter(
                array_map(intval(...), $this->getStrings($holders[PermissionGrantHelpers::USERS] ?? null)),
                function (int $userID): bool {
                    $user = get_userdata($userID);
                    return $user !== false && $this->canGrantToUser($user);
                }
            )),
        ];
        $permissionManager = $this->getPermissionManager();
        $permissionManager->storeGrants(PermissionGrantHelpers::replaceShownGrants(
            $permissionManager->getGrants(),
            PermissionGrantHelpers::normalizeGrants($post[self::FIELD_GRANTS] ?? null),
            $shownHolders,
            array_keys($this->getPermissionRegistry()->getPermissions()),
        ));

        add_settings_error('general', 'gato_permissions_saved', __('Permissions saved.', 'gatographql'), 'success');
        $this->redirectToTab($post);
    }

    /**
     * Show the user in the tab, to choose their permissions
     */
    public function addUser(): void
    {
        $post = $this->getVerifiedRequest($this->getAddUserActionName());

        $usernameOrEmail = is_string($post[self::FIELD_USER] ?? null) ? sanitize_text_field($post[self::FIELD_USER]) : '';
        $user = get_user_by('login', $usernameOrEmail);
        if ($user === false && is_email($usernameOrEmail)) {
            $user = get_user_by('email', $usernameOrEmail);
        }

        if ($user === false || !is_user_member_of_blog($user->ID)) {
            add_settings_error('general', 'gato_permissions_no_user', sprintf(
                /* translators: %s is the username or email that somebody typed */
                __('This site has no user with the username or email "%s".', 'gatographql'),
                esc_html($usernameOrEmail)
            ));
            $this->redirectToTab($post);
        }
        if (user_can($user, 'manage_options')) {
            add_settings_error('general', 'gato_permissions_administrator', sprintf(
                /* translators: %s is the name of a user */
                __('%s is an administrator, so they already have every permission.', 'gatographql'),
                esc_html($user->display_name)
            ), 'info');
            $this->redirectToTab($post);
        }
        $this->redirectToTab($post, $user->ID);
    }

    /**
     * @return array<string,mixed>
     */
    protected function getVerifiedRequest(string $action): array
    {
        // phpcs:disable SlevomatCodingStandard.Variables.DisallowSuperGlobalVariable.DisallowedSuperGlobalVariable
        /** @var array<string,mixed> */
        $post = wp_unslash($_POST); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below
        // phpcs:enable SlevomatCodingStandard.Variables.DisallowSuperGlobalVariable.DisallowedSuperGlobalVariable
        $nonce = $post['_wpnonce'] ?? null;
        if (!current_user_can('manage_options') || !is_string($nonce) || !wp_verify_nonce($nonce, $action)) {
            wp_die(esc_html__('Sorry, you are not allowed to manage the permissions, or the page has expired. Reload it, and try again.', 'gatographql'), 403);
        }
        return $post;
    }

    /**
     * @return string[]
     */
    protected function getStrings(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }

    /**
     * @param array<string,mixed> $post
     */
    protected function redirectToTab(array $post, ?int $userID = null): never
    {
        set_transient('settings_errors', get_settings_errors(), 30);

        $queryArgs = [
            'page' => is_string($post[self::FIELD_PAGE] ?? null) ? sanitize_text_field($post[self::FIELD_PAGE]) : '',
            RequestParams::CATEGORY => $this->getID(),
        ];
        if ($userID !== null) {
            $queryArgs[self::PARAM_USER] = (string) $userID;
        } else {
            $queryArgs['settings-updated'] = 'true';
        }
        wp_safe_redirect(add_query_arg($queryArgs, admin_url('admin.php')));
        exit;
    }
}
