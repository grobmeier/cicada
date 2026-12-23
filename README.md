# <img src="https://grobmeier.solutions/img/products/cicada-logo-blue.png" alt="Cicada" width="360">

[![PHP 8.4 and 8.5](https://github.com/grobmeier/cicada/actions/workflows/php.yml/badge.svg?branch=main)](https://github.com/grobmeier/cicada/actions/workflows/php.yml) · [Apache 2.0](LICENSE)

**A PHP microframework you can read in one sitting.**

Copy [one file](native/Cicada.php) into a PHP 8.4 project and give your code a URL. The standalone router has no third-party runtime dependencies. Add native templates or a route cache only when you need them.

[Get started](https://grobmeier.solutions/cicada/) · [Method reference](https://grobmeier.solutions/cicada/reference/) · [Benchmarks](https://grobmeier.solutions/cicada/benchmarks/) · [Bookshop demo](https://grobmeier.solutions/cicada/bookshop/) · [Bühne Null](https://buehne-null.grobmeier.solutions/)

## Install Cicada 1.0

[Download the standalone ZIP](https://github.com/grobmeier/cicada/releases/download/1.0.0/cicada-1.0.0.zip) and [SHA256SUMS](https://github.com/grobmeier/cicada/releases/download/1.0.0/SHA256SUMS) into the same directory. Check the file before extracting it.

```sh
shasum -a 256 -c SHA256SUMS
unzip cicada-1.0.0.zip
cd cicada-1.0.0
php -n -S 127.0.0.1:8080 -t public public/index.php
```

Open [the example](http://127.0.0.1:8080/hello/Ivan). Use the PHP development server only on loopback.

To install Cicada from [Packagist](https://packagist.org/packages/grobmeier/cicada), run this command in your project directory.

```sh
composer require grobmeier/cicada
```

In the example below, load `vendor/autoload.php` in place of `Cicada.php`. The CLI is `vendor/bin/cicada`. Supply an explicit cache path outside `vendor/` and the public directory.

## Your first route

Save [Cicada.php](native/Cicada.php) beside a new `public` directory. Put this code in `public/index.php`.

```php
<?php
use Cicada\Application;

require dirname(__DIR__) . '/Cicada.php';

$app = new Application();
$app->get('/hello/{name}', fn(string $name) => "Hello $name");
$app->run();
```

From the directory that contains `Cicada.php`, start the local development server.

```sh
php -S 127.0.0.1:8080 -t public public/index.php
```

Open [the greeting](http://127.0.0.1:8080/hello/Ivan). Cicada passes `Ivan` to the callback and sends `Hello Ivan` as plain text. Press Ctrl+C to stop the server.

## What can I build?

- **A digital bookshop.** [Field Editions](https://grobmeier.solutions/cicada/bookshop/) uses five routes, PHP templates and single-use downloads. Run it locally without a database or payment account. [Download the demo ZIP](https://grobmeier.solutions/downloads/cicada-book-shop-fc86b7f.zip) or [read its source](https://github.com/grobmeier/cicada-book-shop).
- **A music directory.** [Bühne Null](https://buehne-null.grobmeier.solutions/) lists groups and concerts. [Run the editor locally](https://github.com/grobmeier/cicada-music-directory#run-the-example) to try assignments, photo uploads and calendar updates with Cicada DB and SQLite.
- **A catalogue API.** [Look up a product](https://grobmeier.solutions/cicada/api/) by ID, return JSON and test the same routes without a server.
- **A webhook receiver.** [Read a JSON request](https://grobmeier.solutions/cicada/json/) and return separate errors for malformed JSON, the wrong media type and missing fields.

Want to try SQL with the same books? The [optional Cicada DB example](https://grobmeier.solutions/cicada/db/#bookshop-catalogue) lists titles and finds a book by its slug using SQLite. The example runs separately. The shop still needs only PHP.

## Which method do I need?

| Task | Standalone API |
| --- | --- |
| [Register routes](https://grobmeier.solutions/cicada/routing/) | `$app->get()`, `$app->post()`, or `$app->query()` for an explicit HTTP method |
| [Test a request](https://grobmeier.solutions/cicada/reference/#application) | `$app->handle($request)` returns a `Response` |
| Serve the current HTTP request | `$app->run()` reads the request and sends the response |
| [Return a result](https://grobmeier.solutions/cicada/reference/#response) | A string for text, `Response::json()` for JSON, or `Response::html()` for HTML |
| [Render a PHP view](https://grobmeier.solutions/cicada/templates/) | `$views->render('books/detail', $data)` |
| [Enable the optional route cache](https://grobmeier.solutions/cicada/route-cache/) | Call `$app->compile()` once before registering routes |

See the [method reference](https://grobmeier.solutions/cicada/reference/) for signatures, defaults, properties and examples.

## How close is Cicada to plain PHP?

On a small JSON webhook, Cicada handled **15,098 requests per second**, about 96% of the handwritten PHP result. With 1,000 routes under one prefix, a prebuilt route cache raised Cicada’s throughput from 5,883 to 8,054 requests per second.

| Configuration | JSON webhook, requests/s | 1,000 routes, requests/s | 1,000 routes, peak PHP memory |
| --- | ---: | ---: | ---: |
| Plain PHP | 15,744 | 11,149 | 1,152.5 KiB |
| **Cicada (no cache)** | **15,098** | **5,883** | **1,332.8 KiB** |
| Cicada (automatic cache) | 14,310 | 6,484 | 1,286.9 KiB |
| Cicada (prebuilt cache) | 14,488 | 8,054 | 1,123.8 KiB |
| Flight 3.19.5 | 12,533 | 2,610 | 1,818.7 KiB |
| Slim 4.16.3 | 11,107 | 1,939 | 2,688.5 KiB |
| Slim 4.16.3 (route cache) | 11,343 | 4,528 | 1,674.0 KiB |

All three Cicada rows use the same router. The default builds the route table in memory. Automatic mode saves it on the first request. In prebuilt mode, the CLI prepares it before deployment. Both cache modes were slower on the webhook.

These are local measurements of [3a4ec8b](https://github.com/grobmeier/cicada/tree/3a4ec8bc014c93a21acdd635629e5a9a6778f130/native) with PHP 8.4.29, OPcache, nginx, four FPM workers per configuration and four concurrent clients. Peak memory measures PHP allocation per request. Your application and hardware will affect the results.

[Run the benchmark](https://github.com/grobmeier/cicada/tree/main/benchmarks/http) · [Explore all seven workloads, latency and methodology](https://grobmeier.solutions/cicada/benchmarks/) · [Download the measurements](https://grobmeier.solutions/downloads/cicada-benchmarks.csv?v=2)

## Run the repository examples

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

## Upgrading from 0.x

Version 1.0 changes the API. Move routes to the new request and response types and replace Symfony middleware before switching. Test status codes, callback arguments and error handling.

The [archived application](https://github.com/grobmeier/cicada/tree/main/legacy/examples/composer) in `legacy/src/` uses Symfony HTTP types. The two implementations define the same class names. Load only one per process.

## Verify the checkout

Use a Git clone for tests and benchmarks. Stop the example servers. The standalone checks use port 8080 on loopback.

```sh
sh native/tests/run.sh
php -n native/tests/endurance.php
```

For the archived Symfony tests, use PHP 8.4 and Composer 2.

```sh
cd legacy
composer validate --strict
composer install --prefer-dist --no-interaction --no-plugins --no-scripts
composer check-platform-reqs
vendor/bin/phpunit
```

[GitHub Actions](.github/workflows/php.yml) runs both suites separately. The standalone job checks memory growth and records [route timing and storage measurements](native/README.md#measure-the-standalone-core).

## Support and security

[Supported versions](SUPPORT.md) · [Report a vulnerability privately](SECURITY.md) · [Threat model](THREAT_MODEL.md) · [Contributing](CONTRIBUTING.md) · [Changes](CHANGELOG.md)

Cicada was created by Christian Grobmeier and Ivan Habunek. The Cicada logo is by Cristi Stoica (2014).
