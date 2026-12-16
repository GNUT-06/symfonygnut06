<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\AssoRecommander;
use App\Service\AssoRecommanderService;
use App\Service\HelloAssoApiService;
use App\Service\HelloAssoAuthService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class HelloAssoFailureTest extends TestCase
{
    public function testAuthenticationFailureDoesNotSendAnApiRequest(): void
    {
        $auth = $this->createMock(HelloAssoAuthService::class);
        $auth->expects(self::once())->method('getToken')->willThrowException(new \RuntimeException('Authentication failed'));
        $client = $this->createMock(HttpClientInterface::class);
        $client->expects(self::never())->method('request');

        self::assertFalse((new HelloAssoApiService($auth, $client))->makeApiCall('/v5/organizations/test'));
    }

    /** @dataProvider invalidResponses */
    public function testFailedUpdatePreservesAssociation(mixed $response): void
    {
        $api = $this->createMock(HelloAssoApiService::class);
        $api->expects(self::once())->method('makeApiCall')->with('/v5/organizations/test')->willReturn($response);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');
        $entityManager->expects(self::never())->method('flush');
        $association = new AssoRecommander();
        $association->setOrganizationSlug('test');
        $association->setName('Existing association');
        $updatedAt = new \DateTime('2026-01-01');
        $association->setUpdatedAt($updatedAt);

        $result = (new AssoRecommanderService($api, $entityManager))->updateAssoRecommanderFromApi($association);

        self::assertSame('Impossible de récupérer les données HelloAsso pour le moment.', $result);
        self::assertSame('Existing association', $association->getName());
        self::assertSame($updatedAt, $association->getUpdatedAt());
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalidResponses(): iterable
    {
        yield 'API failure' => [false];
        yield 'empty response' => [[]];
        yield 'unexpected response' => ['invalid'];
    }
}
