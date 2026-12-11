<?php

declare(strict_types=1);

namespace PoPWPSchema\Menus\Constants;

class HookNames
{
    /**
     * Resolves the menu for a member of the menu "by" input that this
     * package doesn't know, which another package added to the input
     * (eg: a multilingual plugin adds a location within a language).
     *
     * Arguments: the menu ID (null until a callback finds it), the "by" input.
     */
    public final const RESOLVE_MENU_BY = __CLASS__ . ':resolve-menu-by';
}
