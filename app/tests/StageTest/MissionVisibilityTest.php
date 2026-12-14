<?php

declare(strict_types=1);

namespace App\Tests\StageTest;

use App\Entity\CompteEntreprise;
use App\Entity\Mission;
use PHPUnit\Framework\TestCase;

final class MissionVisibilityTest extends TestCase
{
    public function testPublishedMissionFromApprovedCompanyIsVisibleUntilDeadline(): void
    {
        $mission = $this->mission(Mission::STATUS_PUBLISHED, CompteEntreprise::STATUS_APPROVED, new \DateTimeImmutable('today'));
        self::assertTrue($mission->isPubliclyVisible());
    }

    public function testExpiredDeadlineHidesPublishedMission(): void
    {
        $mission = $this->mission(Mission::STATUS_PUBLISHED, CompteEntreprise::STATUS_APPROVED, new \DateTimeImmutable('yesterday'));
        self::assertFalse($mission->isPubliclyVisible());
    }

    public function testPendingCompanyHidesPublishedMission(): void
    {
        $mission = $this->mission(Mission::STATUS_PUBLISHED, CompteEntreprise::STATUS_PENDING, new \DateTimeImmutable('+3 days'));
        self::assertFalse($mission->isPubliclyVisible());
    }

    public function testDraftIsNotPublicEvenWithApprovedCompany(): void
    {
        $mission = $this->mission(Mission::STATUS_DRAFT, CompteEntreprise::STATUS_APPROVED, new \DateTimeImmutable('+3 days'));
        self::assertFalse($mission->isPubliclyVisible());
    }

    private function mission(string $status, string $companyStatus, \DateTimeImmutable $deadline): Mission
    {
        $company = (new \ReflectionClass(CompteEntreprise::class))->newInstanceWithoutConstructor();
        $companyStatusProperty = new \ReflectionProperty($company, 'statut');
        $companyStatusProperty->setAccessible(true);
        $companyStatusProperty->setValue($company, $companyStatus);

        $mission = (new \ReflectionClass(Mission::class))->newInstanceWithoutConstructor();
        foreach (['statut' => $status, 'compteEntreprise' => $company, 'dateLimiteReponse' => $deadline] as $propertyName => $value) {
            $property = new \ReflectionProperty($mission, $propertyName);
            $property->setAccessible(true);
            $property->setValue($mission, $value);
        }
        return $mission;
    }
}
