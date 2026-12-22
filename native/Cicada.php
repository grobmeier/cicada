<?php
declare(strict_types=1);

namespace Cicada;

use Closure;
use InvalidArgumentException;
use ReflectionFunction;
use ReflectionNamedType;
use Throwable;

/** An HTTP request with the original target, raw body and Content-Type header. */
final readonly class Request
{
    public const MAX_BODY = 1_048_576;
    public const MAX_TARGET = 8192;

    /** Create a request for handle(). Use an uppercase method and a target such as /books/7?lang=en. */
    public function __construct(
        public string $method,
        public string $target,
        public string $body = '',
        public string $contentType = '',
    ) {}

    /**
     * Read the current HTTP request, including at most MAX_BODY + 1 bytes for size checks.
     *
     * @throws \RuntimeException If the input stream cannot be read.
     */
    public static function fromGlobals(): self
    {
        $body = file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        if ($body === false) {
            throw new \RuntimeException('Cannot read the request body.');
        }

        return new self(
            $_SERVER['REQUEST_METHOD'],
            $_SERVER['REQUEST_URI'],
            $body,
            $_SERVER['CONTENT_TYPE'] ?? '',
        );
    }
}

/** Implement this interface to use another view engine with the same route callbacks. */
interface TemplateRenderer
{
    /** Render the named view with the supplied data and return its HTTP response. */
    public function render(string $name, array $data = []): Response;
}

/** Media types supported by Response::send(). */
enum ContentType: string
{
    case Text = 'text/plain; charset=UTF-8';
    case Json = 'application/json';
    case Html = 'text/html; charset=UTF-8';
}

/** An HTTP result. Inspect it in a test or let Application::run() send it. */
final readonly class Response
{
    /**
     * Create a response. Use $allow for the Allow header, for example "GET, HEAD".
     *
     * @throws InvalidArgumentException For a status outside 200–599 or invalid characters in $allow.
     */
    public function __construct(
        public string $body,
        public int $status = 200,
        public ContentType $contentType = ContentType::Text,
        public string $allow = '',
    ) {
        if ($status < 200 || $status > 599 || ($allow !== '' && preg_match('/[^A-Z, ]/', $allow))) {
            throw new InvalidArgumentException('Invalid status or Allow value.');
        }
    }

    /**
     * Encode a value and return an application/json response.
     *
     * @throws \JsonException If the value cannot be encoded.
     * @throws InvalidArgumentException For a status outside 200–599.
     */
    public static function json(mixed $value, int $status = 200): self
    {
        return new self(json_encode($value, JSON_THROW_ON_ERROR), $status, ContentType::Json);
    }

    /**
     * Return HTML as supplied. Escape dynamic values before you include them in the body.
     *
     * @throws InvalidArgumentException For a status outside 200–599.
     */
    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, ContentType::Html);
    }

    /** Send the status and headers. Omit the body for HEAD requests and statuses 204, 205 and 304. */
    public function send(bool $head): void
    {
        http_response_code($this->status);
        header('X-Content-Type-Options: nosniff');
        if ($this->allow !== '') {
            header('Allow: ' . $this->allow);
        }
        if (in_array($this->status, [204, 205, 304], true)) {
            return;
        }
        header('Content-Type: ' . $this->contentType->value);
        if (!$head) {
            echo $this->body;
        }
    }
}

/** @internal Resolve argument positions once, when a route first matches. */
final class Handler
{
    private ?array $bindings = null;

    public function __construct(
        public readonly string $method,
        private readonly Closure $callback,
        private readonly array $positions,
    ) {}

    private function bindings(): array
    {
        $bindings = [];
        foreach ((new ReflectionFunction($this->callback))->getParameters() as $parameter) {
            $type = $parameter->getType();
            $name = $parameter->getName();
            if ($parameter->isVariadic() || $parameter->isPassedByReference()) {
                throw new InvalidArgumentException("Unsupported route parameter: $name");
            }
            $bindings[] = match ($type instanceof ReflectionNamedType ? $type->getName() : null) {
                Application::class => Application::class,
                Request::class => Request::class,
                default => $this->positions[$name] ?? throw new InvalidArgumentException("Unknown route parameter: $name"),
            };
        }
        return $bindings;
    }

    public function invoke(Application $app, Request $request, array $parts): Response
    {
        $bindings = $this->bindings ??= $this->bindings();
        if (!$bindings) {
            $result = ($this->callback)();
        } elseif (count($bindings) === 1 && is_int($bindings[0])) {
            $result = ($this->callback)($parts[$bindings[0]]);
        } else {
            $args = [];
            foreach ($bindings as $binding) {
                $args[] = match ($binding) {
                    Application::class => $app,
                    Request::class => $request,
                    default => $parts[$binding],
                };
            }
            $result = ($this->callback)(...$args);
        }

        return match (true) {
            $result instanceof Response => $result,
            is_string($result) => new Response($result),
            default => throw new \UnexpectedValueException('Return a string or a Response.'),
        };
    }
}

/** Register routes, then call run() for HTTP or handle() for a supplied Request. */
final class Application
{
    private const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];
    private array $exact = [];
    // A null byte cannot occur in a validated path.
    private const PARAM = "\0";
    // Separate terminal keys from child nodes. A path can be both a route and a prefix.
    private const END = "\0end";
    private array $patterns = [];
    // Cache only parsed strings and positions. The route table stays local to each application.
    private string $prefix = '';
    private array $prefixPositions = [];
    private array $prefixParts = [];

    // Reuse the first placeholder's validated name and offset across adjacent routes.
    private string $firstParameter = '';
    private int $firstOffset = 0;
    private array $firstPositions = [];

    private ?RouteCache $cache = null;

    /**
     * Enable the optional route cache once, before registering routes.
     *
     * @param string|null $path Local cache path. The default is .cicada/routes.json beside the compiler.
     * @param bool $readOnly Prevent writes. Required for a trusted, prebuilt PHP file.
     * @throws \LogicException If the cache is already enabled or routes exist.
     * @throws InvalidArgumentException For an unsupported path or a writable PHP cache mode.
     */
    public function compile(?string $path = null, bool $readOnly = false): void
    {
        if ($this->cache || $this->exact || $this->patterns) {
            throw new \LogicException('Call compile once before registration.');
        }
        require_once __DIR__ . '/CicadaCompiler.php';
        $this->cache = new RouteCache($path, $readOnly);
    }

    /** @internal Clone the route cache with its application. */
    public function __clone()
    {
        if ($this->cache) {
            $this->cache = clone $this->cache;
        }
    }

    // Replay the accepted prefix when a registration changes or the list ends early.
    private function rebuild(): void
    {
        $routes = $this->cache->reset();
        $this->patterns = $this->exact = [];
        foreach ($routes as [$method, $pattern, $callback]) {
            $this->register($method, $pattern, $callback);
        }
    }

    private function prepare(): void
    {
        $cache = $this->cache;
        if ($cache->table !== null) {
            if (count($cache->callbacks) === count($cache->table[0])) {
                [, $this->exact, $this->patterns] = $cache->table;
                $cache->ready = true;
                return;
            }
            $this->rebuild();
        }
        $cache->ready = true;
        $cache->publish([$cache->keys, $this->exact, $this->patterns]);
    }

    /** @internal Build the index without invoking a request handler. */
    public function buildRoutes(string $source, string $path): void
    {
        if (PHP_SAPI !== 'cli' || $this->exact || $this->patterns || $this->cache) {
            throw new \LogicException('Build routes with a new CLI application.');
        }
        require_once __DIR__ . '/CicadaCompiler.php';
        $this->cache = new RouteCache($path, build: true);
        (static function (Application $app, string $source) {
            require $source;
        })($this, $source);
        $this->prepare();
    }

    /**
     * Register a GET route. HEAD uses the same callback unless you register HEAD separately.
     *
     * @param string $pattern Use a leading slash and whole segments such as /books/{id}.
     * @param callable $callback Return a string or Response. Bind path values by name and Request or Application by type.
     * @throws InvalidArgumentException For an invalid pattern or duplicate route.
     */
    public function get(string $pattern, callable $callback): void
    {
        $this->register('GET', $pattern, $callback);
    }

    /**
     * Register a POST route. Use a typed Request argument to read the raw body.
     *
     * @param string $pattern Use a leading slash and whole segments such as /books/{id}.
     * @param callable $callback Return a string or Response. Match path arguments to placeholder names.
     * @throws InvalidArgumentException For an invalid pattern or duplicate route.
     */
    public function post(string $pattern, callable $callback): void
    {
        $this->register('POST', $pattern, $callback);
    }

    /**
     * Register a route for GET, POST, PUT, PATCH, DELETE, HEAD or OPTIONS.
     *
     * @param string $pattern Use a leading slash and whole segments such as /books/{id}.
     * @param callable $callback Return a string or Response. Match path arguments to placeholder names.
     * @throws InvalidArgumentException For an unsupported method, invalid pattern or duplicate route.
     */
    public function query(string $method, string $pattern, callable $callback): void
    {
        if (!in_array($method, self::METHODS, true)) {
            throw new InvalidArgumentException('Invalid route method or path.');
        }

        $this->register($method, $pattern, $callback);
    }

    private function register(string $method, string $pattern, mixed $callback): void
    {
        $cache = $this->cache;
        if ($cache !== null && $cache->table !== null) {
            $slot = count($cache->callbacks);
            if (($cache->table[0][$slot] ?? null) === $method . $pattern) {
                $cache->callbacks[] = $callback;
                return;
            }
            $this->rebuild();
        }

        // Reuse the last parsed directory for sibling routes with a simple literal leaf.
        // Anything else goes through full validation, including a different placeholder name.
        if ($this->prefix !== '' && str_starts_with($pattern, $this->prefix)
            && preg_match('/^[A-Za-z0-9_-]+$/D', $leaf = substr($pattern, strlen($this->prefix)))) {
            $positions = $this->prefixPositions;
            $node = &$this->patterns;
            foreach ($this->prefixParts as $part) {
                $node = &$node[$part];
            }
            $handlers = &$node[self::END . $leaf];
        } elseif (!str_starts_with($pattern, '/')
            || preg_match('~[?#%\x00-\x20\x7f\\\\]|/\.\.?(?:/|$)~', $pattern)) {
            throw new InvalidArgumentException('Invalid route method or path.');
        } elseif (!str_contains($pattern, '{') && !str_contains($pattern, '}')) {
            $positions = [];
            $handlers = &$this->exact[$pattern];
        } else {
            $positions = [];
            // Routes share a path tree. Each handler retains its own parameter names.
            $node = &$this->patterns;
            $parts = explode('/', $pattern);
            $last = count($parts) - 1;
            for ($index = 1; $index <= $last; ++$index) {
                $part = $parts[$index];
                if (str_contains($part, '{') || str_contains($part, '}')) {
                    if (!$positions && $index === $this->firstOffset && $part === $this->firstParameter) {
                        $positions = $this->firstPositions;
                    } else {
                        if (!preg_match('/^\{([A-Za-z_][A-Za-z0-9_]*)\}$/D', $part, $match)
                            || isset($positions[$match[1]])) {
                            throw new InvalidArgumentException("Invalid route parameter: $part");
                        }
                        $positions[$match[1]] = $index;
                        if (count($positions) === 1) {
                            $this->firstParameter = $part;
                            $this->firstOffset = $index;
                            $this->firstPositions = $positions;
                        }
                    }
                    $part = self::PARAM;
                    $parts[$index] = $part;
                } elseif ($index === $last) {
                    $this->prefix = substr($pattern, 0, strrpos($pattern, '/') + 1);
                    $this->prefixParts = array_slice($parts, 1, -1);
                    $this->prefixPositions = $positions;
                }
                if ($index < $last) {
                    $node = &$node[$part];
                }
            }
            $handlers = &$node[self::END . $part];
        }

        if ($cache !== null) {
            $cache->add($handlers, $method, $pattern, $callback);
            return;
        }

        // Allocate a method table only when a second verb shares this path.
        $handler = new Handler($method, $callback instanceof Closure ? $callback : $callback(...), $positions);
        if ($handlers === null) {
            $handlers = $handler;
            return;
        }
        if ($handlers instanceof Handler ? $handlers->method === $method : isset($handlers[$method])) {
            throw new InvalidArgumentException("Duplicate route: $method $pattern");
        }
        if ($handlers instanceof Handler) {
            $handlers = [$handlers->method => $handlers];
        }
        $handlers[$method] = $handler;
    }

    private function match(array $node, array $parts, int $index): Handler|array|int|null
    {
        $last = count($parts) - 1;
        while ($index < $last) {
            $part = $parts[$index++];
            if (isset($node[$part])) {
                // Try the literal first. A later segment can still require the wildcard.
                if ($part !== '' && isset($node[self::PARAM])) {
                    $match = $this->match($node[$part], $parts, $index);
                    if ($match !== null) {
                        return $match;
                    }
                } else {
                    $node = $node[$part];
                    continue;
                }
            }
            if ($part === '' || !isset($node[self::PARAM])) {
                return null;
            }
            $node = $node[self::PARAM];
        }
        $leaf = $parts[$last];
        return $node[self::END . $leaf] ?? ($leaf !== '' ? $node[self::END . self::PARAM] ?? null : null);
    }

    /**
     * Dispatch one request and return the response without sending it.
     *
     * A missing path returns 404. A method mismatch returns 405 with Allow.
     * A callback that throws or returns an unsupported type produces a 500 response.
     */
    public function handle(Request $request): Response
    {
        if (strlen($request->target) > Request::MAX_TARGET) {
            return new Response('URI Too Long', 414);
        }
        if (strlen($request->body) > Request::MAX_BODY) {
            return new Response('Content Too Large', 413);
        }
        $path = $request->target;
        $query = strpos($path, '?');
        if ($query !== false) {
            $path = substr($path, 0, $query);
        }
        if (str_contains($path, '%')) {
            if (preg_match('~%(?![0-9a-f]{2})|%2f~i', $path)) {
                return new Response('Bad Request', 400);
            }
            $path = rawurldecode($path);
        }
        if (!str_starts_with($path, '/') || preg_match('~[\x00-\x1f\x7f\\\\]|/\.\.?(?:/|$)~', $path)) {
            return new Response('Bad Request', 400);
        }

        if ($this->cache !== null && !$this->cache->ready) {
            $this->prepare();
        }
        $parts = [];
        $handlers = $this->exact[$path] ?? null;
        if ($handlers === null && $this->patterns) {
            $parts = explode('/', $path);
            $handlers = $this->match($this->patterns, $parts, 1);
        }
        if ($handlers === null) {
            return new Response('Not Found', 404);
        }

        if (is_int($handlers)) {
            $handlers = $this->cache->methods($handlers);
        }
        $method = $request->method;
        if ($handlers instanceof Handler) {
            $handler = $handlers->method === $method || ($method === 'HEAD' && $handlers->method === 'GET')
                ? $handlers : null;
        } else {
            $handler = $handlers[$method] ?? ($method === 'HEAD' ? $handlers['GET'] ?? null : null);
        }
        if ($handler === null) {
            $allow = $handlers instanceof Handler ? [$handlers->method] : array_keys($handlers);
            if (in_array('GET', $allow, true) && !in_array('HEAD', $allow, true)) {
                $allow[] = 'HEAD';
            }
            return new Response('Method Not Allowed', 405, allow: implode(', ', $allow));
        }

        try {
            if ($this->cache !== null) {
                $handler = $this->cache->handler($handler);
            }
            return $handler->invoke($this, $request, $parts);
        } catch (Throwable $error) {
            return self::failure($error);
        }
    }

    private static function failure(Throwable $error): Response
    {
        error_log('Cicada: ' . $error::class);
        return new Response('Internal Server Error', 500);
    }

    /** Read the current HTTP request, dispatch it and send the response. Call once at the entry point. */
    public function run(): void
    {
        try {
            $response = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > Request::MAX_BODY
                ? new Response('Content Too Large', 413)
                : $this->handle(Request::fromGlobals());
        } catch (Throwable $error) {
            $response = self::failure($error);
        }
        $response->send($_SERVER['REQUEST_METHOD'] === 'HEAD');
    }
}
