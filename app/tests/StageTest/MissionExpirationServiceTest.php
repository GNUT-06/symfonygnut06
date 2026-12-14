<?php

declare(strict_types=1);

namespace App\Tests\StageTest;

use App\Entity\Mission;
use App\Service\MissionExpirationService;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MissionExpirationServiceTest extends KernelTestCase
{
    public function testExpiredPublishedMissionsAreUpdatedWithinARolledBackTransaction(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        self::assertSame('test', $container->getParameter('kernel.environment'));
        $entityManager = $container->get(EntityManagerInterface::class);
        $connection = $entityManager->getConnection();
        $today = new \DateTimeImmutable('today');

        $countQuery = $entityManager->getRepository(Mission::class)
            ->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->where('m.statut = :status')
            ->andWhere('m.dateLimiteReponse < :today')
            ->setParameter('status', Mission::STATUS_PUBLISHED)
            ->setParameter('today', $today, Types::DATE_IMMUTABLE);

        $connection->beginTransaction();
        try {
            $before = (int) $countQuery->getQuery()->getSingleScalarResult();
            $updated = $container->get(MissionExpirationService::class)->expireOutdatedMissions();
            self::assertSame($before, $updated);
            self::assertSame(0, (int) $countQuery->getQuery()->getSingleScalarResult());
        } finally {
            $connection->rollBack();
            $entityManager->clear();
        }
    }
}
