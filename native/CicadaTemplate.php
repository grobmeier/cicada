<?php
declare(strict_types=1);

namespace Cicada;

use InvalidArgumentException;
use RuntimeException;

final readonly class PhpTemplates implements TemplateRenderer
{
    private string $root;

    public function __construct(string $directory)
    {
        $root = realpath($directory);
        if ($directory === '' || $root === false || !is_dir($root)) {
            throw new InvalidArgumentException('Expected an existing template directory.');
        }
        $this->root = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    }

    public function render(string $name, array $data = []): Response
    {
        if (!preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z~', $name)) {
            throw new InvalidArgumentException('Invalid template name.');
        }

        $file = realpath($this->root . $name . '.php');
        if ($file === false || !str_starts_with($file, $this->root) || !is_file($file) || !is_readable($file)) {
            throw new RuntimeException('Template unavailable.');
        }

        $level = ob_get_level();
        if (!ob_start()) {
            throw new RuntimeException('Cannot start the template buffer.');
        }
        try {
            self::includeView($file, $data);
            if (ob_get_level() !== $level + 1) {
                throw new RuntimeException('Unbalanced template output buffers.');
            }
            return Response::html(ob_get_clean());
        } finally {
            // Discard partial output if a view throws. Preserve the caller's buffers.
            while (ob_get_level() > $level) {
                if (!ob_end_clean()) {
                    break;
                }
            }
        }
    }

    private static function includeView(string $file, array $data): void
    {
        $e = static fn(string|int|float $value): string =>
            htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        require $file;
    }
}
