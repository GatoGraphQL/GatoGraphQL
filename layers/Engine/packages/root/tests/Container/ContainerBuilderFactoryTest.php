<?php

declare(strict_types=1);

namespace PoP\Root\Container;

use ArrayObject;
use Error;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PoP\Root\Environment;
use Symfony\Component\Filesystem\Filesystem;

use function chmod;
use function dirname;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function fopen;
use function getenv;
use function is_writable;
use function mkdir;
use function putenv;
use function scandir;
use function stream_get_contents;
use function sys_get_temp_dir;
use function uniqid;

class ContainerBuilderFactoryTest extends TestCase
{
    private string $directory;
    private string $applicationName;
    private string|false $applicationEnvironment;

    protected function setUp(): void
    {
        parent::setUp();
        $id = uniqid();
        $this->directory = sys_get_temp_dir() . '/gato-container-cache-' . $id;
        $this->applicationName = 'Test' . $id;
        $this->applicationEnvironment = getenv(Environment::APPLICATION_ENVIRONMENT);
        putenv(Environment::APPLICATION_ENVIRONMENT . '=' . Environment::APPLICATION_ENVIRONMENT_PROD);
    }

    protected function tearDown(): void
    {
        putenv(
            $this->applicationEnvironment === false
                ? Environment::APPLICATION_ENVIRONMENT
                : Environment::APPLICATION_ENVIRONMENT . '=' . $this->applicationEnvironment
        );
        if (file_exists($this->getCacheFolder())) {
            chmod($this->getCacheFolder(), 0777);
        }
        (new Filesystem())->remove($this->directory);
        parent::tearDown();
    }

    public function testTheContainerIsStoredAndLoadedFromTheCache(): void
    {
        $factory = $this->createFactory();
        $this->assertFalse($factory->isCached());
        $this->registerServiceAndCompile($factory);

        $cachedFactory = $this->createFactory();
        $this->assertTrue($cachedFactory->isCached());
        $this->assertNotInstanceOf(ContainerBuilder::class, $cachedFactory->getInstance());
        $this->assertInstanceOf(ArrayObject::class, $cachedFactory->getInstance()->get('test_service'));
    }

    #[DataProvider('provideBrokenCacheFileContents')]
    public function testABrokenCacheFileIsRebuilt(string $contents): void
    {
        $this->writeCacheFile($contents);

        $factory = $this->createFactory();
        $this->assertFalse($factory->isCached(), 'The modules register their services only when the container is not cached');
        $this->registerServiceAndCompile($factory);

        $this->assertInstanceOf(ArrayObject::class, $factory->getInstance()->get('test_service'));
        $this->assertStringContainsString(
            'class ' . $factory->getContainerClassName(),
            (string) file_get_contents($this->getCacheFile())
        );
    }

    /**
     * @return array<string,array{string}>
     */
    public static function provideBrokenCacheFileContents(): array
    {
        return [
            'empty' => [''],
            'cut in the middle of the class' => ["<?php\n\nnamespace PoPContainer;\n\nclass ApplicationServiceContainer\n{\n    public function"],
            'cut before the class' => ["<?php\n\nnamespace PoPContainer;\n"],
        ];
    }

    public function testABrokenCacheFileThrowsInDevelopment(): void
    {
        putenv(Environment::APPLICATION_ENVIRONMENT . '=' . Environment::APPLICATION_ENVIRONMENT_DEV);
        $this->writeCacheFile('');

        $this->expectException(Error::class);
        $this->createFactory();
    }

    /**
     * A request that opened the file before keeps reading the same
     * contents, as the new file replaces it instead of overwriting it.
     */
    public function testWritingTheCacheReplacesTheFile(): void
    {
        $factory = $this->createFactory();
        $this->writeCacheFile('previous contents');
        $handle = fopen($this->getCacheFile(), 'r');
        $this->assertNotFalse($handle);

        $this->registerServiceAndCompile($factory);

        $this->assertSame('previous contents', stream_get_contents($handle));
        $this->assertStringContainsString(
            'class ' . $factory->getContainerClassName(),
            (string) file_get_contents($this->getCacheFile())
        );
        $this->assertSame(['.', '..', 'container.php'], scandir($this->getCacheFolder()));
    }

    public function testTheContainerWorksWhenTheCacheCannotBeWritten(): void
    {
        $factory = $this->createFactory();
        mkdir($this->getCacheFolder(), 0777, true);
        chmod($this->getCacheFolder(), 0555);
        if (is_writable($this->getCacheFolder())) {
            $this->markTestSkipped('The user running the tests can write to any folder');
        }

        $this->registerServiceAndCompile($factory);

        $this->assertInstanceOf(ArrayObject::class, $factory->getInstance()->get('test_service'));
        $this->assertFileDoesNotExist($this->getCacheFile());
    }

    private function createFactory(): ContainerBuilderFactory
    {
        $factory = new ContainerBuilderFactory();
        $factory->init($this->applicationName, true, 'test', $this->directory);
        return $factory;
    }

    private function registerServiceAndCompile(ContainerBuilderFactory $factory): void
    {
        /** @var ContainerBuilder */
        $containerBuilder = $factory->getInstance();
        $containerBuilder->register('test_service', ArrayObject::class)->setPublic(true);
        $factory->maybeCompileAndCacheContainer();
    }

    private function writeCacheFile(string $contents): void
    {
        (new Filesystem())->mkdir(dirname($this->getCacheFile()));
        file_put_contents($this->getCacheFile(), $contents);
    }

    private function getCacheFolder(): string
    {
        return $this->directory . '/test/PoPContainer_' . $this->applicationName . '/ApplicationServiceContainer';
    }

    private function getCacheFile(): string
    {
        return $this->getCacheFolder() . '/container.php';
    }
}
