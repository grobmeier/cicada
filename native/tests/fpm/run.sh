#!/bin/sh
set -eu
suite=$(cd "$(dirname "$0")" && pwd)
before=$(realpath "$1")
test -f "$before"
after=
if [ "$#" -gt 1 ]; then
    after=$(realpath "$2")
    test -f "$after"
fi
cleanup() {
    if [ -n "$web" ]; then docker rm -f "$web" >/dev/null; fi
    if [ -n "$pool" ]; then docker rm -f "$pool" >/dev/null; fi
}
web=
pool=
trap cleanup EXIT
set -- -v "$before:/input-before.php:ro"
if [ -n "$after" ]; then set -- "$@" -v "$after:/input-after.php:ro"; fi
pool=$(docker run "$@" -d --rm --network none --tmpfs /tmp \
    -v "$suite:/suite:ro" php:8.4-fpm sh -ec '
    cp /input-before.php /tmp/before.php
    if [ -f /input-after.php ]; then cp /input-after.php /tmp/after.php; fi
    chmod 644 /tmp/*.php
    cp /suite/index.php /suite/load.php /tmp/
    printf "[www]\npm = static\npm.max_children = 4\n" > /usr/local/etc/php-fpm.d/zzzz-load.conf
    exec php-fpm -d opcache.enable=1 -d opcache.file_update_protection=0 -d opcache.validate_timestamps=0')
web=$(docker run -d --rm --network "container:$pool" \
    -v "$suite/nginx.conf:/etc/nginx/nginx.conf:ro" nginx:alpine)
docker exec "$pool" php -r 'for ($i=0; $i<100; ++$i) {
    if (@fsockopen("127.0.0.1", 8080)) exit(0);
    usleep(20000);
} exit(1);'
docker exec "$pool" php -n -d display_errors=stderr /tmp/load.php || { docker logs --tail 8 "$pool" >&2; exit 1; }
