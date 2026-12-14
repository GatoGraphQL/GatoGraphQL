<?php

declare(strict_types=1);

namespace PoP\ComponentModel\StaticHelpers;

use PoP\ComponentModel\Engine\EngineIterationFieldSet;
use PoP\GraphQLParser\Spec\Parser\Ast\FieldInterface;
use SplObjectStorage;
use stdClass;

use function array_values;
use function array_intersect;
use function is_array;
use function array_is_list;

class MethodHelpers
{
    /**
     * @param array<string|int,EngineIterationFieldSet> $idFieldSet
     * @return SplObjectStorage<FieldInterface,array<string|int>>
     */
    public static function orderIDsByDirectFields(array $idFieldSet): SplObjectStorage
    {
        /** @var SplObjectStorage<FieldInterface,array<string|int>> */
        $fieldIDs = new SplObjectStorage();
        foreach ($idFieldSet as $id => $fieldSet) {
            foreach ($fieldSet->fields as $field) {
                $ids = $fieldIDs[$field] ?? [];
                $ids[] = $id;
                $fieldIDs[$field] = $ids;
            }
        }
        return $fieldIDs;
    }

    /**
     * @param array<string|int,EngineIterationFieldSet> $idFieldSet
     * @return FieldInterface[]
     */
    public static function getFieldsFromIDFieldSet(array $idFieldSet): array
    {
        /**
         * Deduplicate while building, keyed by `getUniqueID()`. Avoids the
         * previous `array_merge(...)` accumulator + final
         * `array_unique` (which casts each `FieldInterface` to its uniqueID
         * string for comparison).
         *
         * @var array<string,FieldInterface>
         */
        $fieldsByUniqueID = [];
        foreach ($idFieldSet as $fieldSet) {
            foreach ($fieldSet->fields as $field) {
                $fieldUniqueID = $field->getUniqueID();
                if (!isset($fieldsByUniqueID[$fieldUniqueID])) {
                    $fieldsByUniqueID[$fieldUniqueID] = $field;
                }
            }
        }
        return array_values($fieldsByUniqueID);
    }

    /**
     * @param array<string|int,EngineIterationFieldSet> $idFieldSet
     * @param FieldInterface[] $fields
     * @return array<string|int,EngineIterationFieldSet>
     */
    public static function filterFieldsInIDFieldSet(
        array $idFieldSet,
        array $fields
    ): array {
        $restrictedIDFieldSet = [];
        foreach ($idFieldSet as $id => $fieldSet) {
            // @phpstan-ignore-next-line
            $matchingFields = array_intersect(
                $fields,
                $fieldSet->fields
            );
            if ($matchingFields === []) {
                continue;
            }
            $restrictedIDFieldSet[$id] = new EngineIterationFieldSet(
                $matchingFields,
                $fieldSet->conditionalFields
            );
        }
        return $restrictedIDFieldSet;
    }

    /**
     * Convert associative arrays (and their elements) to stdClass,
     * which is the data structure used for inputs in GraphQL.
     *
     * @param mixed[] $array
     * @return mixed[]|stdClass
     *
     * @see https://stackoverflow.com/a/4790485
     */
    public static function recursivelyConvertAssociativeArrayToStdClass(array $array): array|stdClass
    {
        foreach ($array as $key => $value) {
            if (!is_array($value)) {
                continue;
            }
            $array[$key] = static::recursivelyConvertAssociativeArrayToStdClass($value);
        }
        // If it is an associative array, transform to stdClass
        if (!array_is_list($array)) {
            return (object) $array;
        }
        return $array;
    }

    /**
     * Convert an stdClass (and its inner elements) to associative arrays.
     *
     * @param stdClass|mixed[] $objectOrArray
     * @return array<string,mixed>
     *
     * @see https://stackoverflow.com/a/4790485
     */
    public static function recursivelyConvertStdClassToAssociativeArray(
        stdClass|array $objectOrArray,
        bool $skipConvertingEmptyObjects = false
    ): array {
        $array = [];
        foreach ((array) $objectOrArray as $key => $value) {
            if ($value instanceof stdClass && (!$skipConvertingEmptyObjects || ((array) $value !== []))) {
                $array[$key] = static::recursivelyConvertStdClassToAssociativeArray($value, $skipConvertingEmptyObjects);
                continue;
            }
            if (is_array($value)) {
                $array[$key] = static::recursivelyConvertStdClassToAssociativeArray($value, $skipConvertingEmptyObjects);
                continue;
            }
            $array[$key] = $value;
        }
        return $array;
    }
}
