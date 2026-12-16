#!/usr/bin/env bash
# Category 1a: read-only checks, no secret access or SOPS.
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

        # Hash all YAML collections, including language overrides. Check every
        # command in the remote shell; sort and aggregate on the host.
        # shellcheck disable=SC2016
        hash_files='cd "$1" || exit 1
files=$(find . -type f -name "*.yml") || exit 1
[ -n "$files" ] || exit 1
while IFS= read -r file; do
    sha256sum "$file" || exit 1
done <<EOF
$files
EOF'
        if ! image_hash=$(docker exec "$containers" sh -c "$hash_files" sh /var/www/html/config/sync | LC_ALL=C sort | sha256sum); then
            echo 'Config smoke failed: unable to inspect the container configuration export.' >&2
            exit 1
        fi
        if ! local_hash=$(sh -c "$hash_files" sh config/sync | LC_ALL=C sort | sha256sum); then
            echo 'Config smoke failed: unable to inspect the repository configuration export.' >&2
            exit 1
        fi
        if [[ "$image_hash" != "$local_hash" ]]; then
            echo 'Config smoke failed: container and repository configuration exports differ.' >&2
            exit 1
        fi
        if ! differences=$(docker exec "$containers" vendor/bin/drush config:status --format=list 2>/dev/null); then
            echo 'Config smoke failed: unable to read active Drupal configuration status.' >&2
            exit 1
        fi
        if [[ -n "$differences" ]]; then
            printf 'Config smoke failed: active configuration differs from config/sync:\n%s\n' "$differences" >&2
            exit 1
        fi

        # Use the existing Symfony YAML parser in the immutable PHP image.
        # Inspect exported configuration only; never print values or exceptions.
        # shellcheck disable=SC2016
        if docker exec "$containers" php -d display_errors=0 -d log_errors=0 -r '
            try {
                require "/var/www/html/vendor/autoload.php";
                $hasCredential = static function (mixed $data, string $filePath, array $path = []) use (&$hasCredential): bool {
                    if (!is_array($data)) {
                        return false;
                    }
                    foreach ($data as $key => $value) {
                        $keyPath = [...$path, $key];
                        // Webform excludes the password element plugin by its ID.
                        $isWebformElement = $filePath === "/var/www/html/config/sync/webform.settings.yml"
                            && $keyPath === ["element", "excluded_elements", "password"]
                            && $value === "password";
                        if (!$isWebformElement && in_array(strtolower((string) $key), ["client_secret", "password", "hash_salt"], true) && $value !== null) {
                            return true;
                        }
                        if ($hasCredential($value, $filePath, $keyPath)) {
                            return true;
                        }
                    }
                    return false;
                };
                $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                    "/var/www/html/config/sync", FilesystemIterator::SKIP_DOTS
                ));
                $count = 0;
                foreach ($files as $file) {
                    if (!$file->isFile() || $file->isLink() || $file->getExtension() !== "yml") {
                        continue;
                    }
                    ++$count;
                    $data = Symfony\Component\Yaml\Yaml::parseFile($file->getPathname(), Symfony\Component\Yaml\Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
                    if ($hasCredential($data, $file->getPathname())) {
                        exit(3);
                    }
                }
                exit($count > 0 ? 0 : 4);
            } catch (Throwable) {
                exit(4);
            }
        ' >/dev/null 2>&1; then
            echo 'Config smoke passed: active configuration matches config/sync and no populated prohibited keys were found.'
        else
            status=$?
            if [[ $status -eq 3 ]]; then
                echo 'Config smoke failed: a prohibited credential field is populated in config/sync.' >&2
            else
                echo 'Config smoke failed: unable to scan config/sync for prohibited keys.' >&2
            fi
            exit 1
        fi
        ;;
    *)
        usage
        exit 2
        ;;
esac
