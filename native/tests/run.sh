#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
php -n tests/check.php
php -n tests/siblings.php
php -n tests/contracts.php

demo=$(mktemp -d "${TMPDIR:-/tmp}/cicada.XXXXXXXX")
server=
stop_server() {
    if [ -n "$server" ]; then
        kill "$server" 2>/dev/null || true
        wait "$server" 2>/dev/null || true
        server=
    fi
}
cleanup() {
    stop_server
    rm -f "$demo/public/index.php" "$demo/Cicada.php" "$demo/views/nested.php" \
        "$demo/views/static.php" "$demo/views/broken.php" "$demo/views/link.php"
    if [ -d "$demo/views" ]; then rmdir "$demo/views"; fi
    rm -f "$demo/CicadaCompiler.php" "$demo/examples/compiled.php" "$demo/examples/routes.php" "$demo/.cicada/example.json"
    if [ -d "$demo/examples" ]; then rmdir "$demo/examples"; fi
    if [ -d "$demo/.cicada" ]; then rmdir "$demo/.cicada"; fi
    rmdir "$demo/public" "$demo"
}
trap cleanup EXIT
serve() {
    (cd "$1" && exec php -n -S 127.0.0.1:8080 -t public "$2") >/dev/null 2>&1 &
    server=$!
    php -n -r 'for ($i=0; $i<100; $i++) {
        if (@fsockopen("127.0.0.1", 8080)) exit(0);
        usleep(10000);
    } exit(1);'
    kill -0 "$server"
}

# The core application runs before any template fixtures exist.
mkdir "$demo/public"
cp Cicada.php "$demo/"
cp public/index.php "$demo/public/"
serve "$demo" public/index.php
php -n tests/http.php
stop_server

php -n tests/templates.php "$demo"
serve . examples/templates.php
php -n tests/http.php templates
stop_server

mkdir "$demo/examples"
cp CicadaCompiler.php "$demo/"
cp examples/compiled.php examples/routes.php "$demo/examples/"
serve "$demo" examples/compiled.php
php -n tests/http.php compiled
stop_server
php -n cicada status --cache "$demo/.cicada/example.json"

sh tests/compiler.sh
