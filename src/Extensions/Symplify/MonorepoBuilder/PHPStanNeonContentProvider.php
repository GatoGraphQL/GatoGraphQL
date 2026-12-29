<?php

declare(strict_types=1);

namespace PoP\PoP\Extensions\Symplify\MonorepoBuilder;

use Nette\Neon\Neon;
use PoP\PoP\Extensions\Symplify\MonorepoBuilder\Json\SourcePackagesProvider;
use Symplify\PackageBuilder\Neon\NeonPrinter;
use Symplify\SmartFileSystem\SmartFileInfo;
use Symplify\SymplifyKernel\Exception\ShouldNotHappenException;

use function file_exists;
use function sprintf;
use function array_map;
use function str_starts_with;
use function array_merge;
use function array_values;
use function array_unique;

final class PHPStanNeonContentProvider
{
    /**
     * @var string
     */
    private const INCLUDES_KEY = 'includes';
    /**
     * @var string
     */
    private const PARAMETERS = 'parameters';
    /**
     * @var string
     */
    private const LEVEL = 'level';

    public function __construct(
        private SourcePackagesProvider $sourcePackagesProvider,
        private NeonPrinter $neonPrinter
    ) {
    }

    /**
     * Merge all common includes together, and all paths to package configs
     * @param string[] $packagesToSkip
     */
    public function provideContent(array $packagesToSkip = [], string|int $level = 'max', bool $includeRoot = true): string
    {
        $sourcePackages = $this->sourcePackagesProvider->provideSourcePackages(
            true,
            false,
            $packagesToSkip,
        );

        $phpStanNeon = [
            self::PARAMETERS => [
                self::LEVEL => $level,
            ],
            self::INCLUDES_KEY => $this->provideIncludes($sourcePackages, $includeRoot),
        ];

        return $this->neonPrinter->printNeon($phpStanNeon);
    }

    /**
     * Provide a list with all included extensions for all packages,
     * extracted from reading each package's phpstan.neon
     *
     * @param string[] $sourcePackages
     * @return string[]
     */
    private function provideIncludes(array $sourcePackages, bool $includeRoot): array
    {
        $phpstanConfigIncludes = [];
        if ($includeRoot) {
            $phpstanConfigIncludes[] = 'phpstan.neon.dist';
        }
        foreach ($sourcePackages as $package) {
            $packagePHPStanConfigFilePath = $package . DIRECTORY_SEPARATOR . 'phpstan.neon';
            if (!file_exists($packagePHPStanConfigFilePath)) {
                throw new ShouldNotHappenException(sprintf(
                    'PHPStan config file "%s" does not exist',
                    $packagePHPStanConfigFilePath
                ));
            }

            // Read the content, and extract all included files
            $packagePHPStanConfigFile = new SmartFileInfo($packagePHPStanConfigFilePath);
            $content = $packagePHPStanConfigFile->getContents();

            $data = (array) Neon::decode($content);
            $includes = $data[self::INCLUDES_KEY] ?? [];

            // If the included file is under vendor/, reference it directly
            // Otherwise, add the path to the package (eg: for phpstan.neon.dist)
            $includes = array_map(
                fn ($path) => str_starts_with($path, 'vendor/') ? $path : $package . DIRECTORY_SEPARATOR . $path,
                $includes
            );

            $phpstanConfigIncludes = array_merge(
                $phpstanConfigIncludes,
                $includes
            );
        }
        // Remove duplicates
        $phpstanConfigIncludes = array_values(array_unique($phpstanConfigIncludes));
        return $phpstanConfigIncludes;
    }
}
