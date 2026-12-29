<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Hooks;

use GatoGraphQL\GatoGraphQL\AppHelpers;
use PoP\Root\Hooks\AbstractHookSet;

/**
 * For a hook set that hooks into WordPress (`add_action`, `add_filter`),
 * whose hooks are global, unlike the application's own (`App::addAction`).
 *
 * The internal GraphQL server boots a second application, which would
 * add the same hooks again.
 */
abstract class AbstractMainAppThreadHookSet extends AbstractHookSet
{
    public function isServiceEnabled(): bool
    {
        if (!AppHelpers::isMainAppThread()) {
            return false;
        }
        return parent::isServiceEnabled();
    }
}
