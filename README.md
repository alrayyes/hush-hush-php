# hush-hush-php

[![ci](https://github.com/alrayyes/hush-hush-php/actions/workflows/ci.yml/badge.svg)](https://github.com/alrayyes/hush-hush-php/actions/workflows/ci.yml)
[![Codecov](https://codecov.io/gh/alrayyes/hush-hush-php/graph/badge.svg)](https://codecov.io/gh/alrayyes/hush-hush-php)
[![Packagist](https://img.shields.io/packagist/v/alrayyes/hush-hush)](https://packagist.org/packages/alrayyes/hush-hush)
[![release](https://img.shields.io/github/v/release/alrayyes/hush-hush-php)](https://github.com/alrayyes/hush-hush-php/releases)
[![license](https://img.shields.io/github/license/alrayyes/hush-hush-php)](LICENSE)

The official PHP SDK for [hush-hush](https://github.com/alrayyes/hush-hush),
generated from its OpenAPI spec and kept in sync with it automatically.

## Install

```sh
composer require alrayyes/hush-hush
```

Requires PHP 8.2 or newer.

## Quickstart

```php
use HushHush\Client;

$client = new Client('https://hush-hush.example.com', 'your-api-key'); // or set HUSH_HUSH_API_KEY

// Create is a write operation — it needs the credential above.
$client->createObject('my-first-secret', 'already-sealed-ciphertext');

// Get needs a credential too: a write token, or a consumer read token whose
// consumer is in the object's used_by. The value stays sealed either way.
$value = $client->getObject('my-first-secret');
echo 'got ' . strlen($value) . " bytes of sealed ciphertext\n";

// The audit log records every read and write. Querying it needs the
// credential above (a write token, not a consumer read token). One call
// returns one page (50 entries by default, 500 at most), so read on with the
// last entry's id until a short page.
$filter = ['limit' => 500];
do {
    $page = $client->queryAuditLog($filter);
    foreach ($page as $entry) {
        echo $entry->getAction() . ' ' . $entry->getObjectId() . ' ' . $entry->getTimestamp()->format(DATE_ATOM) . "\n";
        $filter['cursor'] = $entry->getId();
    }
} while (count($page) === $filter['limit']);
```

`queryAuditLog` also takes `after`, `before`, `sort` (`object_id`, `action` or
`actor`) and `order` (`asc` or `desc`).

`action` and `notAction` take lists of actions to keep or drop, so
`['notAction' => ['read']]` is everything except reads.

The API key is required for write operations (create/update/delete), get,
used-by and the audit log; only health works without one. A consumer read
token also works for get and used-by. A per-call `$caller`
argument, accepted by create/get/update/delete, is optional. See the
[full API reference](https://alrayyes.github.io/hush-hush-php/) for
everything else. The latest green run's test and coverage reports are at
<https://apis.ryankes.eu/hush-hush-php/reports/>.

## Versioning

This SDK's version tracks hush-hush's OpenAPI spec, not this repo's own
commit history — see [CONTRIBUTING.md](CONTRIBUTING.md) for how a spec
change becomes a release.

## License

[MIT](LICENSE)
