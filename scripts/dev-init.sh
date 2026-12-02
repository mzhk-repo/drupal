#!/usr/bin/env bash
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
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
if [[ ! -e .env ]]; then
    (set -o noclobber; printf 'LOCAL_UID=%s\nLOCAL_GID=%s\n' "$(id -u)" "$(id -g)" > .env) || exit 1
fi
