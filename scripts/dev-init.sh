#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
if [[ ! -e .env ]]; then
    (set -o noclobber; printf 'LOCAL_UID=%s\nLOCAL_GID=%s\n' "$(id -u)" "$(id -g)" > .env) || exit 1
fi
values=$(docker compose config --environment | awk -F= '$1 == "LOCAL_UID" || $1 == "LOCAL_GID" {print $1 "=" $2}')
uid=$(printf '%s\n' "$values" | sed -n 's/^LOCAL_UID=//p')
gid=$(printf '%s\n' "$values" | sed -n 's/^LOCAL_GID=//p')
if [[ ! "$uid" =~ ^[0-9]+$ || ! "$gid" =~ ^[0-9]+$ || "$uid" != "$(id -u)" || "$gid" != "$(id -g)" ]]; then
    echo 'LOCAL_UID and LOCAL_GID must match the current user; check .env and the environment.' >&2
    exit 1
fi
mkdir -p .secrets data/{mariadb,public,private,run}
chmod 700 .secrets
chmod 755 data/public
for name in mariadb_root_password drupal_db_password drupal_db_backup_password drupal_hash_salt; do
    file=".secrets/$name"
    if [[ ! -e "$file" ]]; then
        (set -o noclobber; openssl rand -hex 32 > "$file") || { echo "Failed to create $file" >&2; exit 1; }
    fi
    [[ -f "$file" && -s "$file" && ! -L "$file" ]] || { echo "Invalid secret file: $file" >&2; exit 1; }
    chmod 600 "$file"
done
