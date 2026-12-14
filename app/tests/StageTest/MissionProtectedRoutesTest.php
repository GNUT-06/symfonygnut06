<?php

declare(strict_types=1);

namespace App\Tests\StageTest;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MissionProtectedRoutesTest extends WebTestCase
{
    public function testAnonymousCannotAccessEnterpriseRegistration(): void
    {
        $this->assertProtectedForAnonymous('GET', '/entreprise/compte/inscription');
    }

    public function testAnonymousCannotViewEnterpriseAccountStatus(): void
    {
        $this->assertProtectedForAnonymous('GET', '/entreprise/compte/statut');
    }

    public function testAnonymousCannotAccessEnterpriseMissions(): void
    {
        $this->assertProtectedForAnonymous('GET', '/entreprise/missions');
    }

    public function testAnonymousCannotAccessAdministrativeModeration(): void
    {
        $this->assertProtectedForAnonymous('GET', '/admin/missions');
    }

    public function testAnonymousCannotPostAdministrativeDecision(): void
    {
        $this->assertProtectedForAnonymous('POST', '/admin/missions/999999999/publier');
    }

    public function testAnonymousCannotViewTihInterests(): void
    {
        $this->assertProtectedForAnonymous('GET', '/mes-interets');
    }

    public function testAnonymousCannotSubmitTihInterest(): void
    {
        $this->assertProtectedForAnonymous('GET', '/missions/999999999/interet');
    }

    private function assertProtectedForAnonymous(string $method, string $url): void
    {
        $client = self::createClient();
        $client->request($method, $url);
        self::assertContains(
            $client->getResponse()->getStatusCode(),
            [301, 302, 303, 307, 308, 401, 403],
            sprintf('La route %s %s ne doit pas être accessible sans authentification.', $method, $url)
        );
    }
}
