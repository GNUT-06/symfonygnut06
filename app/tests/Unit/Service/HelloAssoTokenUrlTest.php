<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\HelloAssoAuthService;
use App\Service\TokenManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class HelloAssoTokenUrlTest extends TestCase
{
    /** @dataProvider tokenCases */
    public function testConfiguredUrlAndAuthentication(string $url, bool $refresh, bool $legacy): void
    {
        $session = new Session(new MockArraySessionStorage());
        if ($refresh) {
            $session->set('refresh_token', 'previous-refresh');
            $session->set('expirationRefreshToken', new \DateTime('+1 day'));
        }
        $expected = ['grant_type' => $refresh ? 'refresh_token' : 'client_credentials', 'client_id' => 'test-client'];
        $expected[$refresh ? 'refresh_token' : 'client_secret'] = $refresh ? 'previous-refresh' : 'test-secret';
        $requests = 0;
        $client = new MockHttpClient(function (string $method, string $actualUrl, array $options) use ($url, $expected, &$requests): MockResponse {
            ++$requests;
            self::assertSame('POST', $method);
            self::assertSame($url, $actualUrl);
            parse_str($options['body'], $body);
            self::assertSame($expected, $body);

            return new MockResponse(json_encode([
                'access_token' => 'new-access',
                'refresh_token' => 'new-refresh',
                'expires_in' => 3600,
                'refresh_expires_in' => 86400,
            ], JSON_THROW_ON_ERROR));
        });

        if ($legacy) {
            $service = new TokenManager($client, $session, 'test-client', 'test-secret', $url);
            self::assertTrue($service->checkAndUpdateToken());
            self::assertTrue($service->checkAndUpdateToken());
        } else {
            $request = new Request();
            $request->setSession($session);
            $stack = new RequestStack();
            $stack->push($request);
            $service = new HelloAssoAuthService($stack, $client, 'test-client', 'test-secret', $url);
            self::assertSame('new-access', $service->getToken());
            $service->getToken(); // Le compteur vérifie la réutilisation du token.
        }

        self::assertSame(1, $requests);
        self::assertSame('new-access', $session->get('bearer_token'));
        self::assertSame('new-refresh', $session->get('refresh_token'));
        self::assertGreaterThan(new \DateTime(), $session->get('expiration_token'));
    }

    /** @return iterable<int, array{string, bool, bool}> */
    public static function tokenCases(): iterable
    {
        foreach (['https://api.helloasso.com/oauth2/token', 'https://api.helloasso-sandbox.com/oauth2/token'] as $url) {
            foreach ([false, true] as $refresh) {
                foreach ([false, true] as $legacy) {
                    yield [$url, $refresh, $legacy];
                }
            }
        }
    }
}
