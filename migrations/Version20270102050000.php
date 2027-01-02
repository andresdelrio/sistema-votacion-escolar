<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * La fecha de publicación ya se copió al primer cargo en Version20270102040100.
 */
final class Version20270102050000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'La publicación de resultados pasa de la elección a cada cargo';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('eleccion')->dropColumn('publicada');
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('eleccion')->addColumn('publicada', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
    }

    public function postDown(Schema $schema): void
    {
        $publicada = $this->connection->fetchOne('SELECT publicada FROM votacion ORDER BY id LIMIT 1');
        $this->connection->executeStatement('UPDATE eleccion SET publicada = ?', [$publicada ?: null]);
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
