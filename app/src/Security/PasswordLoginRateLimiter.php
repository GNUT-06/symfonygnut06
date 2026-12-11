<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\RateLimiter\RequestRateLimiterInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\Policy\NoLimiter;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\Security\Http\RateLimiter\DefaultLoginRateLimiter;

final class PasswordLoginRateLimiter implements RequestRateLimiterInterface
{
    public function __construct(private readonly DefaultLoginRateLimiter $limiter)
    {
    }

    public function consume(Request $request): RateLimit
    {
        return $this->isPasswordLogin($request) ? $this->limiter->consume($request) : (new NoLimiter())->consume(0);
    }

    public function reset(Request $request): void
    {
        if ($this->isPasswordLogin($request)) {
            $this->limiter->reset($request);
        }
    }

    private function isPasswordLogin(Request $request): bool
    {
        return $request->isMethod('POST') && 'app_login' === $request->attributes->get('_route');
    }
}
