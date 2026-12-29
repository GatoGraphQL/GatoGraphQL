<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\StaticHelpers;

use GatoGraphQL\GatoGraphQL\ModuleSettings\Properties;

use function array_diff_key;
use function array_flip;
use function array_key_exists;
use function array_keys;
use function array_merge;
use function array_replace;
use function is_array;

/**
 * What the Settings page stores, from the values its form submits
 */
class SettingsValueHelpers
{
    /**
     * Remove the values that the form does not show, as the user is not
     * allowed to change them.
     *
     * The form does not print a password to whoever can't read it, so an
     * empty one means that the user did not replace it.
     *
     * @param array<string,mixed> $values
     * @param array<string,mixed> $storedValues
     * @param array<array<string,mixed>> $itemSettings The settings shown in the form
     * @return array<string,mixed>
     */
    public static function leaveOnlyValuesShown(
        array $values,
        array $storedValues,
        array $itemSettings,
    ): array {
        $shownValues = [];
        foreach ($itemSettings as $itemSetting) {
            // No option => it is a label
            if (($itemSetting[Properties::INPUT] ?? null) === null) {
                continue;
            }
            /** @var string */
            $name = $itemSetting[Properties::NAME];
            if (
                ($itemSetting[Properties::SUBTYPE] ?? null) === Properties::TYPE_PASSWORD
                && empty($values[$name])
                && isset($storedValues[$name])
            ) {
                $shownValues[$name] = $storedValues[$name];
                continue;
            }
            if (!array_key_exists($name, $values)) {
                continue;
            }
            $shownValues[$name] = $values[$name];
        }
        return $shownValues;
    }

    /**
     * The form submits only what it shows. A value stored that it could
     * not show (the setting of an inactive extension or a disabled
     * module, the entry of a language, post type or license that the
     * site does not have right now) is not one that the user removed, so
     * keep it, for when it can be shown again.
     *
     * What the form does show is as submitted, also when it is empty.
     *
     * @param array<string,mixed> $values The normalized values, from the form
     * @param array<string,mixed> $storedValues
     * @param array<array<string,mixed>> $itemSettings The settings shown in the form
     * @return array<string,mixed>
     */
    public static function keepStoredValuesNotShown(
        array $values,
        array $storedValues,
        array $itemSettings,
    ): array {
        $shownNames = [];
        foreach ($itemSettings as $itemSetting) {
            // No option => it is a label
            if (($itemSetting[Properties::INPUT] ?? null) === null) {
                continue;
            }
            /** @var string */
            $name = $itemSetting[Properties::NAME];
            $shownNames[] = $name;
            $storedValue = $storedValues[$name] ?? null;
            if (!is_array($storedValue)) {
                continue;
            }
            $value = $values[$name] ?? [];
            if (!is_array($value)) {
                continue;
            }
            $keptValue = self::keepStoredEntriesNotShown($value, $storedValue, $itemSetting);
            if ($keptValue === $value) {
                continue;
            }
            $values[$name] = $keptValue;
        }
        return $values + array_diff_key($storedValues, array_flip($shownNames));
    }

    /**
     * @param array<mixed> $value
     * @param array<mixed> $storedValue
     * @param array<string,mixed> $itemSetting
     * @return array<mixed>
     */
    private static function keepStoredEntriesNotShown(
        array $value,
        array $storedValue,
        array $itemSetting,
    ): array {
        $type = $itemSetting[Properties::TYPE] ?? null;

        if ($type === Properties::TYPE_PROPERTY_ARRAY) {
            /** @var array<string|int,string> */
            $keyLabels = $itemSetting[Properties::KEY_LABELS] ?? [];
            return array_replace($value, array_diff_key($storedValue, $keyLabels));
        }

        /** @var array<string|int,string> */
        $possibleValues = $itemSetting[Properties::POSSIBLE_VALUES] ?? [];
        if (
            $type !== Properties::TYPE_ARRAY
            || $possibleValues === []
            // The form shows these values too
            || ($itemSetting[Properties::APPEND_VALUE_IF_NON_EXISTING] ?? false)
        ) {
            return $value;
        }

        $shownEntries = array_merge(array_keys($possibleValues), $value);
        foreach ($storedValue as $storedEntry) {
            if (
                is_array($storedEntry)
                || SettingsControlHelpers::isSelectedValue((string) $storedEntry, $shownEntries)
            ) {
                continue;
            }
            $value[] = $storedEntry;
        }
        return $value;
    }
}
