<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\StaticHelpers;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PermissionGrantHelpersTest extends TestCase
{
    private const PERMISSION_CAPABILITIES = ['gato_prompts', 'gato_logs'];

    /**
     * @param array<string,bool> $userCapabilities
     * @param string[] $userRoles
     * @param array<string,bool> $expectedCapabilities
     */
    #[DataProvider('provideGrantedCapabilities')]
    public function testAddGrantedCapabilities(
        array $userCapabilities,
        array $userRoles,
        int $userID,
        mixed $grants,
        array $expectedCapabilities,
    ): void {
        $this->assertEquals(
            $expectedCapabilities,
            PermissionGrantHelpers::addGrantedCapabilities(
                $userCapabilities,
                self::PERMISSION_CAPABILITIES,
                $userRoles,
                $userID,
                PermissionGrantHelpers::normalizeGrants($grants),
            )
        );
    }

    /**
     * @return array<string,array{0:array<string,bool>,1:string[],2:int,3:mixed,4:array<string,bool>}>
     */
    public static function provideGrantedCapabilities(): array
    {
        $editor = ['edit_posts' => true];
        $grants = [
            'roles' => ['editor' => ['gato_prompts']],
            'users' => [7 => ['gato_logs']],
        ];
        return [
            'whoever manages the options holds them all' => [
                ['manage_options' => true], ['administrator'], 1, [],
                ['manage_options' => true, 'gato_prompts' => true, 'gato_logs' => true],
            ],
            'a denied manage_options holds none' => [['manage_options' => false], ['editor'], 2, [], ['manage_options' => false]],
            'nothing granted' => [$editor, ['editor'], 2, [], $editor],
            'granted to the role' => [$editor, ['editor'], 2, $grants, $editor + ['gato_prompts' => true]],
            'granted to the user' => [$editor, ['author'], 7, $grants, $editor + ['gato_logs' => true]],
            'granted to the role and the user' => [$editor, ['author', 'editor'], 7, $grants, $editor + ['gato_prompts' => true, 'gato_logs' => true]],
            'granted to others' => [$editor, ['author'], 8, $grants, $editor],
            'a logged-out visitor' => [[], [], 0, ['users' => [0 => ['gato_logs']]], []],
            'held through the role itself' => [['gato_logs' => true], ['editor'], 2, [], ['gato_logs' => true]],
            'a capability that is not a permission' => [
                $editor, ['editor'], 7,
                ['roles' => ['editor' => ['manage_options']], 'users' => [7 => ['edit_users']]],
                $editor,
            ],
            'malformed grants' => [$editor, ['editor'], 7, ['roles' => 'gato_logs', 'users' => [7 => 'gato_logs']], $editor],
            'grants that are not an array' => [$editor, ['editor'], 7, 'gato_logs', $editor],
        ];
    }

    public function testReplaceShownGrantsKeepsWhatTheScreenDoesNotShow(): void
    {
        $this->assertSame(
            [
                'roles' => [
                    'editor' => ['gato_prompts', 'gato_of_an_inactive_extension'],
                    'role_of_an_inactive_plugin' => ['gato_logs'],
                ],
                'users' => [9 => ['gato_logs']],
            ],
            PermissionGrantHelpers::replaceShownGrants(
                [
                    'roles' => [
                        'editor' => ['gato_logs', 'gato_of_an_inactive_extension'],
                        'role_of_an_inactive_plugin' => ['gato_logs'],
                    ],
                    'users' => [7 => ['gato_logs']],
                ],
                [
                    'roles' => ['editor' => ['gato_prompts', 'manage_options'], 'author' => ['gato_logs']],
                    'users' => [9 => ['gato_logs']],
                ],
                ['roles' => ['editor'], 'users' => [7, 9]],
                ['gato_prompts', 'gato_logs'],
            )
        );
    }

    public function testNormalizeGrants(): void
    {
        $this->assertSame(
            ['roles' => ['editor' => ['gato_logs']], 'users' => [7 => ['gato_prompts']]],
            PermissionGrantHelpers::normalizeGrants([
                'roles' => ['editor' => ['gato_logs', 'gato_logs', '', 3], 'author' => []],
                'users' => ['7' => ['gato_prompts'], '-1' => ['gato_logs'], 'admin' => ['gato_logs']],
                'other' => ['editor' => ['gato_logs']],
            ])
        );
    }
}
