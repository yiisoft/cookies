<?php

declare(strict_types=1);

namespace Yiisoft\Cookies\Tests;

use HttpSoft\Message\Response;
use HttpSoft\Message\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\Cookies\Cookie;
use Yiisoft\Cookies\CookieEncryptor;
use Yiisoft\Cookies\CookieMiddleware;
use Yiisoft\Cookies\CookieProtectionMiddleware;
use Yiisoft\Cookies\CookieSigner;
use Yiisoft\Test\Support\Log\SimpleLogger;

/**
 * @deprecated Tests for deprecated {@see CookieMiddleware}.
 */
final class CookieMiddlewareTest extends TestCase
{
    private const SECRET_KEY = '0my1xVkjCJnD_q1yr6lUxcAdpDlTMwiU';

    public function testConstants(): void
    {
        $this->assertSame(CookieProtectionMiddleware::ENCRYPT, CookieMiddleware::ENCRYPT);
        $this->assertSame(CookieProtectionMiddleware::SIGN, CookieMiddleware::SIGN);
    }

    public function testProcess(): void
    {
        $encryptor = new CookieEncryptor(self::SECRET_KEY);
        $signer = new CookieSigner(self::SECRET_KEY);
        $encrypted = $encryptor->encrypt(new Cookie('encrypted', 'value'));
        $middleware = new CookieMiddleware(
            new SimpleLogger(),
            $encryptor,
            $signer,
            ['encrypted' => CookieMiddleware::ENCRYPT, 'signed' => CookieMiddleware::SIGN],
        );
        $handler = new class implements RequestHandlerInterface {
            public array $cookieParams = [];

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->cookieParams = $request->getCookieParams();
                return (new Cookie('signed', 'value'))->addToResponse(new Response());
            }
        };

        $response = $middleware->process(
            (new ServerRequest())->withCookieParams([$encrypted->getName() => $encrypted->getValue()]),
            $handler,
        );

        $this->assertSame(['encrypted' => 'value'], $handler->cookieParams);
        $signed = Cookie::fromCookieString($response->getHeaderLine('set-cookie'));
        $this->assertSame('value', $signer->validate($signed)->getValue());
    }
}
