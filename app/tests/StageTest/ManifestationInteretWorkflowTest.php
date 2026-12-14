<?php

declare(strict_types=1);

namespace App\Tests\StageTest;

use App\Entity\ManifestationInteret;
use App\Entity\Mission;
use App\Entity\Tih;
use PHPUnit\Framework\TestCase;

final class ManifestationInteretWorkflowTest extends TestCase
{
    public function testNewInterestIsActiveAndContainsOnlySharedContactDetails(): void
    {
        $interest = $this->interest(null);
        self::assertTrue($interest->isActive());
        self::assertNull($interest->getProfessionalPhone());
        self::assertTrue($interest->isTransmissionAgreed());
        self::assertSame(ManifestationInteret::CONSENT_VERSION, $interest->getConsentVersion());
    }

    public function testWithdrawMakesInterestInactive(): void
    {
        $interest = $this->interest('0600000000');
        $interest->withdraw();
        self::assertFalse($interest->isActive());
        self::assertNotNull($interest->getWithdrawnAt());
    }

    public function testCannotWithdrawTwice(): void
    {
        $interest = $this->interest(null);
        $interest->withdraw();
        $this->expectException(\DomainException::class);
        $interest->withdraw();
    }

    public function testCannotResendActiveInterest(): void
    {
        $interest = $this->interest(null);
        $this->expectException(\DomainException::class);
        $interest->resend('Second message', 'Camille Test', 'camille@example.test', null);
    }

    public function testWithdrawnInterestCanBeResent(): void
    {
        $interest = $this->interest(null);
        $interest->withdraw();
        $interest->resend('Second message', 'Camille Test', 'camille@example.test', '0600000000');
        self::assertTrue($interest->isActive());
        self::assertSame('Second message', $interest->getMessage());
        self::assertSame('0600000000', $interest->getProfessionalPhone());
        self::assertNull($interest->getWithdrawnAt());
    }

    public function testBlankSharedPhoneIsStoredAsNull(): void
    {
        $interest = $this->interest(' ');
        self::assertNull($interest->getProfessionalPhone());
    }

    private function interest(?string $phone): ManifestationInteret
    {
        return new ManifestationInteret(
            (new \ReflectionClass(Mission::class))->newInstanceWithoutConstructor(),
            (new \ReflectionClass(Tih::class))->newInstanceWithoutConstructor(),
            'Premier message',
            'Camille Test',
            'camille@example.test',
            $phone
        );
    }
}
