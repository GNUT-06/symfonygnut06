<?php

declare(strict_types=1);

namespace App\Tests\StageTest;

use App\Entity\CompteEntreprise;
use App\Entity\Mission;
use PHPUnit\Framework\TestCase;

final class MissionWorkflowTest extends TestCase
{
    public function testPublishedMissionExpiresAfterItsDeadline(): void
    {
        $mission = $this->mission(Mission::STATUS_PUBLISHED, new \DateTimeImmutable('yesterday'));
        $mission->expire();
        self::assertSame(Mission::STATUS_EXPIRED, $mission->getStatut());
    }

    public function testMissionDoesNotExpireOnItsDeadline(): void
    {
        $mission = $this->mission(Mission::STATUS_PUBLISHED, new \DateTimeImmutable('today'));
        $this->expectException(\DomainException::class);
        $mission->expire();
    }

    public function testMissionWithoutDeadlineDoesNotExpire(): void
    {
        $mission = $this->mission(Mission::STATUS_PUBLISHED, null);
        $this->expectException(\DomainException::class);
        $mission->expire();
    }

    public function testDraftCannotExpireEvenWithAnOldDeadline(): void
    {
        $mission = $this->mission(Mission::STATUS_DRAFT, new \DateTimeImmutable('yesterday'));
        $this->expectException(\DomainException::class);
        $mission->expire();
    }

    public function testPendingMissionCanBeReturnedForCorrection(): void
    {
        $mission = $this->mission(Mission::STATUS_PENDING);
        $mission->requestCorrection();
        self::assertSame(Mission::STATUS_CORRECTION, $mission->getStatut());
    }

    public function testPublishedMissionCannotBeReturnedForCorrection(): void
    {
        $mission = $this->mission(Mission::STATUS_PUBLISHED);
        $this->expectException(\DomainException::class);
        $mission->requestCorrection();
    }

    public function testPublishedMissionCanBeWithdrawn(): void
    {
        $mission = $this->mission(Mission::STATUS_PUBLISHED);
        $mission->withdraw();
        self::assertSame(Mission::STATUS_WITHDRAWN, $mission->getStatut());
    }

    public function testPendingMissionCannotBeWithdrawn(): void
    {
        $mission = $this->mission(Mission::STATUS_PENDING);
        $this->expectException(\DomainException::class);
        $mission->withdraw();
    }

    public function testPendingMissionCanBePublishedForAnApprovedCompany(): void
    {
        $company = $this->company(CompteEntreprise::STATUS_APPROVED);
        $mission = $this->mission(Mission::STATUS_PENDING, new \DateTimeImmutable('+3 days'), $company);
        $mission->publish();
        self::assertSame(Mission::STATUS_PUBLISHED, $mission->getStatut());
    }

    public function testPendingMissionCannotBePublishedForPendingCompany(): void
    {
        $company = $this->company(CompteEntreprise::STATUS_PENDING);
        $mission = $this->mission(Mission::STATUS_PENDING, new \DateTimeImmutable('+3 days'), $company);
        $this->expectException(\DomainException::class);
        $mission->publish();
    }

    private function mission(string $status, ?\DateTimeImmutable $deadline = null, ?CompteEntreprise $company = null): Mission
    {
        $mission = (new \ReflectionClass(Mission::class))->newInstanceWithoutConstructor();
        $this->setProperty($mission, 'statut', $status);
        $this->setProperty($mission, 'dateLimiteReponse', $deadline);
        if ($company !== null) {
            $this->setProperty($mission, 'compteEntreprise', $company);
        }
        return $mission;
    }

    private function company(string $status): CompteEntreprise
    {
        $company = (new \ReflectionClass(CompteEntreprise::class))->newInstanceWithoutConstructor();
        $this->setProperty($company, 'statut', $status);
        return $company;
    }

    private function setProperty(object $object, string $name, $value): void
    {
        $property = new \ReflectionProperty($object, $name);
        $property->setAccessible(true);
        $property->setValue($object, $value);
    }
}
