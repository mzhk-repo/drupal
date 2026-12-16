#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

usage() {
    printf 'Usage: %s config\n' "${0##*/}" >&2
}

if [[ $# -ne 1 ]]; then
    usage
    exit 2
fi

case "$1" in
    config)
        if ! containers=$(docker ps --filter label=com.docker.swarm.service.name=drupal_php --format '{{.ID}}'); then
            echo 'Config smoke failed: unable to find the Drupal PHP container.' >&2
            exit 1
        fi
        if [[ ! "$containers" =~ ^[[:xdigit:]]+$ ]]; then
            echo 'Config smoke failed: exactly one local running drupal_php container is required.' >&2
            exit 1
        fi
        if ! image_hash=$(docker exec "$containers" sh -c 'cd /var/www/html/config/sync && sha256sum ./*.yml | sort' | sha256sum); then
            echo 'Config smoke failed: unable to inspect the container configuration export.' >&2
            exit 1
        fi
        if ! local_hash=$(cd config/sync && sha256sum ./*.yml | sort | sha256sum); then
            echo 'Config smoke failed: unable to inspect the repository configuration export.' >&2
            exit 1
        fi
        if [[ "$image_hash" != "$local_hash" ]]; then
            echo 'Config smoke failed: container and repository configuration exports differ.' >&2
            exit 1
        fi
        if ! differences=$(docker exec "$containers" vendor/bin/drush config:status --format=list); then
            echo 'Config smoke failed: unable to read active Drupal configuration status.' >&2
            exit 1
        fi
        if [[ -n "$differences" ]]; then
            printf 'Config smoke failed: active configuration differs from config/sync:\n%s\n' "$differences" >&2
            exit 1
        fi

        if grep -nEi '^[[:space:]]*(client_secret|hash_salt):|^  password:' config/sync/*.yml | grep -vEi ':[[:space:]]*(null|~)[[:space:]]*(#.*)?$' >/dev/null; then
            echo 'Config smoke failed: a prohibited credential field is populated in config/sync.' >&2
            exit 1
        else
            status=$?
            if [[ $status -ne 1 ]]; then
                echo 'Config smoke failed: unable to scan config/sync for prohibited keys.' >&2
                exit 1
            fi
        fi
        echo 'Config smoke passed: active configuration matches config/sync and no prohibited keys were found.'
        ;;
    *)
        usage
        exit 2
        ;;
esac
