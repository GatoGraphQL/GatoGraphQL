<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\StaticHelpers;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OptionsScreenHelpersTest extends TestCase
{
    /**
     * @param string[] $includedFiles
     */
    #[DataProvider('provideRequests')]
    public function testWhichRequestsRunTheOptionsScreen(string $currentPage, array $includedFiles, bool $expected): void
    {
        $this->assertSame($expected, OptionsScreenHelpers::runsOptionsScreen($currentPage, $includedFiles));
    }

    /**
     * @return array<string,array{0:string,1:string[],2:bool}>
     */
    public static function provideRequests(): array
    {
        return [
            'the screen' => ['options.php', ['/app/wp-admin/options.php'], true],
            'the screen, under the name of another one' => ['index.php', ['/app/wp-admin/options.php', '/app/wp-load.php'], true],
            'on Windows' => ['admin-post.php', ['C:\\app\\wp-admin\\options.php'], true],
            'another screen' => ['admin-post.php', ['/app/wp-admin/admin-post.php'], false],
            'a file with the same name' => ['admin.php', ['/app/wp-admin/admin.php', '/app/wp-content/plugins/some/options.php'], false],
        ];
    }
}
