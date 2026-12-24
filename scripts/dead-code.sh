#!/usr/bin/env bash
# Report only: lists dead code and never fails on a finding. A run that didn't
# analyse still fails. PHPSTAN overrides the binary, for the test.
set -euo pipefail
cd "$(dirname "$0")/.."

report=$(mktemp)
trap 'rm -f "$report"' EXIT

"${PHPSTAN:-vendor/bin/phpstan}" analyse -c phpstan-dead-code.neon \
  --memory-limit=512M --no-progress --error-format=json >"$report" || true

# PHP, not jq: the Composer image the hooks run in has no jq.
php -r '
$report = json_decode((string) file_get_contents($argv[1]), true);
if (($report["totals"]["errors"] ?? null) !== 0) {
    fwrite(STDERR, file_get_contents($argv[1]) . "\ndead-code: PHPStan did not finish the analysis\n");
    exit(1);
}
foreach ($report["files"] ?: [] as $file => $details) {
    foreach ($details["messages"] as $message) {
        if (str_starts_with($message["identifier"] ?? "", "shipmonk.")) {
            echo "$file:{$message["line"]} {$message["message"]}\n";
        }
    }
}
' "$report"
