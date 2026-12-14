<?php

declare(strict_types=1);

namespace App\Tests\StageTest;

use App\Entity\ManifestationInteret;
use App\Entity\ManifestationInteretEvent;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class ManifestationInteretEventTest extends TestCase
{
    public function testEventRecordsAnAllowedActionAndActor(): void
    {
        $interest = (new \ReflectionClass(ManifestationInteret::class))->newInstanceWithoutConstructor();
        $actor = (new \ReflectionClass(User::class))->newInstanceWithoutConstructor();
        $event = new ManifestationInteretEvent($interest, $actor, ManifestationInteretEvent::ACTION_SENT);
        self::assertSame(ManifestationInteretEvent::ACTION_SENT, $event->getAction());
        self::assertSame($actor, $event->getActor());
        self::assertSame($interest, $event->getInteret());
        self::assertInstanceOf(\DateTimeImmutable::class, $event->getOccurredAt());
    }

    public function testResendAndWithdrawAreAccepted(): void
    {
        $interest = (new \ReflectionClass(ManifestationInteret::class))->newInstanceWithoutConstructor();
        $actor = (new \ReflectionClass(User::class))->newInstanceWithoutConstructor();
        foreach ([ManifestationInteretEvent::ACTION_RESENT, ManifestationInteretEvent::ACTION_WITHDRAWN] as $action) {
            $event = new ManifestationInteretEvent($interest, $actor, $action);
            self::assertSame($action, $event->getAction());
        }
    }

    public function testUnknownActionIsRejected(): void
    {
        $interest = (new \ReflectionClass(ManifestationInteret::class))->newInstanceWithoutConstructor();
        $actor = (new \ReflectionClass(User::class))->newInstanceWithoutConstructor();
        $this->expectException(\InvalidArgumentException::class);
        new ManifestationInteretEvent($interest, $actor, 'unknown');
    }
}
