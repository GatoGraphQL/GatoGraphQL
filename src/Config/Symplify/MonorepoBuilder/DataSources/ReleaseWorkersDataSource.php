<?php

declare(strict_types=1);

namespace PoP\PoP\Config\Symplify\MonorepoBuilder\DataSources;

use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\BumpVersionForDevInMonorepoMetadataFileReleaseWorker;
use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\BumpVersionForDevInPluginMainFileReleaseWorker;
use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\BumpVersionForDevInPluginNodeJSPackageJSONFilesReleaseWorker;
use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\ConvertStableTagVersionForProdInPluginReadmeFileReleaseWorker;
use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\ConvertVersionForProdInMonorepoMetadataFileReleaseWorker;
use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\ConvertVersionForProdInPluginBlockCompiledMarkdownFilesReleaseWorker;
use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\ConvertVersionForProdInPluginMainFileReleaseWorker;
use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\ConvertVersionForProdInPluginNodeJSPackageJSONFilesReleaseWorker;
use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\GuardOnDefaultBranchReleaseWorker;
use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\PushNextDevReleaseWorker;
use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\RestoreVersionForDevInPluginBlockCompiledMarkdownFilesReleaseWorker;
use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\SetNextMutualDependenciesReleaseWorker;
use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\UpdateBranchAliasReleaseWorker;
use PoP\PoP\OnDemand\Symplify\MonorepoBuilder\Release\ReleaseWorker\UpdateCurrentBranchAliasReleaseWorker;
use Symplify\MonorepoBuilder\Release\ReleaseWorker\PushTagReleaseWorker;
use Symplify\MonorepoBuilder\Release\ReleaseWorker\SetCurrentMutualDependenciesReleaseWorker;
use Symplify\MonorepoBuilder\Release\ReleaseWorker\TagVersionReleaseWorker;
use Symplify\MonorepoBuilder\Release\ReleaseWorker\UpdateReplaceReleaseWorker;

use function array_search;
use function array_values;
use function array_filter;
use function array_slice;

class ReleaseWorkersDataSource
{
    /**
     * @return string[]
     */
    public function getReleaseWorkerClasses(): array
    {
        return [
            GuardOnDefaultBranchReleaseWorker::class,

            // Remove "-dev" from the version
            ConvertVersionForProdInPluginMainFileReleaseWorker::class,
            ConvertStableTagVersionForProdInPluginReadmeFileReleaseWorker::class,
            ConvertVersionForProdInPluginNodeJSPackageJSONFilesReleaseWorker::class,
            ConvertVersionForProdInPluginBlockCompiledMarkdownFilesReleaseWorker::class,
            ConvertVersionForProdInMonorepoMetadataFileReleaseWorker::class,

            /**
             * When doing a major release, the current alias must also be updated,
             * or otherwise there'll be conflicts with the "conflict" entries.
             */
            UpdateCurrentBranchAliasReleaseWorker::class,

            // Default workers
            UpdateReplaceReleaseWorker::class,
            SetCurrentMutualDependenciesReleaseWorker::class,
            TagVersionReleaseWorker::class,
            PushTagReleaseWorker::class,
            SetNextMutualDependenciesReleaseWorker::class,
            UpdateBranchAliasReleaseWorker::class,

            // Add "-dev" again to the version
            BumpVersionForDevInMonorepoMetadataFileReleaseWorker::class,
            RestoreVersionForDevInPluginBlockCompiledMarkdownFilesReleaseWorker::class,
            BumpVersionForDevInPluginNodeJSPackageJSONFilesReleaseWorker::class,
            BumpVersionForDevInPluginMainFileReleaseWorker::class,

            // Default workers
            PushNextDevReleaseWorker::class,
        ];
    }

    /**
     * The release workers that open the next dev version: those after
     * pushing the release tag, without pushing the commit. Taking them
     * from the release workers keeps the downstream replacements and
     * additions (as they override getReleaseWorkerClasses).
     *
     * @return string[]
     */
    public function getBumpDevVersionReleaseWorkerClasses(): array
    {
        $releaseWorkerClasses = $this->getReleaseWorkerClasses();
        $pos = array_search(PushTagReleaseWorker::class, $releaseWorkerClasses);
        if ($pos === false) {
            return [];
        }
        /** @var int $pos */
        return array_values(array_filter(
            array_slice($releaseWorkerClasses, $pos + 1),
            fn (string $releaseWorkerClass) => $releaseWorkerClass !== PushNextDevReleaseWorker::class
        ));
    }
}
