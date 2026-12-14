<?php

declare(strict_types=1);

namespace HushHush\Tests\Unit;

use HushHush\Client;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * hush-hush has required a credential on `GET /objects/{slug}` since consumer
 * read tokens (ADR 24), and on the audit-log query. The docs said the opposite:
 * get and the audit log needed none (issue #392). These tests read the shipped
 * docs and docblocks so they cannot drift back.
 *
 * @internal
 */
final class DocsCredentialRequirementTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    #[Test]
    public function readmeQuickstartSaysGetNeedsACredential(): void
    {
        $readme = self::read('README.md');

        self::assertStringNotContainsString('Get needs no credential', $readme);
        self::assertStringContainsString('consumer read token', $readme);
        self::assertStringNotContainsString('used-by works without one', $readme);
    }

    #[Test]
    public function getObjectDocblockNamesTheCredential(): void
    {
        $docblock = self::docblock('getObject');

        self::assertStringNotContainsString('Needs no credential', $docblock);
        self::assertStringContainsString('consumer read token', $docblock);
    }

    #[Test]
    public function constructorDocblockDoesNotOfferGetWithoutACredential(): void
    {
        $docblock = self::docblock('__construct');

        self::assertStringNotContainsString('Read paths (get, used-by, audit-log query) need', $docblock);
        self::assertStringNotContainsString('Used-by works without one', $docblock);
        self::assertStringContainsString('health works without one', $docblock);
        self::assertStringContainsString('consumer read token', $docblock);
    }

    #[Test]
    public function usedByDocblockSaysItNeedsACredential(): void
    {
        $docblock = self::docblock('getObjectUsedBy');

        self::assertStringNotContainsString('Needs no credential', $docblock);
        self::assertStringContainsString('Requires a credential', $docblock);
    }

    #[Test]
    public function auditLogDocblockSaysItNeedsACredential(): void
    {
        $docblock = self::docblock('queryAuditLog');

        self::assertStringNotContainsString('Needs no credential', $docblock);
        self::assertStringContainsString('Requires a credential', $docblock);
    }

    #[Test]
    public function specDoesNotSayUsedByWorksWithoutACredential(): void
    {
        $spec = self::read('openspec/specs/sdk-php/spec.md');

        self::assertStringNotContainsString('Used-by works without a credential', $spec);
    }

    #[Test]
    public function healthStillWorksWithoutACredential(): void
    {
        self::assertStringContainsString('Needs no credential', self::docblock('health'));
    }

    #[Test]
    public function openspecDoesNotSayAnUnauthenticatedGetSucceeds(): void
    {
        $spec = self::read('openspec/specs/sdk-php/spec.md');

        self::assertStringNotContainsString('Unauthenticated read succeeds without a credential', $spec);
        self::assertStringNotContainsString('hush-hush requires a bearer token only on write paths', $spec);
        self::assertStringContainsString('consumer read token', $spec);
    }

    private static function read(string $relativePath): string
    {
        $path = self::ROOT . '/' . $relativePath;
        $contents = file_get_contents($path);
        self::assertIsString($contents, $path . ' must be readable');

        return $contents;
    }

    private static function docblock(string $method): string
    {
        $docblock = (new \ReflectionMethod(Client::class, $method))->getDocComment();
        self::assertIsString($docblock, $method . ' must have a docblock');

        return $docblock;
    }
}
