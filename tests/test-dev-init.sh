#!/usr/bin/env bash
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/scripts"
cp "$root/scripts/dev-init.sh" "$tmp/scripts/"
cp "$root/docker-compose.yml" "$tmp/"
cd "$tmp"
check_invalid() {
    if env -u LOCAL_UID -u LOCAL_GID ./scripts/dev-init.sh >/dev/null 2>&1; then
        echo 'Invalid UID/GID accepted' >&2
        exit 1
    fi
}
printf 'LOCAL_UID=\nLOCAL_GID=\n' > .env
check_invalid
printf 'LOCAL_UID=abc\nLOCAL_GID=123\n' > .env
check_invalid
printf 'LOCAL_UID=%s\n' "$(id -u)" > .env
check_invalid
printf 'LOCAL_UID=%s\nLOCAL_GID=%s\n' "$(id -u)" "$(id -g)" > .env
env -u LOCAL_UID -u LOCAL_GID ./scripts/dev-init.sh
before=$(sha256sum .secrets/*)
env -u LOCAL_UID -u LOCAL_GID ./scripts/dev-init.sh
[[ "$before" == "$(sha256sum .secrets/*)" ]]
wrong_uid=$(( $(id -u) + 1 ))
if LOCAL_UID="$wrong_uid" ./scripts/dev-init.sh >/dev/null 2>&1; then
    echo 'Mismatched environment override accepted' >&2
    exit 1
fi
echo 'dev-init UID/GID validation and idempotency passed'
