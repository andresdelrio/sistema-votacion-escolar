<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230220100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Hace único el documento de cada estudiante';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('estudiante')->addUniqueIndex(['documento'], 'UNIQ_3B3F3FADB6B12EC7');
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('estudiante')->dropIndex('UNIQ_3B3F3FADB6B12EC7');
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
