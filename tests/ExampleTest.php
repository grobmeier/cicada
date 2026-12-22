<?php
declare(strict_types=1);

namespace Cicada\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ExampleTest extends TestCase
{
    public function testComposerExample(): void
    {
        $app = require dirname(__DIR__) . '/examples/composer/app.php';

        $hello = $app->handle(Request::create('/hello/Ivan'));
        self::assertSame(200, $hello->getStatusCode());
        self::assertSame('Hello Ivan', $hello->getContent());
        self::assertSame('Cicada', $hello->headers->get('X-Greeting'));

        $invalid = $app->handle(Request::create('/hello/anonymous'));
        self::assertSame(422, $invalid->getStatusCode());
        self::assertSame('Choose a name.', $invalid->getContent());
        self::assertFalse($invalid->headers->has('X-Greeting'));

        $app->get('/error', static fn() => throw new \RuntimeException('private detail'));
        $failure = $app->handle(Request::create('/error'));
        self::assertSame(500, $failure->getStatusCode());
        self::assertSame('Request failed.', $failure->getContent());
        self::assertSame(404, $app->handle(Request::create('/missing'))->getStatusCode());
    }
}
