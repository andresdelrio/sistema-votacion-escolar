<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * La siguiente migración asigna los candidatos que ya existan y hace obligatorio el cargo.
 */
final class Version20270102040000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cargos de la jornada, como personero y contralor';
    }

    public function up(Schema $schema): void
    {
        $votacion = $schema->createTable('votacion');
        $votacion->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $votacion->addColumn('nombre', Types::STRING, ['length' => 100]);
        $votacion->addColumn('publicada', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $votacion->setPrimaryKey(['id']);
        $votacion->addUniqueIndex(['nombre'], 'UNIQ_60F8F92D3A909126');

        $schema->getTable('candidato')->addColumn('votacion_id', Types::INTEGER, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('candidato')->dropColumn('votacion_id');
        $schema->dropTable('votacion');
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
