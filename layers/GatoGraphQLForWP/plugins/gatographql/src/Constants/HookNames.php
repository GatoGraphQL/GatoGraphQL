<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Constants;

class HookNames
{
    public final const QUERYABLE_CUSTOMPOST_TYPES = __CLASS__ . ':queryable-custompost-types';
    public final const REJECTED_QUERYABLE_CUSTOMPOST_TYPES = __CLASS__ . ':rejected-queryable-custompost-types';
    public final const QUERYABLE_TAG_TAXONOMIES = __CLASS__ . ':queryable-tag-taxonomies';
    public final const REJECTED_QUERYABLE_TAG_TAXONOMIES = __CLASS__ . ':rejected-queryable-tag-taxonomies';
    public final const QUERYABLE_CATEGORY_TAXONOMIES = __CLASS__ . ':queryable-category-taxonomies';
    public final const REJECTED_QUERYABLE_CATEGORY_TAXONOMIES = __CLASS__ . ':rejected-queryable-category-taxonomies';

    public final const ADMIN_ENDPOINT_GROUP_MODULE_CONFIGURATION = __CLASS__ . ':admin-endpoint-group-module-configuration';
    public final const ADMIN_ENDPOINT_GROUP_MODULE_CLASSES_TO_SKIP = __CLASS__ . ':admin-endpoint-group-module-classes-to-skip';

    public final const SUPPORTED_ADMIN_ENDPOINT_GROUPS = __CLASS__ . ':supported-admin-endpoint-groups';

    public final const FORBID_ACCESS = __CLASS__ . ':forbid-access';

    public final const EXECUTE_SETTINGS_PAGE_FUNCTIONALITY = __CLASS__ . ':execute-settings-page-functionality';

    /**
     * The groups of sections down the side of a Settings tab, each under
     * its title: list<array{title:string,modules:string[]}>
     */
    public final const SETTINGS_NAV_GROUPS = __CLASS__ . ':settings-nav-groups';

    /**
     * The capability needed to see and change a setting. The params are
     * the module, and the option (or `null` for the texts in its section)
     */
    public final const SETTING_CAPABILITY = __CLASS__ . ':setting-capability';

    /**
     * The capability needed to see and download the logs
     */
    public final const LOGS_CAPABILITY = __CLASS__ . ':logs-capability';

    /**
     * The capability needed to delete the logs
     */
    public final const DELETE_LOGS_CAPABILITY = __CLASS__ . ':delete-logs-capability';
}
