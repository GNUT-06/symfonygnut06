<?php
// Service HelloAssoApiService
namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

class HelloAssoApiService
{
    private HttpClientInterface $client;
    private HelloAssoAuthService $helloAssoAuthService;

    public function __construct(HelloAssoAuthService $helloAssoAuthService, HttpClientInterface $client)
    {
        $this->client = $client;
        $this->helloAssoAuthService = $helloAssoAuthService;
    }

/**
 * @param array<mixed> $headers
 */
    public function makeApiCall(string $url, array $headers = [], string $method = 'GET'): mixed
    {
        try {
            $bearerToken = $this->helloAssoAuthService->getToken();
            $headers['authorization'] = 'Bearer ' . $bearerToken;
            $response = $this->client->request($method, $url, [
                'headers' => $headers,
            ]);
            return $response->toArray();
        } catch (\Exception $e) {
            // Gérer l'exception ou la logger
            // return $e;
            return false;
        }
    }
    // Autres méthodes pour interagir avec l'API HelloAsso...
}