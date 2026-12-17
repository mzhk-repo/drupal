#!/usr/bin/env bash
# Category 1a: read-only checks, no secret access or SOPS.
set -euo pipefail

cd "$(dirname "$0")/.."

usage() {
    printf 'Usage: %s config | %s seo BASE_URL (NEWS_URL required)\n' "${0##*/}" "${0##*/}" >&2
}

if [[ $# -eq 0 ]] || [[ "$1" == config && $# -ne 1 ]] || [[ "$1" == seo && $# -ne 2 ]]; then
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
    seo)
        base=${2%/}
        public=${STAGING_URL:-$base}
        public=${public%/}
        news=${NEWS_URL:-}
        seo_fail() { printf 'SEO smoke failed: %s\n' "$1" >&2; exit 1; }
        if [[ ! "$base" =~ ^https?://[[:alnum:].-]+(:[0-9]+)?$ || ! "$public" =~ ^https://[[:alnum:].-]+(:[0-9]+)?$ ]]; then
            seo_fail 'Use an HTTP(S) ingress origin and an HTTPS public origin (STAGING_URL if different).'
        fi
        if [[ "$news" != "$public/"* || "$news" == "$public/" || "$news" =~ [[:space:]?#] ]]; then
            seo_fail 'Set NEWS_URL to an agreed published news URL on the public origin, without query or fragment.'
        fi
        for tool in curl jq docker; do
            command -v "$tool" >/dev/null || seo_fail "Required tool not found: $tool."
        done
        containers=$(docker ps --filter label=com.docker.swarm.service.name=drupal_php --format '{{.ID}}') || seo_fail 'Cannot find PHP container.'
        [[ "$containers" =~ ^[[:xdigit:]]+$ ]] || seo_fail 'Exactly one local running drupal_php container is required.'
        tmp=$(mktemp -d) || seo_fail 'Cannot create temporary directory.'
        trap 'rm -rf -- "$tmp"' EXIT

        # Parse HTML/XML with the existing Drupal PHP DOM extension, not regex.
        # shellcheck disable=SC2016
        parser='
            libxml_use_internal_errors(true);
            try {
                $raw = stream_get_contents(STDIN);
                $dom = new DOMDocument();
                if ($raw === false || $raw === "") { exit(1); }
                if ($argv[1] === "html") {
                    if (!$dom->loadHTML($raw, LIBXML_NONET)) { exit(1); }
                    $xpath = new DOMXPath($dom);
                    $out = ["canonical" => [], "robots" => [], "og" => (object) [], "dc" => [], "jsonld" => []];
                    foreach ($xpath->query("//head/link") as $link) {
                        if (strtolower(trim($link->getAttribute("rel"))) === "canonical") {
                            $out["canonical"][] = trim($link->getAttribute("href"));
                        }
                    }
                    foreach ($xpath->query("//head/meta") as $meta) {
                        $name = strtolower($meta->getAttribute("name"));
                        $property = strtolower($meta->getAttribute("property"));
                        $value = trim($meta->getAttribute("content"));
                        if ($name === "robots") { $out["robots"][] = $value; }
                        if (str_starts_with($name, "dc.")) { $out["dc"][] = $value; }
                        if (str_starts_with($property, "og:")) { $out["og"]->{$property} = $value; }
                    }
                    foreach ($xpath->query("//script") as $script) {
                        if (strtolower(trim($script->getAttribute("type"))) === "application/ld+json") {
                            $out["jsonld"][] = $script->textContent;
                        }
                    }
                } else {
                    if (stripos($raw, "<!DOCTYPE") !== false || !$dom->loadXML($raw, LIBXML_NONET)) { exit(1); }
                    $root = $dom->documentElement;
                    if ($root->namespaceURI !== "http://www.sitemaps.org/schemas/sitemap/0.9") { exit(1); }
                    $xpath = new DOMXPath($dom);
                    $xpath->registerNamespace("s", $root->namespaceURI);
                    $xpath->registerNamespace("x", "http://www.w3.org/1999/xhtml");
                    $out = ["kind" => $root->localName, "entries" => [], "children" => []];
                    if ($root->localName === "sitemapindex") {
                        foreach ($xpath->query("/s:sitemapindex/s:sitemap") as $item) {
                            if ($xpath->query("s:loc", $item)->length !== 1) { exit(1); }
                            $out["children"][] = trim($xpath->evaluate("string(s:loc)", $item));
                        }
                    } elseif ($root->localName === "urlset") {
                        foreach ($xpath->query("/s:urlset/s:url") as $item) {
                            if ($xpath->query("s:loc", $item)->length !== 1) { exit(1); }
                            $entry = ["loc" => trim($xpath->evaluate("string(s:loc)", $item)), "alt" => []];
                            foreach ($xpath->query("x:link", $item) as $link) {
                                if ($link->getAttribute("rel") === "alternate") {
                                    $entry["alt"][] = ["lang" => $link->getAttribute("hreflang"), "href" => $link->getAttribute("href")];
                                }
                            }
                            $out["entries"][] = $entry;
                        }
                    } else { exit(1); }
                }
                echo json_encode($out, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            } catch (Throwable) { exit(1); }
        '
        seo_fetch() {
            local url=$1 kind=$2 status
            [[ "$url" == "$public/"* && ! "$url" =~ [[:space:]#] ]] || seo_fail 'Unexpected URL outside the public origin.'
            status=$(curl --disable --silent --show-error --fail --max-time 30 --max-filesize 52428800 \
                --proto '=http,https' --header "Host: ${public#https://}" --output "$tmp/body" \
                --write-out '%{http_code}' -- "$base${url#"$public"}") || seo_fail "HTTP request failed ($kind)."
            [[ "$status" == 200 ]] || seo_fail "Expected HTTP 200 ($kind)."
            docker exec -i "$containers" php -d display_errors=0 -d log_errors=0 -r "$parser" "$kind" \
                < "$tmp/body" > "$tmp/parsed" || seo_fail "Unable to parse response ($kind)."
        }
        seo_page() {
            local url=$1 schema=$2 is_news=$3
            seo_fetch "$url" html
            jq -e --arg url "$url" --arg schema "$schema" --argjson news "$is_news" '
                (.canonical | length == 1) and
                (if $news then .canonical[0] == $url else
                    (.canonical[0] == $url or .canonical[0] == ($url | rtrimstr("/"))) end) and
                (.robots | length == 1 and all(.[]; length > 0)) and
                ([.og["og:title"], .og["og:type"]] | all(.[]; type == "string" and length > 0)) and
                (if $news then true else (.og["og:description"] | type == "string" and length > 0) end) and
                .og["og:url"] == .canonical[0] and
                (if $news then (.dc | any(.[]; length > 0)) else true end) and
                (.jsonld | map(fromjson) | length > 0 and all(.[]; type == "object" or type == "array") and
                    any(.. | objects | .["@type"]?; . == $schema or (type == "array" and index($schema) != null)))
            ' "$tmp/parsed" >/dev/null 2>&1 || seo_fail "Missing/invalid canonical, robots, OG, DC or JSON-LD ($schema)."
        }
        seo_page "$public/" CollegeOrUniversity false
        seo_page "$news" NewsArticle true

        found_news=false
        found_pair=false
        seo_urlset() {
            jq -e --arg origin "$public/" '
                def same_origin: type == "string" and startswith($origin) and (test("[[:space:]#]") | not);
                .kind == "urlset" and (.entries | length > 0 and all(.[];
                    (.loc | same_origin) and (.alt | all(.[]; (.lang | length > 0) and (.href | same_origin)))))
            ' "$tmp/parsed" >/dev/null 2>&1 || seo_fail 'Invalid sitemap URL set or non-public-origin link.'
            if jq -e --arg news "$news" 'any(.entries[]; .loc == $news)' "$tmp/parsed" >/dev/null; then found_news=true; fi
            if jq -e 'any(.entries[]; .loc as $loc | .alt as $alt |
                any($alt[]; .lang == "uk" and .href == $loc) and
                    any($alt[]; .lang == "en" and .href != $loc) or
                any($alt[]; .lang == "en" and .href == $loc) and
                    any($alt[]; .lang == "uk" and .href != $loc))' "$tmp/parsed" >/dev/null; then found_pair=true; fi
        }
        seo_fetch "$public/sitemap.xml" xml
        if jq -e '.kind == "sitemapindex"' "$tmp/parsed" >/dev/null; then
            children=$(jq -er --arg origin "$public/" '.children | select(length > 0 and all(.[]; type == "string" and startswith($origin) and (test("[[:space:]#]") | not))) | .[]' "$tmp/parsed") || seo_fail 'Empty or invalid sitemap index.'
            while IFS= read -r child; do
                seo_fetch "$child" xml
                seo_urlset
            done <<< "$children"
        else
            seo_urlset
        fi
        [[ "$found_news" == true && "$found_pair" == true ]] || seo_fail 'Sitemap lacks the published news or a UK/EN alternate pair.'
        echo 'SEO smoke passed: homepage/news metadata and sitemap URL set(s).'
        ;;
    *)
        usage
        exit 2
        ;;
esac
