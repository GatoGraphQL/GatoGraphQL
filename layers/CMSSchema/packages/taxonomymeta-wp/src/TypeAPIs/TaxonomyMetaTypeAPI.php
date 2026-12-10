<?php

declare(strict_types=1);

namespace PoPCMSSchema\TaxonomyMetaWP\TypeAPIs;

use PoPCMSSchema\MetaQueryWP\TypeAPIs\ProtectedMetaKeyResolverTrait;
use PoPCMSSchema\TaxonomyMeta\TypeAPIs\AbstractTaxonomyMetaTypeAPI;
use WP_Term;

use function current_user_can;
use function get_term_meta;
use function is_protected_meta;
use function is_object;
use function is_array;
use function array_map;
use function maybe_unserialize;
use function array_keys;

class TaxonomyMetaTypeAPI extends AbstractTaxonomyMetaTypeAPI
{
    use ProtectedMetaKeyResolverTrait;

    public function isMetaKeyProtected(string $key): bool
    {
        if (current_user_can('manage_options')) {
            return false;
        }
        if (!$this->isMetaKeyProtectedByCMS($key)) {
            return false;
        }
        return !$this->isMetaKeyExplicitlyAllowed($key);
    }

    protected function isMetaKeyProtectedByCMS(string $key): bool
    {
        return $this->matchesProtectedMetaKey(
            $key,
            fn (string $candidateKey): bool => is_protected_meta($candidateKey, 'term')
        );
    }

    protected function getMetaDatabaseTableName(): string
    {
        global $wpdb;
        return $wpdb->termmeta;
    }

    public function isMetaKeyProtectedFromReading(string $key): bool
    {
        return $this->isMetaKeyProtected($key);
    }

    /**
     * If the key is non-existent, return `null`.
     * Otherwise, return the value.
     */
    protected function doGetTaxonomyMeta(string|int|object $termObjectOrID, string $key, bool $single = false): mixed
    {
        if (is_object($termObjectOrID)) {
            /** @var WP_Term */
            $term = $termObjectOrID;
            $termID = $term->term_id;
        } else {
            $termID = $termObjectOrID;
        }

        // This function does not differentiate between a stored empty value,
        // and a non-existing key! So if empty, treat it as non-existent and return null
        $value = get_term_meta((int)$termID, $key, $single);
        if (($single && $value === '') || (!$single && $value === [])) {
            return null;
        }
        return $value;
    }

    /**
     * @return array<string,mixed>
     */
    public function getAllTaxonomyTermMeta(string|int|object $termObjectOrID): array
    {
        if (is_object($termObjectOrID)) {
            /** @var WP_Term */
            $term = $termObjectOrID;
            $termID = $term->term_id;
        } else {
            $termID = $termObjectOrID;
        }

        $meta = get_term_meta((int)$termID) ?? [];
        if (!is_array($meta)) {
            return [];
        }

        return array_map(
            /**
             * @param mixed[] $items
             * @return mixed[]
             */
            function (array $items): array {
                return array_map(
                    maybe_unserialize(...),
                    $items
                );
            },
            $meta
        );
    }

    /**
     * @return string[]
     */
    public function getTaxonomyTermMetaKeys(string|int|object $termObjectOrID): array
    {
        return array_keys($this->getAllTaxonomyTermMeta($termObjectOrID));
    }
}
