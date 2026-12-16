<?php

declare(strict_types=1);

namespace HushHush;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use HushHush\Exception\ApiException;
use HushHush\Generated\Api\AuditLogApi;
use HushHush\Generated\Api\HealthApi;
use HushHush\Generated\Api\ObjectsApi;
use HushHush\Generated\ApiException as GeneratedApiException;
use HushHush\Generated\Configuration;
use HushHush\Generated\Model\AuditLogEntry;
use HushHush\Generated\Model\CreateObjectRequest;
use HushHush\Generated\Model\Error;
use HushHush\Generated\Model\Health;
use HushHush\Generated\Model\ObjectMetadata;
use HushHush\Generated\Model\UpdateObjectRequest;
use HushHush\Generated\Model\UsedBy;

/**
 * A typed, synchronous client for hush-hush, a standalone secrets object store.
 *
 * @see https://github.com/alrayyes/hush-hush
 */
final readonly class Client
{
    private const API_KEY_ENV_VAR = 'HUSH_HUSH_API_KEY';
    private const DEFAULT_TIMEOUT = 30.0;
    private const DEFAULT_MAX_RETRIES = 3;

    private ObjectsApi $objectsApi;
    private HealthApi $healthApi;
    private AuditLogApi $auditLogApi;

    /**
     * @param string               $baseUrl    hush-hush's base URL, e.g. `https://hush-hush.example.com`.
     * @param null|string          $apiKey     Bearer credential: a write token for create/update/delete and
     *                                         the audit log; get also takes a consumer read token. Falls back
     *                                         to the `HUSH_HUSH_API_KEY` environment variable when not
     *                                         supplied. Only health works without one.
     * @param float                $timeout    per-request timeout, in seconds
     * @param int                  $maxRetries maximum retry attempts for network failures and 5xx/429 responses
     * @param null|ClientInterface $httpClient Override for the underlying HTTP client, mainly for tests.
     *                                         When given, `$timeout` and `$maxRetries` are ignored — the
     *                                         caller owns retry/timeout configuration on the client it passes in.
     */
    public function __construct(
        string $baseUrl,
        ?string $apiKey = null,
        float $timeout = self::DEFAULT_TIMEOUT,
        int $maxRetries = self::DEFAULT_MAX_RETRIES,
        ?ClientInterface $httpClient = null,
    ) {
        $configuration = new Configuration();
        $configuration->setHost(rtrim($baseUrl, '/'));

        $resolvedKey = $apiKey ?? (getenv(self::API_KEY_ENV_VAR) ?: null);
        if (null !== $resolvedKey && '' !== $resolvedKey) {
            $configuration->setAccessToken($resolvedKey);
        }

        $client = $httpClient ?? self::buildHttpClient($timeout, $maxRetries);

        $this->objectsApi = new ObjectsApi($client, $configuration);
        $this->healthApi = new HealthApi($client, $configuration);
        $this->auditLogApi = new AuditLogApi($client, $configuration);
    }

    /** Answers whether the server process is up. Needs no credential. */
    public function health(): Health
    {
        return $this->call(fn () => $this->healthApi->health());
    }

    /**
     * Stores an already-sealed value under a new object slug. Requires a credential.
     *
     * @param string        $slug   The new object's user-facing slug. Must match hush-hush's
     *                              slug pattern (lowercase alphanumeric, `-`/`_`). The object's
     *                              internal id is a separate, opaque value never exposed to or
     *                              accepted from a caller.
     * @param string        $value  The already-sealed (encrypted) value, as raw bytes. This SDK
     *                              never encrypts or decrypts anything.
     * @param null|string[] $usedBy Consumers (repos or hosts) recorded as depending on
     *                              this object. Set once, at creation; unaffected by later value updates.
     * @param null|string   $caller Recorded in the audit log as the calling program's
     *                              self-reported identity. Not verified by the server.
     *
     * @throws ApiException If the server responds with anything other than 201
     *                      (e.g. 409 if the slug already exists).
     */
    public function createObject(
        string $slug,
        string $value,
        ?array $usedBy = null,
        ?string $caller = null,
    ): ObjectMetadata {
        $request = new CreateObjectRequest([
            'slug' => $slug,
            'value' => base64_encode($value),
            'used_by' => $usedBy,
        ]);

        return $this->call(fn () => self::expectType(
            $this->objectsApi->createObject($request, $caller),
            ObjectMetadata::class,
        ));
    }

    /**
     * Fetches an object's sealed ciphertext exactly as stored — this SDK never
     * decrypts it, the same as the server. Needs `apiKey`: a write token, or a
     * consumer read token whose consumer is in the object's `used_by`.
     *
     * @param string      $slug   the object's slug
     * @param null|string $caller recorded in the audit log as the calling program's
     *                            self-reported identity
     *
     * @throws ApiException If the server responds with anything other than 200
     *                      (e.g. 401 without a credential, 404 if no object exists
     *                      under that slug).
     */
    public function getObject(string $slug, ?string $caller = null): string
    {
        return $this->call(function () use ($slug, $caller): string {
            $file = self::expectType($this->objectsApi->getObject($slug, $caller), \SplFileObject::class);
            $contents = file_get_contents($file->getPathname());
            unlink($file->getPathname());

            return false === $contents ? '' : $contents;
        });
    }

    /**
     * Replaces the stored ciphertext for an existing object. The object's slug and
     * used-by metadata are unchanged. Requires a credential.
     *
     * @param string      $slug   the existing object's slug
     * @param string      $value  the new already-sealed (encrypted) value, as raw bytes
     * @param null|string $caller recorded in the audit log as the calling program's
     *                            self-reported identity
     *
     * @throws ApiException If the server responds with anything other than 200
     *                      (e.g. 401 or 404).
     */
    public function updateObject(string $slug, string $value, ?string $caller = null): ObjectMetadata
    {
        $request = new UpdateObjectRequest(['value' => base64_encode($value)]);

        return $this->call(fn () => self::expectType(
            $this->objectsApi->updateObject($slug, $request, $caller),
            ObjectMetadata::class,
        ));
    }

    /**
     * Permanently removes an object. A subsequent fetch by this slug returns 404.
     * Requires a credential.
     *
     * @param string      $slug   the object's slug
     * @param null|string $caller recorded in the audit log as the calling program's
     *                            self-reported identity
     *
     * @throws ApiException If the server responds with anything other than 204
     *                      (e.g. 401 or 404).
     */
    public function deleteObject(string $slug, ?string $caller = null): void
    {
        $this->call(function () use ($slug, $caller): null {
            $this->objectsApi->deleteObject($slug, $caller);

            return null;
        });
    }

    /**
     * Returns the recorded list of consumers for an object — the "what depends on
     * this" mapping set at creation. Requires a credential: an API key, or a
     * consumer read token.
     *
     * @param string $slug the object's slug
     *
     * @throws ApiException If the server responds with anything other than 200
     *                      (e.g. 404).
     */
    public function getObjectUsedBy(string $slug): UsedBy
    {
        return $this->call(fn () => self::expectType($this->objectsApi->getObjectUsedBy($slug), UsedBy::class));
    }

    /**
     * Queries the audit log — every create, read, update, and delete call is
     * recorded here. Requires a credential: a write token, since a consumer read
     * token is refused. Filters combine with AND when more than one is given.
     *
     * One call returns one page, not the whole log: 50 entries unless `limit`
     * says otherwise, 500 at most, oldest first unless `sort` or `order` say
     * otherwise. To read on, repeat the call with `cursor` set to the last
     * entry's id and everything else unchanged. A page shorter than `limit` is
     * the last one.
     *
     * @param array{
     *     objectId?: string, caller?: string, actor?: string, from?: string, to?: string,
     *     action?: list<string>, notAction?: list<string>,
     *     limit?: int, cursor?: int, after?: int, before?: int,
     *     sort?: 'action'|'actor'|'object_id', order?: 'asc'|'desc'
     * } $filter
     *     Optional filters and paging. `objectId` restricts to entries for that
     *     object id; `caller` to entries recorded with that caller identity;
     *     `actor` to entries authenticated by that verified actor (never
     *     self-reported, unlike `caller`); `from`/`to` (ISO-8601 timestamps)
     *     bound the timestamp range. `limit` is the page size. `cursor` returns
     *     what follows that entry in the chosen order. `after`/`before` bound
     *     the entry ids; they do not follow `sort`, so page with `cursor`.
     *     `sort` orders the whole log by a column, `order` gives the direction.
     *     `action` keeps entries with any of those actions and `notAction`
     *     drops them (`['read']` is everything except reads), sent repeated. With
     *     both, an entry must match `action` and not `notAction`, so naming one
     *     action in both gives an empty page, not an error.
     *
     * @return AuditLogEntry[] one page of matching entries
     *
     * @throws ApiException If the server responds with anything other than 200
     *                      (e.g. 401 without a credential).
     * @throws \InvalidArgumentException If `limit`, `cursor`, `after` or `before`
     *                                   is out of range. No request is sent.
     */
    public function queryAuditLog(array $filter = []): array
    {
        return $this->call(function () use ($filter): array {
            $result = $this->auditLogApi->queryAuditLog(
                $filter['objectId'] ?? null,
                $filter['caller'] ?? null,
                $filter['actor'] ?? null,
                self::actions($filter['action'] ?? null),
                self::actions($filter['notAction'] ?? null),
                // Iso8601DateTime, not \DateTime — see its docblock for why a
                // plain \DateTime crashes ObjectSerializer here.
                isset($filter['from']) ? new Iso8601DateTime($filter['from']) : null,
                isset($filter['to']) ? new Iso8601DateTime($filter['to']) : null,
                $filter['after'] ?? null,
                $filter['before'] ?? null,
                $filter['sort'] ?? null,
                $filter['order'] ?? 'asc',
                $filter['cursor'] ?? null,
                $filter['limit'] ?? 50,
            );

            if ($result instanceof Error) {
                throw new ApiException(400, (string) json_encode(['error' => $result->getError()]), null);
            }

            return $result;
        });
    }

    /**
     * @param null|list<string> $names
     *
     * @return null|list<AuditActionValue> null when there is nothing to send
     */
    private static function actions(?array $names): ?array
    {
        if (null === $names || [] === $names) {
            return null;
        }

        return array_map(static fn (string $name): AuditActionValue => new AuditActionValue($name), $names);
    }

    /**
     * @template T
     *
     * @param callable(): T $fn
     *
     * @return T
     */
    private function call(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (GeneratedApiException $e) {
            throw ApiException::fromGenerated($e);
        }
    }

    /**
     * Generated methods declare a return type spanning every documented status
     * code's model, since the generator has no way to know a 2xx-only shape at
     * codegen time — a spec-conforming server only ever produces the success
     * type here, since every non-2xx status routes through {@see GeneratedApiException}
     * instead (Guzzle's default `http_errors` behavior). This just makes that
     * guarantee explicit for the type checker and callers alike.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function expectType(mixed $value, string $class): object
    {
        if (!$value instanceof $class) {
            $actual = get_debug_type($value);

            throw new \UnexpectedValueException("hush-hush: expected {$class}, got {$actual}");
        }

        return $value;
    }

    private static function buildHttpClient(float $timeout, int $maxRetries): GuzzleClient
    {
        $handlerStack = HandlerStack::create();
        $handlerStack->push(Middleware::retry(
            RetryPolicy::decider($maxRetries),
            RetryPolicy::delay(),
        ));

        return new GuzzleClient([
            'handler' => $handlerStack,
            'timeout' => $timeout,
        ]);
    }
}
