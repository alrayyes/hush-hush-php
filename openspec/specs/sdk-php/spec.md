## Purpose

Defines the observable client behavior third-party integrators depend on when calling hush-hush from PHP: how a client is constructed, what typed operations it exposes, and how it surfaces errors, retries, and pagination.

## ADDED Requirements

### Requirement: Client construction
The SDK SHALL provide a constructor that accepts a base URL, an optional bearer credential (falling back to the `HUSH_HUSH_API_KEY` environment variable when not supplied), a request timeout, and a maximum retry count.

#### Scenario: Credential from environment
- **WHEN** a caller constructs a client without an explicit credential and `HUSH_HUSH_API_KEY` is set in the environment
- **THEN** the client uses that environment value as its bearer credential

#### Scenario: Explicit credential overrides environment
- **WHEN** a caller constructs a client with an explicit credential and `HUSH_HUSH_API_KEY` is also set
- **THEN** the client uses the explicit credential

### Requirement: Typed resource operations
The SDK SHALL expose typed methods for creating, retrieving, updating, and deleting a sealed object, for querying which consumers depend on an object, and for querying the audit log, rather than requiring callers to construct raw HTTP requests.

#### Scenario: Typed create call
- **WHEN** a caller invokes the create method with a valid typed request object
- **THEN** the SDK sends the corresponding HTTP request and returns a typed response object on success

#### Scenario: Get returns the raw sealed value
- **WHEN** a caller invokes the get method for an existing object
- **THEN** the SDK returns the object's ciphertext exactly as the server sent it (`application/octet-stream`), not a JSON-decoded value

#### Scenario: Get requires a credential
- **WHEN** a caller invokes the get method on a client constructed without a credential
- **THEN** the call fails with the server's 401, since hush-hush requires a write token, a session, or a consumer read token for a consumer in the object's `used_by`

#### Scenario: Used-by needs a credential
- **WHEN** a caller invokes the used-by method on a client constructed without a credential
- **THEN** the call fails with the server's 401, since hush-hush requires a write token, a session, or a consumer read token for a consumer in the object's `used_by`

### Requirement: Audit log query
The SDK SHALL expose a typed method for querying the audit log with optional `object_id`/`caller`/`actor`/`from`/`to` filters and `limit`/`cursor`/`after`/`before`/`sort`/`order` paging options. One call SHALL return one page as a single typed array, 50 entries unless `limit` says otherwise. The method SHALL use the same credential as a write, since hush-hush requires one on that path. The SDK SHALL NOT offer an `Iterator` that follows pages.

#### Scenario: Query sends the credential
- **WHEN** a caller invokes the audit-log query method on a client constructed with a credential
- **THEN** the request carries it as `Authorization: Bearer <credential>`

#### Scenario: Query without a credential
- **WHEN** a caller invokes the audit-log query method on a client constructed without a credential
- **THEN** the SDK throws its typed exception with the server's 401, as for a write without a credential

#### Scenario: Query with filters
- **WHEN** a caller invokes the audit-log query method with one or more filters set
- **THEN** the SDK sends them as query parameters and returns the matching entries, oldest first, as returned by the server

#### Scenario: Reading past the first page
- **WHEN** more entries match than one page holds, and the caller repeats the query with `cursor` set to the last entry's id
- **THEN** the SDK sends the cursor and returns the entries that follow, so every entry can be reached

### Requirement: Typed error mapping
The SDK SHALL map any non-2xx HTTP response to a typed exception carrying the HTTP status code, the parsed error response body, and a request ID when the response provides one — never a bare string or the raw HTTP response.

#### Scenario: Server returns a 4xx validation error
- **WHEN** the server responds with a non-2xx, non-retryable status
- **THEN** the SDK throws a typed exception containing that status and the parsed error body, without retrying

### Requirement: Retry behavior
The SDK SHALL retry a request only on network failure or an HTTP 5xx/429 response, using exponential backoff with jitter, and SHALL honor a `Retry-After` response header ahead of its own backoff schedule when present. The SDK SHALL NOT retry any other 4xx response.

#### Scenario: Transient server error is retried
- **WHEN** a request receives a 503 response and retries remain
- **THEN** the SDK retries the request after a backoff delay

#### Scenario: Retry-After takes priority
- **WHEN** a 429 response includes a `Retry-After` header
- **THEN** the SDK waits at least that long before retrying, in preference to its own computed backoff delay

#### Scenario: Non-retryable client error is not retried
- **WHEN** a request receives a 400 response
- **THEN** the SDK throws the typed exception immediately without retrying

### Requirement: Spec-version traceability
The SDK SHALL make the exact hush-hush spec commit it was generated from discoverable from within the repository, so a maintainer can determine which version of the API contract a given release matches.

#### Scenario: Spec commit is recorded in-repo
- **WHEN** a maintainer inspects a released version of the SDK
- **THEN** the exact spec commit it was generated from is discoverable from the repository itself, not only from a commit message
