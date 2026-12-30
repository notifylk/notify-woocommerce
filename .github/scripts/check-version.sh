#!/usr/bin/env bash
# Checks that the plugin header and readme agree on the version.
# With an argument, also checks that it is the version being released.
set -euo pipefail

header="$(sed -nE 's/^ \* Version: +([^ ]+) *$/\1/p' notifylk-woocommerce.php)"
stable="$(sed -nE 's/^Stable tag: *([^ ]+) *$/\1/p' readme.txt)"
echo "Plugin header: $header, Stable tag: $stable${1:+, release tag: $1}"

if [ -z "$header" ] || [ "$header" != "$stable" ] || { [ $# -gt 0 ] && [ "$1" != "$header" ]; }; then
    echo "::error::Versions do not match."
    exit 1
fi
if ! grep -qxF "= $header =" readme.txt; then
    echo "::error::readme.txt has no changelog entry for $header."
    exit 1
fi
