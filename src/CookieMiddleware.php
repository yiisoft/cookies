<?php

declare(strict_types=1);

namespace Yiisoft\Cookies;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Validates and decrypts the values of the request cookie parameters,
 * encrypts and signs the values of the response `Set-Cookie` headers.
 *
 * @deprecated Use {@see CookieProtectionMiddleware} instead. Will be removed in the next major version.
 */
final class CookieMiddleware implements MiddlewareInterface
{
    public const ENCRYPT = CookieProtectionMiddleware::ENCRYPT;
    public const SIGN = CookieProtectionMiddleware::SIGN;

    private CookieProtectionMiddleware $middleware;

    /**
     * @param LoggerInterface $logger The logger instance.
     * @param CookieEncryptor $encryptor The encryptor instance.
     * @param CookieSigner $signer The signer instance.
     * @param string[] $cookiesSettings The array keys are cookie name patterns, and values are constant values
     * of {@see ENCRYPT} or {@see SIGN}. See {@see CookieProtectionMiddleware::__construct()}.
     */
    public function __construct(
        LoggerInterface $logger,
        CookieEncryptor $encryptor,
        CookieSigner $signer,
        array $cookiesSettings = []
    ) {
        $this->middleware = new CookieProtectionMiddleware($logger, $encryptor, $signer, $cookiesSettings);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $this->middleware->process($request, $handler);
    }
}
