<?php

namespace App\Service;

use App\Entity\Mission;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final class MissionExpirationService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager
    ) {
    }

    public function expireOutdatedMissions(): int
    {
        $today = new \DateTimeImmutable('today');

        $missions = $this->entityManager
            ->getRepository(Mission::class)
            ->createQueryBuilder('m')
            ->where('m.statut = :statut')
            ->andWhere('m.dateLimiteReponse < :today')
            ->setParameter('statut', Mission::STATUS_PUBLISHED)
            ->setParameter('today', $today, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        foreach ($missions as $mission) {
            $mission->expire();
        }

        if (count($missions) > 0) {
            $this->entityManager->flush();
        }

        return count($missions);
    }
}