<?php

declare(strict_types=1);

namespace App\Tests\StageTest;

use App\Controller\MissionInterestController;
use PHPUnit\Framework\TestCase;

final class MissionInterestQuotaConfigurationTest extends TestCase
{
    public function testValidQuotaValuesAreStoredWithoutSilentConversion(): void
    {
        foreach ([1, 5, 100] as $expected) {
            $controller = new MissionInterestController((string) $expected);
            $property = new \ReflectionProperty($controller, 'maxPerDay');
            $property->setAccessible(true);
            self::assertSame($expected, $property->getValue($controller));
        }
    }

    public function testInvalidQuotaValuesAreRejected(): void
    {
        foreach (['0', '-1', '101', 'abc', '5.5', ''] as $invalid) {
            try {
                new MissionInterestController($invalid);
                self::fail('Le quota invalide « ' . $invalid . ' » a été accepté.');
            } catch (\InvalidArgumentException $exception) {
                self::assertStringContainsString('GNUT_INTEREST_MAX_PER_DAY', $exception->getMessage());
            }
        }
    }
}
