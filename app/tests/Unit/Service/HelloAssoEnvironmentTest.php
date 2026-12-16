<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\HelloAssoApiService;
use App\Service\HelloAssoAuthService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class HelloAssoEnvironmentTest extends TestCase
{
    /** @dataProvider environments */
    public function testApiFollowsTokenEnvironment(string $apiOrigin): void
    {
        $tokenUrl = $apiOrigin . '/oauth2/token';
        $baseUri = parse_url($tokenUrl, PHP_URL_SCHEME) . '://' . parse_url($tokenUrl, PHP_URL_HOST);

        $calls = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$calls): MockResponse {
            $calls[] = [$method, $url, $options];

            return new MockResponse(json_encode(count($calls) === 1 ? [
                'access_token' => 'environment-token',
                'refresh_token' => 'refresh-token',
                'expires_in' => 3600,
            ] : ['data' => []], JSON_THROW_ON_ERROR));
        }, $baseUri);
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack = new RequestStack();
        $stack->push($request);
        $auth = new HelloAssoAuthService($stack, $client, 'test-id', 'test-secret', $tokenUrl);
        $api = new HelloAssoApiService($auth, $client);

        self::assertSame(['data' => []], $api->makeApiCall('/v5/organizations/test/forms?pageIndex=2'));
        self::assertCount(2, $calls);
        self::assertSame('POST', $calls[0][0]);
        self::assertSame($tokenUrl, $calls[0][1]);
        self::assertSame('GET', $calls[1][0]);
        self::assertSame($apiOrigin . '/v5/organizations/test/forms?pageIndex=2', $calls[1][1]);
        self::assertSame(['authorization: Bearer environment-token'], $calls[1][2]['normalized_headers']['authorization']);
    }

    /** @return iterable<string, array{string}> */
    public static function environments(): iterable
    {
        yield 'production' => ['https://api.helloasso.com'];
        yield 'sandbox' => ['https://api.helloasso-sandbox.com'];
    }
}
