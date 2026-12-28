<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\StaticHelpers;

use GatoGraphQL\GatoGraphQL\ModuleSettings\Properties;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SettingsValueHelpersTest extends TestCase
{
    private const SETTING = 'module_option';

    /**
     * @param array<string,mixed> $values
     * @param array<string,mixed> $storedValues
     * @param array<string,mixed> $itemSetting
     * @param array<string,mixed> $expectedValues
     */
    #[DataProvider('provideStoredValuesNotShown')]
    public function testKeepStoredValuesNotShown(
        array $values,
        array $storedValues,
        array $itemSetting,
        array $expectedValues,
    ): void {
        $itemSettings = [
            [Properties::INPUT => 'option', Properties::NAME => self::SETTING, ...$itemSetting],
            [Properties::NAME => 'module_label', Properties::TYPE => Properties::TYPE_NULL],
        ];

        $keptValues = SettingsValueHelpers::keepStoredValuesNotShown($values, $storedValues, $itemSettings);
        $this->assertSame($expectedValues, $keptValues);

        $this->assertSame(
            $expectedValues,
            SettingsValueHelpers::keepStoredValuesNotShown($keptValues, $storedValues, $itemSettings),
            'WordPress can sanitize an option twice, and the second time must change nothing.'
        );
    }

    /**
     * @return array<string,array{0:array<string,mixed>,1:array<string,mixed>,2:array<string,mixed>,3:array<string,mixed>}>
     */
    public static function provideStoredValuesNotShown(): array
    {
        $string = [Properties::TYPE => Properties::TYPE_STRING];
        $rows = [Properties::TYPE => Properties::TYPE_PROPERTY_ARRAY, Properties::KEY_LABELS => ['es' => 'Spanish', 'fr' => 'French']];
        $chips = [...$rows, Properties::SUBTYPE => Properties::TYPE_BOOL];
        $list = [Properties::TYPE => Properties::TYPE_ARRAY, Properties::POSSIBLE_VALUES => ['post' => 'Posts', 'page' => 'Pages']];
        $listOfIDs = [Properties::TYPE => Properties::TYPE_ARRAY, Properties::POSSIBLE_VALUES => [5 => 'Five', 7 => 'Seven']];
        return [
            'a setting the form does not show is kept' => [
                [self::SETTING => 'new'],
                [self::SETTING => 'old', 'inactive-extension_model' => 'x', 'disabled-module_switch' => false],
                $string,
                [self::SETTING => 'new', 'inactive-extension_model' => 'x', 'disabled-module_switch' => false],
            ],
            'nothing stored yet' => [
                [self::SETTING => 'new'],
                [],
                $string,
                [self::SETTING => 'new'],
            ],
            'what is submitted wins, also when it is not a setting' => [
                [self::SETTING => 'new', 'last_saved_timestamp' => '2'],
                ['last_saved_timestamp' => '1'],
                $string,
                [self::SETTING => 'new', 'last_saved_timestamp' => '2'],
            ],
            'a setting shown and not submitted is not brought back' => [
                [],
                [self::SETTING => ['es' => true]],
                $chips,
                [],
            ],
            'an unticked switch stays off' => [
                [self::SETTING => false],
                [self::SETTING => true],
                [Properties::TYPE => Properties::TYPE_BOOL],
                [self::SETTING => false],
            ],
            'the row of a language the site does not have is kept' => [
                [self::SETTING => ['es' => 'deepl', 'fr' => '']],
                [self::SETTING => ['es' => 'claude', 'fr' => 'claude', 'pt' => 'gemini']],
                $rows,
                [self::SETTING => ['es' => 'deepl', 'fr' => '', 'pt' => 'gemini']],
            ],
            'only the rows shown can be unticked' => [
                [self::SETTING => ['es' => '1']],
                [self::SETTING => ['fr' => '1', 'pt' => '1']],
                $chips,
                [self::SETTING => ['es' => '1', 'pt' => '1']],
            ],
            'unticking every row shown keeps the others' => [
                [],
                [self::SETTING => ['fr' => '1', 'pt' => '1']],
                $chips,
                [self::SETTING => ['pt' => '1']],
            ],
            'an entry of a list that the form does not offer is kept' => [
                [self::SETTING => ['page']],
                [self::SETTING => ['post', 'product']],
                $list,
                [self::SETTING => ['page', 'product']],
            ],
            'the keys of the options are numbers, the stored entries can be strings' => [
                [self::SETTING => [5]],
                [self::SETTING => ['7', 9]],
                $listOfIDs,
                [self::SETTING => [5, 9]],
            ],
            'a list that shows every value stored drops the removed ones' => [
                [self::SETTING => ['page']],
                [self::SETTING => ['post', 'product']],
                [...$list, Properties::APPEND_VALUE_IF_NON_EXISTING => true],
                [self::SETTING => ['page']],
            ],
            'a list typed in a textarea is as typed' => [
                [self::SETTING => ['_price']],
                [self::SETTING => ['_price', '_sku']],
                [Properties::TYPE => Properties::TYPE_ARRAY],
                [self::SETTING => ['_price']],
            ],
        ];
    }

    /**
     * @param array<string,mixed> $values
     * @param array<string,mixed> $storedValues
     * @param array<string,mixed> $expectedValues
     */
    #[DataProvider('provideValuesByPermission')]
    public function testLeaveOnlyValuesShown(
        array $values,
        array $storedValues,
        array $expectedValues,
    ): void {
        $itemSettings = [
            [Properties::INPUT => 'model', Properties::NAME => 'model', Properties::TYPE => Properties::TYPE_STRING],
            [Properties::INPUT => 'key', Properties::NAME => 'key', Properties::TYPE => Properties::TYPE_STRING, Properties::SUBTYPE => Properties::TYPE_PASSWORD],
            [Properties::NAME => 'label', Properties::TYPE => Properties::TYPE_NULL],
        ];
        $this->assertSame(
            $expectedValues,
            SettingsValueHelpers::leaveOnlyValuesShown($values, $storedValues, $itemSettings)
        );
    }

    /**
     * @return array<string,array{0:array<string,mixed>,1:array<string,mixed>,2:array<string,mixed>}>
     */
    public static function provideValuesByPermission(): array
    {
        return [
            'a setting the user can change' => [['model' => 'new'], ['model' => 'old'], ['model' => 'new']],
            'a setting the user can not change' => [['model' => 'new', 'url' => 'https://other.test'], ['url' => 'https://mine.test'], ['model' => 'new']],
            'the name of a label' => [['label' => 'text'], [], []],
            'an empty password keeps the stored one' => [['key' => ''], ['key' => 'secret'], ['key' => 'secret']],
            'a missing password keeps the stored one' => [[], ['key' => 'secret'], ['key' => 'secret']],
            'a new password replaces the stored one' => [['key' => 'new'], ['key' => 'secret'], ['key' => 'new']],
            'an empty password, with none stored' => [['key' => ''], [], ['key' => '']],
        ];
    }
}
