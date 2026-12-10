<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\Unit\PluginSkeleton;

use function addcslashes;
use function str_replace;
use function vsprintf;
use function array_map;
use function is_string;
use function addslashes;
use function str_starts_with;
use function strlen;
use function krsort;
use function reset;

/**
 * The slice of `wpdb` the uninstaller touches. `prepare()` substitutes the
 * placeholders the way `wpdb` does for the values used here, so that the
 * assertions can be made on the final statements.
 */
class FakeWPDB
{
    public string $prefix = 'wp_';

    /**
     * @var string[]
     */
    public array $queries = [];

    /**
     * @var array<string,string[]> The rows `get_col` answers, keyed by the start of the statement
     */
    public array $columns = [];

    /**
     * @var string[] The statements `get_col` was asked
     */
    public array $selects = [];

    public function __get(string $name): string
    {
        return $this->prefix . $name;
    }

    public function get_blog_prefix(): string // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    {
        return $this->prefix;
    }

    public function esc_like(string $text): string // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    {
        return addcslashes($text, '_%\\');
    }

    public function prepare(string $query, mixed ...$args): string
    {
        $query = str_replace(['%d', '%s'], ['%d', "'%s'"], $query);
        return vsprintf($query, array_map(
            static fn (mixed $arg): mixed => is_string($arg) ? addslashes($arg) : $arg,
            $args
        ));
    }

    public function query(string $query): int
    {
        $this->queries[] = $query;
        return 1;
    }

    /**
     * @return string[]
     */
    public function get_col(string $query): array // phpcs:ignore PSR1.Methods.CamelCapsMethodName.NotCamelCaps
    {
        $this->selects[] = $query;
        $matches = [];
        foreach ($this->columns as $prefix => $rows) {
            if (str_starts_with($query, $prefix)) {
                $matches[strlen($prefix)] = $rows;
            }
        }
        if ($matches === []) {
            return [];
        }
        krsort($matches);
        return reset($matches);
    }
}
