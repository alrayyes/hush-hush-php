#!/usr/bin/env sh
# The pinned Composer image has no ffi extension, which pact-php requires, so
# scripts/composer.sh has to waive it for the documented `install`, and only
# that platform requirement, and only there. Docker is stubbed: this checks the
# arguments Composer would get.
set -eu

cd "$(dirname "$0")/.."

stubs=$(mktemp -d)
trap 'rm -rf "$stubs"' EXIT
# shellcheck disable=SC2016 # the stub expands these, not this script
printf '#!/bin/sh\nfor a in "$@"; do printf "%%s\\n" "$a"; done\n' >"$stubs/docker"
chmod +x "$stubs/docker"

# What follows the image reference is what Composer receives.
composer_args() {
  PATH="$stubs:$PATH" ./scripts/composer.sh "$@" | sed '1,/@sha256:/d' | tr '\n' ' '
}

fail=0
expect() {
  want="$1"
  shift
  got=$(composer_args "$@")
  if [ "$got" != "$want " ]; then
    echo "test-composer-sh: '$*' reached Composer as '$got', want '$want'" >&2
    fail=1
  fi
}

expect "install --ignore-platform-req=ext-ffi" install
expect "install --no-progress --ignore-platform-req=ext-ffi" install --no-progress
expect "audit" audit
expect "exec -- phpcs" exec -- phpcs

exit "$fail"
