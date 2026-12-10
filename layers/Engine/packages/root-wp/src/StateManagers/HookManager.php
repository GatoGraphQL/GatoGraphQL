<?php

declare(strict_types=1);

namespace PoP\RootWP\StateManagers;

use PoP\Root\StateManagers\HookManagerInterface;

use function add_filter;
use function remove_filter;
use function apply_filters;
use function add_action;
use function remove_action;
use function do_action;

/**
 * Use the WordPress hook system
 */
class HookManager implements HookManagerInterface
{
    public function addFilter(string $tag, callable $function_to_add, int $priority = 10, int $accepted_args = 1): void
    {
        add_filter($tag, $function_to_add, $priority, $accepted_args);
    }
    public function removeFilter(string $tag, callable $function_to_remove, int $priority = 10): bool
    {
        return remove_filter($tag, $function_to_remove, $priority);
    }
    public function applyFilters(string $tag, mixed $value, mixed ...$args): mixed
    {
        if ($tag === '') {
            return $value;
        }
        return apply_filters($tag, $value, ...$args);
    }
    public function addAction(string $tag, callable $function_to_add, int $priority = 10, int $accepted_args = 1): void
    {
        add_action($tag, $function_to_add, $priority, $accepted_args);
    }
    public function removeAction(string $tag, callable $function_to_remove, int $priority = 10): bool
    {
        return remove_action($tag, $function_to_remove, $priority);
    }
    public function doAction(string $tag, mixed ...$args): void
    {
        if ($tag === '') {
            return;
        }
        do_action($tag, ...$args);
    }
}
