<?php

declare(strict_types=1);

namespace App\Tests\StageTest;

use App\Entity\Mission;
use App\Repository\MissionRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MissionRepositoryTest extends KernelTestCase
{
    private function repository(): MissionRepository
    {
        self::bootKernel();
        return self::getContainer()->get(MissionRepository::class);
    }

    public function testPublicListAndDetailShareTheirVisibilityRule(): void
    {
        $repository = $this->repository();
        $dql = $repository->createPublicQueryBuilder()->getDQL();
        self::assertStringContainsString('m.statut = :published', $dql);
        self::assertStringContainsString('c.statut = :approved', $dql);
        self::assertStringContainsString('m.dateLimiteReponse >= :today', $dql);
        self::assertNull($repository->findPublicById(-1));
    }

    public function testPercentUnderscoreAndEscapeCharacterAreLiteralInSearch(): void
    {
        $repository = $this->repository();
        $queries = ['%' => '%!%%', '_' => '%!_%', '!' => '%!!%'];

        foreach ($queries as $term => $expectedPattern) {
            $qb = $repository->createFilteredPublicQueryBuilder($term, [], [], [], [], null);
            $parameterValue = null;
            foreach ($qb->getParameters() as $parameter) {
                if ($parameter->getName() === 'keyword0') {
                    $parameterValue = $parameter->getValue();
                }
            }
            self::assertSame($expectedPattern, $parameterValue);
            self::assertStringContainsString("ESCAPE '!'", $qb->getDQL());
            self::assertNotSame('', $qb->getQuery()->getSQL());
        }
    }

    public function testPublicPaginationUsesDatabaseAndClampsInvalidPages(): void
    {
        $repository = $this->repository();
        $result = $repository->paginatePublicMissions('', [], [], [], [], null, 'publication', 999999, 12);
        self::assertIsArray($result['missions']);
        self::assertIsInt($result['total']);
        self::assertGreaterThanOrEqual(1, $result['totalPages']);
        self::assertSame($result['totalPages'], $result['page']);
        self::assertLessThanOrEqual(12, count($result['missions']));
        foreach ($result['missions'] as $mission) {
            self::assertInstanceOf(Mission::class, $mission);
            self::assertTrue($mission->isPubliclyVisible());
        }
    }

    public function testFiltersAndDeadlineSortExecuteCorrectly(): void
    {
        $repository = $this->repository();
        $result = $repository->paginatePublicMissions(
            'Symfony', ['inconnu'], ['zone-inconnue'], [Mission::MODALITY_REMOTE], [99999999],
            new \DateTimeImmutable('+2 days'), 'date_limite', 1, 12
        );
        self::assertSame(0, $result['total']);
        self::assertSame([], $result['missions']);
    }

    public function testAvailableDomainsAndZonesAreArrays(): void
    {
        $repository = $this->repository();
        self::assertIsArray($repository->findAvailablePublicDomains());
        self::assertIsArray($repository->findAvailablePublicZones());
    }

    public function testAdministrativePaginationAndStatusFilter(): void
    {
        $repository = $this->repository();
        foreach (['all', Mission::STATUS_PENDING, Mission::STATUS_PUBLISHED, 'other'] as $status) {
            $result = $repository->paginateAdminMissions($status, '', 1, 12);
            self::assertIsInt($result['total']);
            self::assertSame(1, $result['page']);
            self::assertLessThanOrEqual(12, count($result['missions']));
            foreach ($result['missions'] as $mission) {
                self::assertInstanceOf(Mission::class, $mission);
                if ($status === Mission::STATUS_PENDING || $status === Mission::STATUS_PUBLISHED) {
                    self::assertSame($status, $mission->getStatut());
                }
            }
        }
    }

    public function testAdminSearchEscapesWildcards(): void
    {
        $repository = $this->repository();
        foreach (['%', '_', '!'] as $term) {
            $result = $repository->paginateAdminMissions('all', $term, 1, 12);
            self::assertIsInt($result['total']);
        }
    }
}
