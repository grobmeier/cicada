#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
work=$(mktemp -d)
trap 'chmod u+w "$work/build" 2>/dev/null || true
    rm -f "$work"/test.json "$work"/routes.php "$work"/build/routes.php "$work"/Cicada.php "$work"/CicadaCompiler.php "$work"/cicada "$work"/.cicada/routes.json "$work"/foreign.json "$work"/alias.json
    rmdir "$work"/build "$work"/.cicada "$work" 2>/dev/null || true' EXIT
php -n tests/compiler.php "$work"
cp Cicada.php CicadaCompiler.php cicada "$work"
suite="$PWD"
cd "$work"
cat > routes.php <<'PHP'
<?php
$app->get('/hello/{name}', static fn() => throw new RuntimeException('A build called the handler.'));
$app->post('/only', static fn() => 'post');
PHP
php -n cicada compile
php -n cicada status
php -n "$suite/tests/compiler.php" "$work" "$work/.cicada/routes.json"
php -n cicada compile --cache build/routes.php --source routes.php
php -n cicada status --cache build/routes.php
chmod 0555 build
if [ "$(id -u)" != 0 ]; then
    chmod 0444 build/routes.php
    php -n "$suite/tests/compiler.php" "$work" "$work/build/routes.php"
fi
chmod 0755 build
php -n cicada clean --cache build/routes.php
php -n cicada clean
php -n cicada clean
if php -n cicada status; then exit 1; fi
echo '{}' > foreign.json
ln -s foreign.json alias.json
for path in alias.json foreign.json routes.php; do
    if php -n cicada clean --cache "$path"; then exit 1; fi
    if php -n cicada compile --cache "$path"; then exit 1; fi
done
test -L alias.json
test "$(cat foreign.json)" = '{}'
pids=''
for i in 1 2 3 4; do
    php -n -r 'require "Cicada.php";
        $app = new Cicada\Application();
        $app->compile();
        require "routes.php";
        if ($app->handle(new Cicada\Request("POST", "/only"))->body !== "post") exit(1);' &
    pids="$pids $!"
done
for pid in $pids; do wait "$pid"; done
php -n cicada status
echo "CLI and concurrent first-use checks passed"
