#!/bin/sh
set -eu
cd "$(dirname "$0")"
case "${1:-}" in
    smoke|1|2|3) ;;
    *) echo "Use sh run.sh smoke or sh run.sh 1, 2 or 3." >&2; exit 2 ;;
esac
native=${CICADA_NATIVE:-"$PWD/../../native"}
for file in Cicada.php CicadaCompiler.php cicada; do
    test -f "$native/$file" || { echo "Missing $native/$file" >&2; exit 1; }
done
for app in flight slim; do
    test -f "apps/$app/vendor/autoload.php" || { echo "Run sh install.sh first." >&2; exit 1; }
done
pool=
web=
cleanup() {
    if [ -n "$web" ]; then docker rm -f "$web" >/dev/null || true; fi
    if [ -n "$pool" ]; then docker rm -f "$pool" >/dev/null || true; fi
}
trap cleanup EXIT
pool=$(docker run --rm -d --network none --tmpfs /tmp -v "$PWD:/suite:ro" -v "$native:/native:ro" php@sha256:5361cdab417e1b2b01e23634a5e093b12ad3a8c1fbcac4ee9e0e954fad2ba5d7 sh /suite/pool.sh)
web=$(docker run --rm -d --network "container:$pool" -v "$PWD/nginx.conf:/etc/nginx/nginx.conf:ro" nginx@sha256:25a0ee122bb000ec1286aa01f6dd34c8e01fb1a2c730e723398c513093cdc2c8)
docker exec "$pool" php -r 'for ($i=0; $i<250; ++$i) {
    if (@fsockopen("127.0.0.1", 8080) && @fsockopen("127.0.0.1", 9015)) exit(0);
    usleep(20000);
} exit(1);' || { docker logs --tail 10 "$pool"; exit 1; }
docker exec "$pool" php -n -d display_errors=stderr /suite/load.php "$@" || {
    docker logs --tail 12 "$web" >&2
    docker logs --tail 20 "$pool" >&2
    exit 1
}
docker logs "$pool" 2>&1 | tail -6 >&2
