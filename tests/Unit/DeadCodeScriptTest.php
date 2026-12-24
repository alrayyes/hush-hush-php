<?php

declare(strict_types=1);

namespace HushHush\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * scripts/dead-code.sh is report only: findings pass, a broken run fails.
 *
 * @internal
 */
final class DeadCodeScriptTest extends TestCase
{
    #[Test]
    public function passesARunWithFindings(): void
    {
        self::assertSame(0, self::runScript('{"totals":{"errors":0,"file_errors":1},"files":{}}'));
    }

    #[Test]
    #[DataProvider('provideFailsARunThatDidNotFinishCases')]
    public function failsARunThatDidNotFinish(string $output): void
    {
        self::assertNotSame(0, self::runScript($output));
    }

    /** @return iterable<string, array{string}> */
    public static function provideFailsARunThatDidNotFinishCases(): iterable
    {
        yield 'no output' => [''];

        yield 'general error' => ['{"totals":{"errors":1,"file_errors":0},"files":[]}'];

        yield 'not json' => ['Fatal error'];
    }

    private static function runScript(string $output): int
    {
        $fake = (string) tempnam(sys_get_temp_dir(), 'phpstan');
        file_put_contents($fake, "#!/bin/sh\nprintf '%s' " . escapeshellarg($output) . "\nexit 1\n");
        chmod($fake, 0o755);
        $script = __DIR__ . '/../../scripts/dead-code.sh';
        exec('PHPSTAN=' . escapeshellarg($fake) . ' bash ' . escapeshellarg($script) . ' 2>&1', $lines, $status);
        unlink($fake);

        return $status;
    }
}
