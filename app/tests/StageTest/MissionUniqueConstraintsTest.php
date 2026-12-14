<?php

declare(strict_types=1);

namespace App\Tests\StageTest;

use App\Entity\CompteEntreprise;
use App\Entity\ManifestationInteret;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MissionUniqueConstraintsTest extends KernelTestCase
{
    public function testEnterpriseAccountHasUniqueUserConstraint(): void
    {
        $this->assertUniqueIndexContains(CompteEntreprise::class, ['user_id']);
    }

    public function testManifestationHasUniqueMissionTihConstraint(): void
    {
        $this->assertUniqueIndexContains(ManifestationInteret::class, ['mission_id', 'tih_id']);
    }

    private function assertUniqueIndexContains(string $entityClass, array $expectedColumns): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $tableName = $entityManager->getClassMetadata($entityClass)->getTableName();
        $indexes = $entityManager->getConnection()->createSchemaManager()->listTableIndexes($tableName);
        $found = false;

        foreach ($indexes as $index) {
            if (!$index->isUnique()) {
                continue;
            }
            $columns = array_map('strtolower', $index->getColumns());
            $expected = array_map('strtolower', $expectedColumns);
            if (count(array_intersect($expected, $columns)) === count($expected)) {
                $found = true;
                break;
            }
        }
        self::assertTrue($found, sprintf('Contrainte unique introuvable sur %s (%s).', $tableName, implode(', ', $expectedColumns)));
    }
}
