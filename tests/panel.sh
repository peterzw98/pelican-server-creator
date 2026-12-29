#!/bin/sh
# Run from the repository root with rootless Podman, or set ENGINE=docker.
set -eu
${ENGINE:-podman} run --rm --network none --entrypoint sh \
    -v "$PWD:/sc:ro" -e APP_ENV=local -e APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= \
    -e CACHE_STORE=array -e DB_CONNECTION=sqlite -e DB_DATABASE=/tmp/test.sqlite -e QUEUE_CONNECTION=database \
    ghcr.io/pelican/panel:v1.0.1 -ec '
        touch /tmp/test.sqlite
        php artisan migrate --force >/dev/null
        mkdir plugins/server-creator
        cp -r /sc/database /sc/resources /sc/src /sc/lang /sc/config /sc/plugin.json plugins/server-creator/
        php artisan p:plugin:install server-creator
        php /sc/tests/panel.php
    '
