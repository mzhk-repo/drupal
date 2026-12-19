#!/usr/bin/env bash
# Build-only helper; no deployment, registry writes or secret reads.
set -euo pipefail
usage() { echo "Usage: $0 {dev|acceptance|security|release} TAG [php|nginx|php-dev]" >&2; exit 2; }
[[ $# -ge 2 && $# -le 3 ]] || usage
profile=$1
tag=$2
[[ $tag =~ ^[a-zA-Z0-9_][a-zA-Z0-9_.-]{0,127}$ ]] || usage
case "$profile" in
  dev) targets=("${3:-php-dev}"); bake_target=${targets[0]};;
  acceptance|release) [[ $# == 2 ]] || usage; targets=(php nginx); bake_target=runtime;;
  security) [[ $# == 2 ]] || usage; targets=(php nginx php-dev); bake_target=security;;
  *) usage;;
esac
case "${targets[0]}" in php|nginx|php-dev) ;; *) usage;; esac
cd "$(git rev-parse --show-toplevel)"
sha=$(git rev-parse HEAD)
if [[ -n $(git status --porcelain) ]]; then
  echo "Build requires a clean checkout" >&2
  exit 1
fi
docker context show
docker buildx version
args=()
case "$profile" in
  security)
    args+=(--pull)
    for stage in php-build php-base composer-bin; do
      args+=(--set "*.no-cache-filter+=$stage")
    done
    args+=(--set 'nginx.no-cache-filter+=nginx');;
  release) args+=(--pull --no-cache);;
esac
TAG="$tag" docker buildx bake --file docker-bake.hcl --load "${args[@]}" "$bake_target"
for target in "${targets[@]}"; do
  image="ghcr.io/mzhk-repo/drupal-$target:$tag"
  docker image inspect "$image" --format 'IMAGE_ID={{.Id}}'
done
[[ $(git rev-parse HEAD) == "$sha" && -z $(git status --porcelain) ]] || { echo "Checkout changed during build" >&2; exit 1; }
printf 'PROFILE=%s SHA=%s TAG=%s\n' "$profile" "$sha" "$tag"
echo "Build only: tests, audits, Trivy and registry/deployment verification are NOT performed by this helper."
