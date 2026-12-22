# Legacy Symfony application

This example uses the Symfony-based application in [src](../../src). For the single-file API, see the [standalone guide](../../../native/README.md).

## Start the server

Use PHP 8.4 and Composer 2. Run these commands from the `legacy` directory to use the dependencies in this checkout's lock file.

```sh
composer install --prefer-dist --no-interaction --no-plugins --no-scripts
php -S 127.0.0.1:8080 -t examples/composer/public examples/composer/public/index.php
```

Use a second terminal for the requests.

```sh
curl -i http://127.0.0.1:8080/hello/Ivan
curl -i http://127.0.0.1:8080/hello/anonymous
curl -i http://127.0.0.1:8080/missing
```

| Request | Status | Body |
|---|---:|---|
| `GET /hello/Ivan` | 200 | `Hello Ivan` |
| `GET /hello/anonymous` | 422 | `Choose a name.` |
| `GET /missing` | 404 | `Page not found` |

## Follow the request

The [entry point](public/index.php) loads Composer and the [application](app.php). The application registers one route, two middleware callbacks and two exception handlers.

1. The `before` callback sets the greeting on the Symfony request. Returning a response here would skip routing.
2. The route receives the request by type and the name by its placeholder. It returns a plain-text Symfony response.
3. The `after` callback sets the `X-Greeting: Cicada` response header. You can see it on the first request.
4. The name `anonymous` causes the route to throw `InvalidArgumentException`. This skips the `after` callback. The first matching exception handler returns 422.

Register specific exception types first. The final `Exception` handler returns a generic 500 for other exceptions. The Composer implementation catches `Exception`. PHP errors such as `TypeError` are outside that handler.

Stop the server. Run `vendor/bin/phpunit tests/ExampleTest.php` to check the example and its fallback handler.
