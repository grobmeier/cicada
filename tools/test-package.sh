#!/bin/sh
set -eu
root=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
cd "$tmp"
python3 "$root/tools/build-release.py" .
if command -v sha256sum >/dev/null; then
    sha256sum -c SHA256SUMS
else
    shasum -a 256 -c SHA256SUMS
fi
unzip -q cicada-1.0.0.zip
cd cicada-1.0.0
test -x cicada
for file in Cicada.php CicadaCompiler.php CicadaTemplate.php cicada; do
    cmp "$file" "$root/native/$file"
done
php -n cicada compile --source examples/routes.php --cache build/routes.php
php -n cicada status --cache build/routes.php
php -n cicada clean --cache build/routes.php
php -n -r '
require "Cicada.php";
require "CicadaTemplate.php";
$app = new Cicada\Application();
require "examples/routes.php";
if ($app->handle(new Cicada\Request("GET", "/hello/Ivan"))->body !== "Hello Ivan") exit(1);
new Cicada\PhpTemplates("examples/views");
'

mkdir "$tmp/consumer"
cd "$tmp/consumer"
export COMPOSER_DISABLE_NETWORK=1
echo '{"repositories":[{"packagist.org":false}]}' > composer.json
composer config repositories.checkout path "$root"
composer require --no-plugins --no-scripts --no-interaction --no-progress 'grobmeier/cicada:@dev'
php -r '
require "vendor/autoload.php";
$packages = array_diff(Composer\InstalledVersions::getInstalledPackages(), ["__root__", "grobmeier/cicada"]);
if ($packages) throw new Exception(implode(", ", $packages));
$app = new Cicada\Application();
$app->compile("private/routes.json");
$app->get("/hello/{name}", fn($name) => "Hello $name");
if ($app->handle(new Cicada\Request("GET", "/hello/Ivan"))->body !== "Hello Ivan") exit(1);
new Cicada\PhpTemplates(".");
'
vendor/bin/cicada status --cache private/routes.json
