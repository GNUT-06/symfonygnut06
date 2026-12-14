<?php

declare(strict_types=1);

namespace App\Tests\StageTest;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PublicMissionTest extends WebTestCase
{
    public function testPublicMissionListIsAccessible(): void
    {
        $client = static::createClient();

        $client->request('GET', '/missions');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('body');
    }

    public function testNonexistentMissionReturns404(): void
    {
        $client = static::createClient();

        $client->request('GET', '/missions/999999999');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testSearchWithSpecialCharacters(): void
    {
        $client = static::createClient();

        foreach (['%', '_', 'test%_', 'Symfony'] as $search) {
            $client->request(
                'GET',
                '/missions?' . http_build_query(['q' => $search])
            );

            $this->assertResponseIsSuccessful();
        }
    }

    public function testMissionFiltersAndSorting(): void
    {
        $client = static::createClient();

        $filters = [
            'q' => 'développement',
            'modalites' => ['distance'],
            'tri' => 'date_limite',
            'page' => 1,
        ];

        $client->request(
            'GET',
            '/missions?' . http_build_query($filters)
        );

        $this->assertResponseIsSuccessful();
    }
}