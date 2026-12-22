<?php
declare(strict_types=1);

namespace Cicada;

use Closure;
use InvalidArgumentException;
use RuntimeException;

/** @internal Index format: ordered route keys, exact paths, then the path tree. */
final class RouteCache
{
    private const JSON = '{"cicada":1,"sum":"';
    private const PHP = "<?php\n// Cicada routes 1 ";
    private const LIMIT = 16777216;
    public const DEFAULT_PATH = __DIR__ . '/.cicada/routes.json';

    public readonly string $path;
    public ?array $table = null;
    public array $keys = [];
    public array $callbacks = [];
    public bool $ready = false;
    private array $handlers = [];

    public function __construct(
        ?string $path = null,
        private readonly bool $readOnly = false,
        private readonly bool $build = false,
    ) {
        $this->path = $path ?? self::DEFAULT_PATH;
        if (str_contains($this->path, '://') || !preg_match('/\.(json|php)$/D', $this->path)) {
            throw new InvalidArgumentException('Use a local .json or .php cache file.');
        }
        if ($build) {
            if (PHP_SAPI !== 'cli') {
                throw new RuntimeException('Build the production cache from the CLI.');
            }
            return;
        }
        if (str_ends_with($this->path, '.php')) {
            if (!$readOnly) {
                throw new InvalidArgumentException('Use readOnly: true for a PHP cache.');
            }
            // Only include a trusted build artifact from a read-only release directory.
            if (is_file($this->path) && !is_link($this->path)
                && !is_writable($this->path) && !is_writable(dirname($this->path))
                && self::payload($this->path, self::PHP, "\nreturn ", ";\n") !== null) {
                try {
                    $data = @include $this->path;
                    if (($data[0] ?? null) === 1 && self::valid($data[1] ?? null)) {
                        $this->table = $data[1];
                    }
                } catch (\Throwable) {
                    // A missing or incompatible release artifact must not block dispatch.
                }
            }
        } elseif (is_file($this->path) && !is_link($this->path)) {
            $this->table = self::readJson($this->path);
        }
    }

    private static function valid(mixed $table): bool
    {
        return is_array($table) && count($table) === 3 && is_array($table[0] ?? null)
            && is_array($table[1] ?? null) && is_array($table[2] ?? null);
    }

    public function methods(int $slot): array
    {
        $key = $this->table[0][$slot] ?? $this->keys[$slot];
        return [substr($key, 0, strpos($key, '/')) => $slot];
    }

    public function add(int|array|null &$entry, string $method, string $pattern, callable $callback): void
    {
        $slot = count($this->callbacks);
        if ($entry === null) {
            $entry = $slot;
        } else {
            $methods = is_int($entry) ? $this->methods($entry) : $entry;
            if (isset($methods[$method])) {
                throw new InvalidArgumentException("Duplicate route: $method $pattern");
            }
            $methods[$method] = $slot;
            $entry = $methods;
        }
        $this->keys[] = $method . $pattern;
        $this->callbacks[] = $callback;
        $this->ready = false;
    }

    // Only the selected route needs a parameter map or a reflected handler.
    public function handler(int $slot): Handler
    {
        if (!isset($this->handlers[$slot])) {
            $parts = explode('/', $this->table[0][$slot] ?? $this->keys[$slot]);
            $positions = [];
            foreach ($parts as $index => $part) {
                if (str_starts_with($part, '{')) {
                    $positions[substr($part, 1, -1)] = $index;
                }
            }
            $callback = $this->callbacks[$slot];
            $this->handlers[$slot] = new Handler($parts[0], $callback instanceof Closure ? $callback : $callback(...), $positions);
        }
        return $this->handlers[$slot];
    }

    public function reset(): iterable
    {
        $keys = $this->table[0];
        $callbacks = $this->callbacks;
        $this->table = null;
        $this->ready = false;
        $this->callbacks = $this->handlers = [];
        foreach ($callbacks as $slot => $callback) {
            $split = strpos($keys[$slot], '/');
            yield [substr($keys[$slot], 0, $split), substr($keys[$slot], $split), $callback];
        }
    }

    // The checksum detects partial writes and accidental corruption. Use a private directory.
    private static function payload(string $path, string $prefix, string $separator, string $suffix): ?string
    {
        $raw = @file_get_contents($path, false, null, 0, self::LIMIT + 1);
        $offset = strlen($prefix);
        if (!$raw || strlen($raw) > self::LIMIT || !str_starts_with($raw, $prefix)
            || !str_ends_with($raw, $suffix)
            || substr($raw, $offset + 8, strlen($separator)) !== $separator) {
            return null;
        }
        $body = substr($raw, $offset + 8 + strlen($separator), -strlen($suffix));
        return hash('xxh32', $body) === substr($raw, $offset, 8) ? $body : null;
    }

    private static function readJson(string $path): ?array
    {
        $body = self::payload($path, self::JSON, '","index":', "}\n");
        $table = $body === null ? null : json_decode($body, true);
        if (!is_string($table[0] ?? null)) {
            return null;
        }
        $table[0] = $table[0] === '' ? [] : explode(' ', $table[0]);
        return self::valid($table) ? $table : null;
    }

    public static function status(string $path): string
    {
        if (is_link($path)) {
            return 'foreign';
        }
        if (!file_exists($path)) {
            return 'missing';
        }
        $php = str_ends_with($path, '.php');
        $prefix = $php ? self::PHP : self::JSON;
        if (!is_file($path) || @file_get_contents($path, false, null, 0, strlen($prefix)) !== $prefix) {
            return 'foreign';
        }
        $data = $php ? self::payload($path, self::PHP, "\nreturn ", ";\n") : self::readJson($path);
        return $data === null ? 'damaged' : 'valid';
    }

    public function publish(array $index): void
    {
        if ($this->readOnly) {
            return;
        }
        try {
            if (str_ends_with($this->path, '.php')) {
                $body = var_export([1, $index], true);
                $data = self::PHP . hash('xxh32', $body) . "\nreturn " . $body . ";\n";
            } else {
                // Valid methods and route patterns cannot contain spaces.
                $index[0] = implode(' ', $index[0]);
                $body = json_encode($index, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_UNESCAPED_SLASHES);
                $data = self::JSON . hash('xxh32', $body) . '","index":' . $body . "}\n";
            }
            $this->write($data);
        } catch (RuntimeException|\JsonException $error) {
            if ($this->build) {
                throw $error;
            }
            error_log('Cicada: Cannot save the route cache.');
        }
    }

    private function write(string $data): void
    {
        $dir = dirname($this->path);
        if (strlen($data) > self::LIMIT || (!is_dir($dir) && !@mkdir($dir, $this->build ? 0755 : 0700, true) && !is_dir($dir))) {
            throw new RuntimeException('Check the cache size and directory.');
        }
        if (self::status($this->path) === 'foreign') {
            throw new RuntimeException('Refusing to replace an unrelated file or link.');
        }
        $temp = @tempnam($dir, 'cicada-');
        if ($temp === false) {
            throw new RuntimeException('Cannot create a temporary cache file.');
        }
        try {
            if (dirname($temp) !== realpath($dir) || @file_put_contents($temp, $data) !== strlen($data)
                || ($this->build && !@chmod($temp, 0644)) || !@rename($temp, $this->path)) {
                throw new RuntimeException('Cannot publish the route cache.');
            }
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }
}
