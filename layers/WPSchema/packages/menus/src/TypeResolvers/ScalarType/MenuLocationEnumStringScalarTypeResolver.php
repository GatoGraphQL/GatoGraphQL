<?php

declare(strict_types=1);

namespace PoPWPSchema\Menus\TypeResolvers\ScalarType;

use PoPSchema\SchemaCommons\TypeResolvers\ScalarType\AbstractEnumStringScalarTypeResolver;

use function array_keys;
use function get_registered_nav_menus;

class MenuLocationEnumStringScalarTypeResolver extends AbstractEnumStringScalarTypeResolver
{
    public function getTypeName(): string
    {
        return 'MenuLocationEnumString';
    }

    public function getEnumStringTypeDescription(): ?string
    {
        return $this->__('Menu Locations', 'gatographql');
    }

    /**
     * @return string[]
     */
    public function getPossibleValues(): array
    {
        return array_keys(get_registered_nav_menus());
    }
}
