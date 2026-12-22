# Standalone Cicada

[Method reference](https://grobmeier.solutions/cicada/reference/) · [Examples and guides](https://grobmeier.solutions/cicada/) · [HTTP benchmarks](https://grobmeier.solutions/cicada/benchmarks/)

Copy `Cicada.php` next to your script. Use PHP 8.4. This directory runs independently of the Composer project in its parent directory.

```php
<?php
use Cicada\Application;

require __DIR__ . '/Cicada.php';

$app = new Application();
$app->get('/hello/{name}', fn(string $name) => "Hello $name");
$app->run();
```

## Run the example locally

Run these commands from this directory. Use a second terminal for the requests.

```sh
php -n -d display_errors=0 -S 127.0.0.1:8080 -t public public/index.php
```

```sh
curl -i http://127.0.0.1:8080/hello/Ivan
curl -i -H 'Content-Type: application/json' -d '{"id":"123"}' http://127.0.0.1:8080/events/test
```

The example returns `Hello Ivan` and `{"source":"test","id":"123"}`. The event endpoint echoes data. It does not authenticate, store or process events. Keep the example on loopback. The [PHP development server](https://www.php.net/manual/en/features.commandline.webserver.php) is for local use.

## Request handling

- Register GET and POST with `get()` and `post()`. Use `query($method, $pattern, $callback)` for PUT, PATCH, DELETE, HEAD and OPTIONS.
- Placeholders match one nonempty path segment. A literal segment takes precedence over a placeholder. Cicada selects the path before the method. An unsupported method returns 405 with Allow. HEAD defaults to GET and sends no body.
- Name string arguments after placeholders. A callback can omit arguments and request `Cicada\Request` or `Cicada\Application` in any order. Cicada resolves these bindings on first use. Unbound arguments, variadic arguments and references cause a handler error.
- Return a string for plain text, `new Cicada\Response($text, $status)` for a status code or `Cicada\Response::json($value)` for JSON. Return content through the response. Direct output and PHP diagnostics bypass the response object.
- The router ignores the query string for matching. It decodes the path once and rejects invalid escapes, encoded slashes, backslashes, control bytes and dot segments. The request retains the original target.
- The application limits the target to 8192 bytes and the body to 1 MiB. The web server and PHP can buffer or parse input before the script runs. Configure limits there as well.
- A thrown handler error produces a generic 500 response. The log records the exception class. Disable display of PHP errors outside local debugging.

### Methods and callback arguments

An unknown path returns 404 without an Allow header. A known path with an unsupported method returns 405. Allow lists the registered methods in registration order. Cicada adds HEAD at the end if GET exists without an explicit HEAD route. Register OPTIONS explicitly. An explicit HEAD handler takes precedence. The HTTP sender suppresses the body for HEAD, including errors.

For example, `GET /docs/007` supplies the string `'007'` for `/docs/{id}`. Use `string $id` to preserve leading zeroes. A parameter with an `int` type causes a handler error. No numeric conversion occurs.

A callback can skip placeholders. Every declared argument needs a binding, even if it has a PHP default or allows null. A matching placeholder supplies the value instead of the default. Cicada passes the original request and the current application to arguments with those class types. It resolves other arguments by name. A binding error returns 500 when the route runs. Other routes remain available.

The standalone API has its own HTTP types. It provides no Symfony interface, container, session, event emitter, middleware, fluent route object or automatic HTML rendering. Load only one Cicada implementation per process.

## Optional route compiler

The [runnable example](examples/compiled.php) loads [routes.php](examples/routes.php) and uses a separate example cache. Run this command from the `native` directory.

```sh
php -n -S 127.0.0.1:8080 -t public examples/compiled.php
```

Request `/hello/Ivan` twice. Stop the server. The following commands inspect and remove the example cache.

```sh
php cicada status --cache .cicada/example.json
php cicada clean --cache .cicada/example.json
```

### Add the compiler to an application

The default application needs only `Cicada.php`. To enable the compiler, copy `CicadaCompiler.php` beside it. Keep both files and the cache outside the public directory.

Save the entry point as `public/index.php`. Call `compile()` once before registration. The first dispatch creates the index. Subsequent requests reuse the index if the ordered methods and paths match.

```php
<?php
use Cicada\Application;

require dirname(__DIR__) . '/Cicada.php';
$app = new Application();
$app->compile();
require dirname(__DIR__) . '/routes.php';
$app->run();
```

Put only registrations and their required setup in `routes.php`. The loader provides `$app`. The file can use the existing syntax.

```php
<?php
$app->get('/hello/{name}', fn(string $name) => "Hello $name");
```

Inline routes work with automatic compilation. For CLI builds, use a separate registration file. The CLI executes that trusted file. Keep request handling, direct output and other side effects out of the file.

The default file is `.cicada/routes.json` beside the compiler. To change it, pass an absolute path ending in `.json`. Use a private directory for each application. Automatic mode writes data only. It creates a temporary file and renames it after a complete write. A write failure logs an error and leaves the in-memory routes available.

The cache contains methods, patterns and a lookup index. Register the same routes on each request. Keep secrets and user input out of route definitions. Callback code still runs through registration, so closures retain current values. Cicada creates the handler and resolves its arguments when that route matches. Automatic mode rebuilds the index if the route list changes.

### CLI commands

Copy the executable `cicada` beside the two PHP files. Run the following commands from the directory that contains `routes.php`. You can also use `php cicada`.

```sh
./cicada compile
./cicada status
./cicada clean
```

Use `--source FILE` with `compile` to select another registration file. Use `--cache FILE` with each command to select the same custom cache. Relative paths use the working directory. The status command checks file integrity. It cannot verify current registrations. A missing or invalid file gives a nonzero exit code. The clean command accepts an absent cache. It refuses unrelated files and symbolic links. Automatic mode creates a new cache on the next dispatch.

### Read-only production index

Build the optional PHP table before deployment. Use a trusted directory in the application release. Keep it separate from writable data.

```sh
./cicada compile --source routes.php --cache build/routes.php
./cicada status --cache build/routes.php
```

Give the web process read access to the file. Prevent that process from modifying the file, the directory or its parents. Replace the automatic call in the entry point with this line.

```php
$app->compile(dirname(__DIR__) . '/build/routes.php', readOnly: true);
```

Only use trusted PHP artifacts. The checksum detects accidental damage. It cannot authenticate a file. The loader skips a PHP table if the process can write to the file or its directory. A missing, stale or unusable index causes Cicada to build the route table in memory. Read-only mode never updates the file. It also accepts a prebuilt JSON index.

Rebuild the index when the routes change. Deploy the application and its generated file together. Use a new release path or restart PHP-FPM when OPcache timestamp checks are disabled. The cache file limit is 16 MiB.

## Optional PHP templates

Copy `CicadaTemplate.php` beside `Cicada.php`. Store the PHP views outside the public directory. The [example application](examples/templates.php) uses [views/hello.php](examples/views/hello.php).

```php
<?php
use Cicada\Application;
use Cicada\PhpTemplates;

require __DIR__ . '/Cicada.php';
require __DIR__ . '/CicadaTemplate.php';

$app = new Application();
$templates = new PhpTemplates(__DIR__ . '/views');

$app->get('/hello/{name}', fn(string $name) =>
    $templates->render('hello', ['name' => $name])
);

$app->run();
```

Create `views/hello.php` with this content.

```php
<h1>Hello <?= $e($data['name']) ?></h1>
```

Each view receives the original `$data` array. Use `$e()` for HTML text and quoted HTML attribute values. It calls [htmlspecialchars](https://www.php.net/manual/en/function.htmlspecialchars.php) with UTF-8 and escapes both quote types. Raw PHP output bypasses this helper. Use context-specific handling for URLs, JavaScript and CSS.

Use only trusted PHP files. Choose the view name in the application. For example, `users/profile` resolves to `users/profile.php` under the configured directory. The renderer rejects paths outside that directory. A missing view or a thrown exception produces a generic 500 response through the router. Keep output buffering under the renderer's control.

### Change the renderer

Type the renderer as `Cicada\TemplateRenderer` when you register routes. Each implementation provides the same method.

```php
public function render(string $name, array $data = []): Response;
```

Return `Cicada\Response::html($html)` for rendered HTML. The renderer selects the file extension and handles template syntax. The route supplies the same name and data for every engine. A different renderer can implement the interface with only the core loaded.

### Run the HTML example

Stop the other example before starting this one. Run the request in a second terminal.

```sh
php -n -d display_errors=0 -S 127.0.0.1:8080 -t public examples/templates.php
curl -i http://127.0.0.1:8080/hello/Ivan
```

## Verify

Stop the demo before running the tests. The script tests the core in a temporary directory on port 8080. It then checks the HTML example, the compiled example and the CLI.

```sh
sh tests/run.sh
php tests/bench.php
```

With Docker, run the tests without external networking or a local PHP installation.

```sh
docker run --rm --network none --read-only --tmpfs /tmp -v "$PWD:/app:ro" -w /app php:8.4-cli sh tests/run.sh
```

## Compare implementations

Install the [Composer dependencies](../examples/composer/README.md) from the repository root. Return to the `native` directory before running these commands.

```sh
php tests/bench.php
php tests/bench.php ../vendor/autoload.php
php tests/compare-http.php ../vendor/autoload.php
```

The first two commands use prebuilt requests and loaded classes. Each checks the response before timing seven batches. Reuse measures repeated calls to the same application. Build+run includes registration and the first call. The 100-route case puts the matching route last and uses distinct first segments. The JSON benchmark uses valid input and omits the demo's validation.

The HTTP comparison starts two local PHP servers on ports 8081 and 8082. It requests OPcache and uses the same greeting script. Each server receives 100 warm-up requests. Seven batches alternate order and verify each response. The output shows the median and range of batch means. These sequential measurements include local connection and client overhead. They do not measure concurrent throughput.

## Measure the standalone core

Use the same PHP version, configuration, workload and host for both files. Run the tests from this directory. Keep an unchanged copy of the core outside this directory for comparison.

```sh
php -n tests/performance.php
php -n tests/storage.php
php -n tests/endurance.php
```

All three commands accept an optional path to a standalone Cicada.php as the first argument. Run each file in a separate process. The CSV output starts with the PHP version and file digest.

- The timing suite uses 1, 10, 100 and 1,000 routes. It measures shared prefixes, distinct prefixes, static paths and misses. Discard the warm-up batch. The output contains seven measured batches per case.
- Registration includes application construction. First dispatch uses a new router. Reuse times 10,000 calls after one successful check. The combined time includes construction, dispatch and disposal. Each timer excludes request creation and network traffic. Values are nanoseconds per operation. Compare medians of batch averages.
- The storage probe measures the increase in live PHP allocation after registration on an empty application. All routes reuse one callback. The result includes the route index and handlers. It excludes dispatch, per-route closures and unused allocator capacity.
- The endurance suite warms up with 10,000 requests. It then verifies a million mixed responses on one application and checks sampled request references. It reports PHP allocation every 50,000 calls. A live allocation increase above 64 KiB from the warmed reading fails the test. Expected handler exceptions go to the null device.

## Measure HTTP through PHP-FPM

Use Docker on a Unix host with the `php:8.4-fpm` and `nginx:alpine` images. Set `BEFORE` to the path of a trusted core snapshot.

```sh
sh tests/fpm/run.sh "$BEFORE" Cicada.php
```

The runner starts an isolated network namespace with nginx, four static FPM workers and OPcache. It publishes no ports. Both snapshots run on the same pool. Omit the second argument to run the baseline and plain PHP control only.

Four clients each send 20 warm-up requests and 200 measured requests per batch. The six batches per route count rotate case order. The client checks every HTTP status and body. CSV latency values use microseconds. Throughput divides completed requests by elapsed wall time across clients. Peak memory is the largest PHP allocation reading before response emission, including warm-up. It excludes shared OPcache, process overhead and nginx memory.

The control directly reads the ID from the known URL. It has no route table. The framework cases rebuild shared-prefix routes on each request. Compare repeated batches on the same machine. The client and servers share CPU time. These figures describe local loopback traffic.
