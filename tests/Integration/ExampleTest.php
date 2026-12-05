<?php

declare(strict_types=1);

namespace IndianOpinion\HeadlineOptions\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * The README says examples/score-without-wordpress.php runs as is. Run it from
 * a copy of the plugin with no vendor/ directory, as on a fresh clone.
 */
final class ExampleTest extends TestCase
{
    private string $dir = '';

    protected function tearDown(): void
    {
        if ($this->dir !== '' && is_dir($this->dir)) {
            self::remove($this->dir);
        }
    }

    public function testScoreExampleRunsOnAFreshCloneWithoutComposer(): void
    {
        $root = dirname(__DIR__, 2);
        $this->dir = sys_get_temp_dir() . '/headline-options-example-' . bin2hex(random_bytes(6));
        self::copy($root . '/src', $this->dir . '/src');
        self::copy($root . '/examples', $this->dir . '/examples');
        copy($root . '/bootstrap.php', $this->dir . '/bootstrap.php');
        self::assertDirectoryDoesNotExist($this->dir . '/vendor');

        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', $this->dir . '/examples/score-without-wordpress.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);

        self::assertSame('', $err);
        self::assertSame(0, $code);
        self::assertStringContainsString('Reserve Bank holds repo rate at 6.5% as inflation eases', $out);
        self::assertStringContainsString('Not in the article: 12.', $out);
    }

    private static function copy(string $from, string $to): void
    {
        mkdir($to, 0777, true);
        foreach (scandir($from) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            if (is_dir($from . '/' . $name)) {
                self::copy($from . '/' . $name, $to . '/' . $name);
            } else {
                copy($from . '/' . $name, $to . '/' . $name);
            }
        }
    }

    private static function remove(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $dir . '/' . $name;
            is_dir($path) ? self::remove($path) : unlink($path);
        }
        rmdir($dir);
    }
}
