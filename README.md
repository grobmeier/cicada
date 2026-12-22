# Cicada

[![PHP 8.4](https://github.com/grobmeier/cicada/actions/workflows/php.yml/badge.svg?branch=main)](https://github.com/grobmeier/cicada/actions/workflows/php.yml) · [Apache 2.0](LICENSE)

Cicada maps an HTTP method and a path to a PHP callback. The standalone application needs PHP 8.4 and [one file](native/Cicada.php). It has no third-party runtime dependencies.

```php
<?php
use Cicada\Application;

require dirname(__DIR__) . '/Cicada.php';

$app = new Application();
$app->get('/hello/{name}', fn(string $name) => "Hello $name");
$app->run();
```

Save this as `public/index.php` in a new directory. Put `Cicada.php` next to the `public` directory. Only `public` needs to be web-accessible.

## Run the examples

[Download the source](https://github.com/grobmeier/cicada/archive/refs/heads/main.zip) and extract it. Run the following commands from the repository root. Start one server at a time. Use a second terminal for the requests.

```sh
php -n -S 127.0.0.1:8080 -t native/public native/public/index.php
```

```sh
curl -i http://127.0.0.1:8080/hello/Ivan
curl -i -H 'Content-Type: application/json' -d '{"id":"123"}' http://127.0.0.1:8080/events/test
```

The [example](native/public/index.php) returns `Hello Ivan` and `{"source":"test","id":"123"}`. The JSON endpoint only echoes the event ID. The local server is for development.

| Example | What to try |
|---|---|
| [Routing and JSON](native/public/index.php) | Send POST to `/hello/Ivan`. The response is 405 with `Allow: GET, HEAD`. An unknown path returns 404. |
| [PHP templates](native/examples/templates.php) | Render a [view](native/examples/views/hello.php) with escaped HTML. |
| [Compiled routes](native/examples/compiled.php) | Register the [same greeting](native/examples/routes.php). The first request creates a JSON index. |
| [Composer application](examples/composer/README.md) | Use Symfony requests and responses, middleware and exception handlers. |

For the HTML example, stop the first server and run this command.

```sh
php -n -S 127.0.0.1:8080 -t native/public native/examples/templates.php
```

Open [the greeting](http://127.0.0.1:8080/hello/Ivan). To try the compiler, stop the HTML server and run this command.

```sh
php -n -S 127.0.0.1:8080 -t native/public native/examples/compiled.php
```

Request the greeting twice. Stop the server before removing the example cache.

```sh
php native/cicada status --cache native/.cicada/example.json
php native/cicada clean --cache native/.cicada/example.json
```

See the [standalone guide](native/README.md) for callback binding, request limits, templates, the CLI and read-only production indexes.

## Choose an implementation

Copy `native/Cicada.php` for the standalone API. Add `CicadaTemplate.php` or `CicadaCompiler.php` only if you use that module.

The [Composer application](examples/composer/README.md) in `src/` uses Symfony HTTP types. The two implementations define the same class names. Load only one per process.

## Verify the checkout

Stop the example servers. The standalone checks use port 8080 on loopback.

```sh
sh native/tests/run.sh
php -n native/tests/endurance.php
```

For the Composer tests, use PHP 8.4 and Composer 2.

```sh
composer validate --strict
composer install --prefer-dist --no-interaction --no-plugins --no-scripts
composer check-platform-reqs
vendor/bin/phpunit
```

[GitHub Actions](.github/workflows/php.yml) runs both suites separately. The standalone job checks memory growth and records [route timing and storage measurements](native/README.md#measure-the-standalone-core).
