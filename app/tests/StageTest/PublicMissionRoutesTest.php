<?php

declare(strict_types=1);

namespace App\Tests\StageTest;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PublicMissionRoutesTest extends WebTestCase
{
    public function testMissionListIsAccessible(): void
    {
        $client = self::createClient();
        $client->request('GET', '/missions');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('body');
        self::assertStringContainsString('no-store', $client->getResponse()->headers->get('Cache-Control', ''));
    }

    public function testNonexistentMissionReturns404(): void
    {
        $client = self::createClient();
        $client->request('GET', '/missions/999999999');
        self::assertResponseStatusCodeSame(404);
    }

    public function testSpecialCharactersDoNotProduceServerError(): void
    {
        $client = self::createClient();
        foreach (['%', '_', '!', 'test%_', 'Symfony'] as $word) {
            $client->request('GET', '/missions?' . http_build_query(['q' => $word]));
            self::assertResponseIsSuccessful();
        }
    }

    public function testCombinationOfFiltersAndSortingIsAccessible(): void
    {
        $client = self::createClient();
        $client->request('GET', '/missions?' . http_build_query([
            'q' => 'développement', 'domaines' => ['informatique'], 'zones' => ['Nice'],
            'modalites' => ['distance'], 'competences' => ['9999999'],
            'dateDebut' => '2026-12-01', 'tri' => 'date_limite', 'page' => 99999,
        ]));
        self::assertResponseIsSuccessful();
    }

    public function testInvalidPageAndDateDoNotProduceServerError(): void
    {
        $client = self::createClient();
        $client->request('GET', '/missions?' . http_build_query(['page' => 'non-numerique', 'dateDebut' => '2026-02-31']));
        self::assertResponseIsSuccessful();
    }
}
