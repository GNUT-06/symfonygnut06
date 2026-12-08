<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\CompteEntreprise;
use App\Entity\Mission;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

final class MissionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Mission::class);
    }

    public function createPublicQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('m')
            ->innerJoin('m.compteEntreprise', 'c')
            ->andWhere('m.statut = :published')
            ->andWhere('c.statut = :approved')
            ->andWhere('m.dateLimiteReponse >= :today')
            ->setParameter('published', Mission::STATUS_PUBLISHED)
            ->setParameter('approved', CompteEntreprise::STATUS_APPROVED)
            ->setParameter('today', new \DateTimeImmutable('today'), Types::DATE_IMMUTABLE);
    }

    public function createFilteredPublicQueryBuilder(
        string $search,
        array $domains,
        array $zones,
        array $modalities,
        array $competenceIds,
        ?\DateTimeImmutable $startDate
    ): QueryBuilder {
        $qb = $this->createPublicQueryBuilder();

        if ($search !== '') {
            $keywords = preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            foreach (array_slice($keywords, 0, 8) as $index => $word) {
                $name = 'keyword' . $index;
                $pattern = '%' . $this->escapeLike(mb_strtolower($word)) . '%';

                $qb->andWhere("(LOWER(m.titre) LIKE :$name ESCAPE '!' OR LOWER(m.description) LIKE :$name ESCAPE '!')")
                    ->setParameter($name, $pattern);
            }
        }

        if ($domains !== []) {
            $qb->andWhere('m.domaine IN (:domains)')
                ->setParameter('domains', $domains);
        }

        if ($zones !== []) {
            $qb->andWhere('m.zone IN (:zones)')
                ->setParameter('zones', $zones);
        }

        if ($modalities !== []) {
            $qb->andWhere('m.modalite IN (:modalities)')
                ->setParameter('modalities', $modalities);
        }

        if ($competenceIds !== []) {
            $qb->innerJoin('m.competences', 'selectedCompetence')
                ->andWhere('selectedCompetence.id IN (:competenceIds)')
                ->setParameter('competenceIds', $competenceIds);
        }

        if ($startDate !== null) {
            $qb->andWhere('m.dateDebutSouhaitee >= :startDate')
                ->setParameter('startDate', $startDate, Types::DATE_IMMUTABLE);
        }

        return $qb;
    }

    public function paginatePublicMissions(
        string $search,
        array $domains,
        array $zones,
        array $modalities,
        array $competenceIds,
        ?\DateTimeImmutable $startDate,
        string $sort,
        int $requestedPage,
        int $pageSize
    ): array {
        $qb = $this->createFilteredPublicQueryBuilder(
            $search,
            $domains,
            $zones,
            $modalities,
            $competenceIds,
            $startDate
        );

        $total = (int) (clone $qb)
            ->select('COUNT(DISTINCT m.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $totalPages = max(1, (int) ceil($total / $pageSize));
        $page = min(max(1, $requestedPage), $totalPages);

        $idQuery = (clone $qb)->select(
            'DISTINCT m.id AS missionId, m.publishedAt AS publicationDate, m.dateLimiteReponse AS deadline'
        );

        if ($sort === 'date_limite') {
            $idQuery->orderBy('m.dateLimiteReponse', 'ASC');
        } else {
            $idQuery->orderBy('m.publishedAt', 'DESC');
        }

        $idRows = $idQuery
            ->addOrderBy('m.id', 'DESC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getScalarResult();

        $ids = array_map(static fn (array $row): int => (int) $row['missionId'], $idRows);
        $missions = [];

        if ($ids !== []) {
            $entities = $this->createPublicQueryBuilder()
                ->addSelect('c', 'skill')
                ->leftJoin('m.competences', 'skill')
                ->andWhere('m.id IN (:ids)')
                ->setParameter('ids', $ids)
                ->getQuery()
                ->getResult();

            $byId = [];
            foreach ($entities as $mission) {
                $byId[$mission->getId()] = $mission;
            }

            foreach ($ids as $id) {
                if (isset($byId[$id])) {
                    $missions[] = $byId[$id];
                }
            }
        }

        return [
            'missions' => $missions,
            'total' => $total,
            'page' => $page,
            'totalPages' => $totalPages,
        ];
    }

    public function findPublicById(int $id): ?Mission
    {
        $mission = $this->createPublicQueryBuilder()
            ->addSelect('c', 'skill')
            ->leftJoin('m.competences', 'skill')
            ->andWhere('m.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();

        return $mission instanceof Mission ? $mission : null;
    }

    public function findAvailablePublicDomains(): array
    {
        $rows = $this->createPublicQueryBuilder()
            ->select('DISTINCT m.domaine AS value')
            ->andWhere('m.domaine IS NOT NULL')
            ->orderBy('m.domaine', 'ASC')
            ->getQuery()
            ->getScalarResult();

        return array_column($rows, 'value');
    }

    public function findAvailablePublicZones(): array
    {
        $rows = $this->createPublicQueryBuilder()
            ->select('DISTINCT m.zone AS value')
            ->andWhere('m.zone IS NOT NULL')
            ->orderBy('m.zone', 'ASC')
            ->getQuery()
            ->getScalarResult();

        return array_column($rows, 'value');
    }

    public function paginateAdminMissions(
        string $statusFilter,
        string $search,
        int $requestedPage,
        int $pageSize
    ): array {
        $qb = $this->createQueryBuilder('m')
            ->innerJoin('m.compteEntreprise', 'c');

        if ($statusFilter === 'other') {
            $qb->andWhere('m.statut NOT IN (:mainStatuses)')
                ->setParameter('mainStatuses', [
                    Mission::STATUS_PENDING,
                    Mission::STATUS_PUBLISHED,
                    Mission::STATUS_CORRECTION,
                ]);
        } elseif (in_array($statusFilter, [
            Mission::STATUS_PENDING,
            Mission::STATUS_PUBLISHED,
            Mission::STATUS_CORRECTION,
            Mission::STATUS_DRAFT,
            Mission::STATUS_CLOSED,
            Mission::STATUS_EXPIRED,
            Mission::STATUS_WITHDRAWN,
        ], true)) {
            $qb->andWhere('m.statut = :statusFilter')
                ->setParameter('statusFilter', $statusFilter);
        }

        if ($search !== '') {
            $pattern = '%' . $this->escapeLike(mb_strtolower($search)) . '%';
            $qb->andWhere("(LOWER(m.titre) LIKE :adminSearch ESCAPE '!' OR LOWER(c.raisonSociale) LIKE :adminSearch ESCAPE '!')")
                ->setParameter('adminSearch', $pattern);
        }

        $total = (int) (clone $qb)
            ->select('COUNT(m.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $totalPages = max(1, (int) ceil($total / $pageSize));
        $page = min(max(1, $requestedPage), $totalPages);

        $missions = $qb
            ->addSelect('c')
            ->orderBy('m.createdAt', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setFirstResult(($page - 1) * $pageSize)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();

        return [
            'missions' => $missions,
            'total' => $total,
            'page' => $page,
            'totalPages' => $totalPages,
        ];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
