<?php

declare(strict_types=1);

namespace Yiisoft\Cookies\Tests;

use HttpSoft\Message\Response;
use HttpSoft\Message\ServerRequest;
use HttpSoft\Message\StreamFactory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Yiisoft\Cookies\Cookie;
use Yiisoft\Cookies\CookieEncryptor;
use Yiisoft\Cookies\CookieProtectionMiddleware;
use Yiisoft\Cookies\CookieSigner;
use Yiisoft\Test\Support\Log\SimpleLogger;

use function rtrim;

final class CookieProtectionMiddlewareTest extends TestCase
{
    private const SECRET_KEY = '0my1xVkjCJnD_q1yr6lUxcAdpDlTMwiU';

    private CookieEncryptor $encryptor;
    private CookieSigner $signer;
    private SimpleLogger $logger;

    protected function setUp(): void
    {
        $this->encryptor = new CookieEncryptor(self::SECRET_KEY);
        $this->signer = new CookieSigner(self::SECRET_KEY);
        $this->logger = new SimpleLogger();
    }

    public function testProcess(): void
    {
        $encryption = new Cookie('encrypted', 'value');
        $encrypted = $this->encryptor->encrypt($encryption);
        $signature = new Cookie('signed', 'value');
        $signed = $this->signer->sign($signature);
        $request = $this->createServerRequest([
            'name' => 'value',
            $encrypted->getName() => $encrypted->getValue(),
            $signed->getName() => $signed->getValue(),
        ]);
        $middleware = $this->createCookieProtectionMiddleware([
            'encrypted' => CookieProtectionMiddleware::ENCRYPT,
            'signed' => CookieProtectionMiddleware::SIGN,
        ]);
        $response = $middleware->process($request, $this->createRequestHandler([$encryption, $signature]));
        $content = $response
            ->getBody()
            ->getContents();

        $this->assertTrue($this->encryptor->isEncrypted(Cookie::fromCookieString($response->getHeader('set-cookie')[0])));
        $this->assertTrue($this->signer->isSigned(Cookie::fromCookieString($response->getHeader('set-cookie')[1])));
        $this->assertSame((string) $signed, $response->getHeader('set-cookie')[1]);
        $this->assertSame('name:value,encrypted:value,signed:value', $content);
        $this->assertEmpty($this->logger->getMessages());
    }

    public function testProcessWithAlreadyEncodingResponseHeaderValues(): void
    {
        $encrypted = $this->encryptor->encrypt(new Cookie('encrypted', 'value'));
        $signed = $this->signer->sign(new Cookie('signed', 'value'));
        $request = $this->createServerRequest([
            'name' => 'value',
            $encrypted->getName() => $encrypted->getValue(),
            $signed->getName() => $signed->getValue(),
            'name2' => 'value2',
        ]);
        $middleware = $this->createCookieProtectionMiddleware([
            'encrypted' => CookieProtectionMiddleware::ENCRYPT,
            'signed' => CookieProtectionMiddleware::SIGN,
        ]);
        $response = $middleware->process($request, $this->createRequestHandler([$encrypted, $signed]));
        $content = $response
            ->getBody()
            ->getContents();

        $this->assertSame([(string) $encrypted, (string) $signed], $response->getHeader('set-cookie'));
        $this->assertSame('name:value,encrypted:value,signed:value,name2:value2', $content);
        $this->assertEmpty($this->logger->getMessages());
    }

    public function testProcessWithNamePatternsIsEmpty(): void
    {
        $cookie = new Cookie('name', 'value');
        $request = $this->createServerRequest([$cookie->getName() => $cookie->getValue()]);
        $middleware = $this->createCookieProtectionMiddleware();
        $response = $middleware->process($request, $this->createRequestHandler([$cookie]));
        $content = $response
            ->getBody()
            ->getContents();

        $this->assertSame([(string) $cookie], $response->getHeader('set-cookie'));
        $this->assertSame('name:value', $content);
        $this->assertEmpty($this->logger->getMessages());
    }

    public function testProcessWithNamePatternsAreMissingInRequest(): void
    {
        $cookie = new Cookie('name', 'value');
        $request = $this->createServerRequest([$cookie->getName() => $cookie->getValue()]);
        $middleware = $this->createCookieProtectionMiddleware(['encrypted' => CookieProtectionMiddleware::ENCRYPT]);
        $response = $middleware->process($request, $this->createRequestHandler([$cookie]));
        $content = $response
            ->getBody()
            ->getContents();

        $this->assertSame([(string) $cookie], $response->getHeader('set-cookie'));
        $this->assertSame('name:value', $content);
        $this->assertEmpty($this->logger->getMessages());
    }

    public function testProcessWithCookieParamsAndNamePatternsIsEmpty(): void
    {
        $middleware = $this->createCookieProtectionMiddleware();
        $response = $middleware->process($this->createServerRequest(), $this->createRequestHandler());
        $content = $response
            ->getBody()
            ->getContents();

        $this->assertSame([], $response->getHeader('set-cookie'));
        $this->assertSame('', $content);
        $this->assertEmpty($this->logger->getMessages());
    }

    public function testProcessWithCookieValueIsTamperedWith(): void
    {
        $cookie = $this->encryptor->encrypt(new Cookie('name', 'value'));
        $request = $this->createServerRequest([$cookie->getName() => "{$cookie->getValue()}."]);
        $middleware = $this->createCookieProtectionMiddleware(['name' => CookieProtectionMiddleware::ENCRYPT]);
        $response = $middleware->process($request, $this->createRequestHandler());
        $content = $response
            ->getBody()
            ->getContents();

        $this->assertSame([], $response->getHeader('set-cookie'));
        $this->assertSame('', $content);
        $this->assertSame(
            'The "name" cookie value was tampered with.',
            $this->logger->getMessages()[0]['message'],
        );
        $this->assertArrayHasKey('exception', $this->logger->getMessages()[0]['context']);
        $this->assertInstanceOf(
            RuntimeException::class,
            $this->logger->getMessages()[0]['context']['exception'],
        );
    }

    public function testProcessWithNotStringCookieParams(): void
    {
        $request = $this->createServerRequest([
            'test' => '42',
            7 => 'hello',
            'world' => 42,
        ]);
        $middleware = $this->createCookieProtectionMiddleware();
        $response = $middleware->process($request, $this->createRequestHandler());

        $this->assertSame(
            'test:42',
            $response
                ->getBody()
                ->getContents(),
        );
    }

    private function createCookieProtectionMiddleware(array $patterns = []): CookieProtectionMiddleware
    {
        return new CookieProtectionMiddleware($this->logger, $this->encryptor, $this->signer, $patterns);
    }

    private function createServerRequest(array $cookieParams = []): ServerRequestInterface
    {
        return (new ServerRequest())->withCookieParams($cookieParams);
    }

    private function createRequestHandler(array $cookies = []): RequestHandlerInterface
    {
        return new class ($cookies) implements RequestHandlerInterface {
            private array $cookies;

            public function __construct(array $cookies)
            {
                $this->cookies = $cookies;
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $content = '';

                foreach ($request->getCookieParams() as $name => $value) {
                    $content .= "{$name}:{$value},";
                }

                $stream = (new StreamFactory())->createStream(rtrim($content, ','));
                $response = (new Response())->withBody($stream);

                foreach ($this->cookies as $cookie) {
                    $response = $cookie->addToResponse($response);
                }

                return $response;
            }
        };
    }
}
