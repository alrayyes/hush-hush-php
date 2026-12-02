#!/usr/bin/env sh
# Proves each image the scripts run is pinned once, in docker/<name>/Dockerfile
# where Dependabot's docker ecosystem reads it, and that the scripts take their
# reference from there instead of carrying a second copy.
set -eu

cd "$(dirname "$0")/.."

fail=0
for name in composer phpdoc vale ltex actionlint shellcheck gitleaks; do
  ref=$(./scripts/image.sh "$name")
  if ! printf '%s' "$ref" | grep -Eq '^[a-z0-9./_-]+:[A-Za-z0-9._-]+@sha256:[0-9a-f]{64}$'; then
    echo "test-image-pins: $name resolved to '$ref', not image:tag@sha256:digest" >&2
    fail=1
  fi
done

if grep -nE 'sha256:[0-9a-f]{64}|jdkato/vale:' scripts/composer.sh scripts/docs.sh scripts/lint-vale.sh scripts/vale.sh scripts/lint-ltex.sh >&2; then
  echo "test-image-pins: a script carries its own pin" >&2
  fail=1
fi

if grep -rnE 'tools:.*composer:[0-9]' .github/workflows >&2; then
  echo "test-image-pins: a workflow hard-codes Composer's version" >&2
  fail=1
fi

# Without its directory listed here, nothing bumps the pin.
for name in composer phpdoc vale ltex actionlint shellcheck gitleaks; do
  if ! grep -qE "^ +- /docker/$name$" .github/dependabot.yml; then
    echo "test-image-pins: .github/dependabot.yml doesn't watch docker/$name" >&2
    fail=1
  fi
done

exit "$fail"
