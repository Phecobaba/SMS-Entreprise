<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class ReleaseManifestToolTest extends TestCase
{
    private string $temporaryRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->temporaryRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'oakfield-release-'.bin2hex(random_bytes(6));
        mkdir($this->temporaryRoot.'/app', 0777, true);
        mkdir($this->temporaryRoot.'/vendor', 0777, true);
        mkdir($this->temporaryRoot.'/public/build', 0777, true);
        file_put_contents($this->temporaryRoot.'/app/kept.php', '<?php echo "kept";');
        file_put_contents($this->temporaryRoot.'/public/build/app.js', 'built');
        file_put_contents($this->temporaryRoot.'/vendor/secret.php', 'excluded');
        file_put_contents($this->temporaryRoot.'/.env', 'SECRET=excluded');
        file_put_contents($this->temporaryRoot.'/package.json', '{}');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->temporaryRoot);

        parent::tearDown();
    }

    public function test_manifest_is_deterministic_excludes_runtime_files_and_compare_detects_change(): void
    {
        $firstRun = $this->manifestProcess();
        $firstRun->mustRun();
        $first = file_get_contents($this->temporaryRoot.'/release-manifest.txt');

        self::assertStringContainsString("app/kept.php\t", $first);
        self::assertStringContainsString("public/build/app.js\t", $first);
        self::assertStringNotContainsString('.env', $first);
        self::assertStringNotContainsString('vendor/', $first);

        $secondRun = $this->manifestProcess();
        $secondRun->mustRun();
        self::assertSame($first, file_get_contents($this->temporaryRoot.'/release-manifest.txt'));

        file_put_contents($this->temporaryRoot.'/first.txt', $first);
        file_put_contents($this->temporaryRoot.'/app/kept.php', '<?php echo "changed";');
        $this->manifestProcess()->mustRun();

        $compare = new Process([
            PHP_BINARY,
            dirname(__DIR__, 2).'/tools/compare-manifests.php',
            $this->temporaryRoot.'/first.txt',
            $this->temporaryRoot.'/release-manifest.txt',
        ]);
        $compare->run();

        self::assertSame(1, $compare->getExitCode());
        self::assertStringContainsString('app/kept.php', $compare->getOutput());
        self::assertStringContainsString('DIFFERENT (1)', $compare->getOutput());
    }

    private function manifestProcess(): Process
    {
        return new Process([
            PHP_BINARY,
            dirname(__DIR__, 2).'/tools/release-manifest.php',
            $this->temporaryRoot,
        ]);
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
