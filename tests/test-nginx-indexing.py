#!/usr/bin/env python3
"""Exercise Nginx indexing headers using an existing local Nginx image."""

import os
from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parent.parent
image = os.environ["NGINX_TEST_IMAGE"]
template = (root / "docker/nginx/templates/default.conf.template").read_text()
start = template.index('map "${NGX_DEPLOY_ENVIRONMENT}"')
end = template.index("log_format", start)
header = next(line.strip() for line in template.splitlines() if "add_header X-Robots-Tag" in line)
config = (
    "pid /tmp/p31-nginx.pid; events {} http { access_log off; "
    + template[start:end]
    + " server { listen 127.0.0.1:18080; " + header + " "
    "location / { return 200 ok; } location /missing { return 404; } } }"
)
command = r"""
set -eu
. /tmp/19-indexing.envsh
envsubst '${NGX_DEPLOY_ENVIRONMENT}' < /tmp/p31.template > /tmp/p31.conf
nginx -t -c /tmp/p31.conf >/dev/null 2>&1
nginx -c /tmp/p31.conf
for path in / /missing; do
    printf 'GET %s HTTP/1.0\r\nHost: localhost\r\n\r\n' "$path" | nc -w 2 127.0.0.1 18080
done
nginx -s stop -c /tmp/p31.conf >/dev/null 2>&1
"""
cases = [(None, 2), ("", 2), ("development", 2), ("production", 0),
         ("Production", 2), ("production\n", 2), ('bad"value', 2), ("staging", 2)]
with tempfile.TemporaryDirectory(prefix="nginx-indexing-") as directory:
    Path(directory).chmod(0o755)
    config_file = Path(directory) / "p31.template"
    config_file.write_text(config)
    config_file.chmod(0o644)
    entrypoint_template = Path(directory) / "default.conf.template"
    entrypoint_template.write_text(
        template[start:end] + " server { listen 8080; " + header + " location / { return 200 ok; } }"
    )
    entrypoint_template.chmod(0o644)
    for value, expected in cases:
        args = ["docker", "run", "--rm", "--network", "none", "--entrypoint", "sh"]
        entrypoint_args = ["docker", "run", "--rm", "--network", "none"]
        if value is not None:
            args += ["--env", "NGX_DEPLOY_ENVIRONMENT=" + value]
            entrypoint_args += ["--env", "NGX_DEPLOY_ENVIRONMENT=" + value]
        entrypoint_args += ["--mount", f"type=bind,src={entrypoint_template},dst=/etc/nginx/templates/default.conf.template,readonly",
                            image, "nginx", "-T"]
        startup = subprocess.run(entrypoint_args, capture_output=True, text=True)
        if startup.returncode != 0:
            raise SystemExit(f"Entrypoint configuration failed for {value!r}: exit {startup.returncode}")
        normalized = "production" if value == "production" else "restricted"
        if f'map "{normalized}"' not in startup.stdout:
            raise SystemExit(f"Entrypoint failed to normalize {value!r}")
        args += ["--mount", f"type=bind,src={config_file},dst=/tmp/p31.template,readonly",
                 "--mount", f"type=bind,src={root / 'docker/nginx/19-indexing.envsh'},dst=/tmp/19-indexing.envsh,readonly",
                 image, "-c", command]
        result = subprocess.run(args, capture_output=True, text=True, check=True)
        count = result.stdout.lower().count("x-robots-tag: noindex, nofollow")
        if count != expected or "200 OK" not in result.stdout or "404 Not Found" not in result.stdout:
            raise SystemExit(f"Unexpected response for {value!r}: {count} headers")
        print(f"{value!r}: pass")
