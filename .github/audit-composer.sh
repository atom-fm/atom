#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
shopt -s nullglob
failed=()

# Include distribution locks alongside the development projects.
for file in {packages,apps}/*/composer.json {packages,apps}/*/composer.dist.lock; do
    manifest=${file%.*}.json
    lock=${file%.*}.lock

    if [[ ! -f "$lock" ]] && php -r '
        $project = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
        exit(empty($project["require"]) && empty($project["require-dev"]) ? 0 : 1);
    ' "$manifest"; then
        echo "$manifest has no dependencies"
        continue
    fi

    echo "::group::$lock"
    if ! COMPOSER="${manifest##*/}" composer --working-dir="${manifest%/*}" audit \
        --locked --no-plugins --no-interaction --abandoned=report --format=plain; then
        failed+=("$lock")
    fi
    echo "::endgroup::"
done

if (( ${#failed[@]} )); then
    printf 'Composer audit failed for %s\n' "${failed[@]}"
    exit 1
fi
