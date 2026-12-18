#!/usr/bin/env bash
# Category 1a: read-only Swarm metadata; writes only a private local snapshot.
set -euo pipefail
umask 077
[[ $# -eq 0 ]] || { echo "Usage: bash scripts/ai-runtime-snapshot.sh" >&2; exit 2; }
root=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
[[ ${SERVER_ENV:-} == dev ]] || { echo 'Set SERVER_ENV=dev only on the verified staging manager.' >&2; exit 1; }
[[ $(docker info --format '{{.Swarm.ControlAvailable}}') == true ]] || { echo 'Swarm manager required.' >&2; exit 1; }
[[ $(docker service inspect drupal_php --format '{{range .Spec.TaskTemplate.ContainerSpec.Env}}{{if eq . "DEPLOY_ENVIRONMENT=development"}}{{println .}}{{end}}{{end}}') == DEPLOY_ENVIRONMENT=development ]] || { echo 'Staging PHP environment not confirmed.' >&2; exit 1; }
[[ $(docker service inspect drupal_nginx --format '{{range .Spec.TaskTemplate.ContainerSpec.Env}}{{if eq . "NGX_DEPLOY_ENVIRONMENT=development"}}{{println .}}{{end}}{{end}}') == NGX_DEPLOY_ENVIRONMENT=development ]] || { echo 'Staging Nginx environment not confirmed.' >&2; exit 1; }
mkdir -p -- "$root/.local"
tmp=$(mktemp "$root/.local/.ai-runtime.XXXXXXXX")
trap 'rm -f -- "$tmp"' EXIT
context=$(docker context show)
cluster=$(docker info --format '{{.Swarm.Cluster.ID}}')
[[ -n $cluster ]] || exit 1
head=$(git -C "$root" rev-parse HEAD)
started=$(date -u +%Y-%m-%dT%H:%M:%SZ)
services=(drupal_php drupal_cron drupal_nginx drupal_mariadb)
versions() {
  docker service inspect "${services[@]}" --format '{{.Spec.Name}} {{.Version.Index}}' | sort
}
before=$(versions)
replicas=$(docker stack services drupal --format '{{json .}}' | jq -sc '[.[] | {name:.Name,replicas:.Replicas}]')
docker service inspect "${services[@]}" --format '{{json .Spec.Name}} {{json .Version.Index}} {{json .Spec.TaskTemplate.ContainerSpec.Image}} {{json .Spec.TaskTemplate.ContainerSpec.Configs}}' |
  jq -sc --arg started "$started" --arg head "$head" --argjson replicas "$replicas" '
    [range(0;length;4) as $i |
      {name: .[$i], service_version: .[$i+1], image: .[$i+2],
       configs: ((.[$i+3] // []) | map({name:.ConfigName,id:.ConfigID}) | sort_by(.name))}] as $services |
    if ($services | length) != 4 or
       any($services[]; (.image | test("@sha256:[a-f0-9]{64}$") | not)) or
       any($services[]; .name as $n | ([$replicas[] | select(.name == $n)] | length) != 1)
    then error("Incomplete service metadata or unpinned image")
    else {schema_version:1, environment:"staging", stack:"drupal", observed_at:$started,
          checkout_head:$head, services:($services | map(.name as $n | . + {replicas:($replicas[] | select(.name == $n) | .replicas)}) | sort_by(.name))}
    end' > "$tmp"
[[ $(versions) == "$before" && $(docker context show) == "$context" && $(docker info --format '{{.Swarm.Cluster.ID}}') == "$cluster" ]] || { echo 'Swarm context or service specs changed during capture; retry after stabilization.' >&2; exit 1; }
mv -f -- "$tmp" "$root/.local/ai-runtime-staging.json"
printf '%s\n' '.local/ai-runtime-staging.json'
