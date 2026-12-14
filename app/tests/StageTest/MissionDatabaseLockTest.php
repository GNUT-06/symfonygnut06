<?php

declare(strict_types=1);

namespace App\Tests\StageTest;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class MissionDatabaseLockTest extends KernelTestCase
{
    public function testTwoConnectionsCannotLockTheSameUserSimultaneously(): void
    {
        self::bootKernel();
        $primary = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        if (!in_array($primary->getParams()['driver'] ?? '', ['pdo_mysql', 'mysqli'], true)) {
            self::markTestSkipped('Ce test de verrouillage est prévu pour MySQL/InnoDB.');
        }

        $userId = $primary->fetchOne('SELECT id FROM user ORDER BY id LIMIT 1');
        if ($userId === false) {
            self::markTestSkipped('Aucun utilisateur présent dans la base de test pour contrôler le verrouillage.');
        }

        $secondary = DriverManager::getConnection($primary->getParams());
        $blocked = false;
        $primary->beginTransaction();
        try {
            $primary->fetchOne('SELECT id FROM user WHERE id = ? FOR UPDATE', [$userId]);
            $secondary->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
            $secondary->beginTransaction();
            try {
                try {
                    $secondary->fetchOne('SELECT id FROM user WHERE id = ? FOR UPDATE', [$userId]);
                } catch (Exception $exception) {
                    $blocked = true;
                }
            } finally {
                $secondary->rollBack();
            }
        } finally {
            $primary->rollBack();
            $secondary->close();
        }

        self::assertTrue($blocked, 'Le second accès aurait dû attendre puis échouer sur le verrou du même utilisateur.');
    }
}
