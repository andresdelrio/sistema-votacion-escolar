<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Bridge\Doctrine\Types\UuidType;

final class Version20270101235137 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Simulacro de votación, con tablas separadas de las reales';
    }

    public function up(Schema $schema): void
    {
        $simulacro = $schema->createTable('simulacro');
        $simulacro->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $simulacro->addColumn('fin', Types::DATETIME_IMMUTABLE);
        $simulacro->setPrimaryKey(['id']);

        $voto = $schema->createTable('voto_simulacro');
        $voto->addColumn('id', UuidType::NAME);
        $voto->addColumn('opcion', Types::INTEGER);
        $voto->setPrimaryKey(['id']);

        $sufragante = $schema->createTable('sufragante_simulacro');
        $sufragante->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $sufragante->addColumn('documento', Types::STRING, ['length' => 50]);
        $sufragante->setPrimaryKey(['id']);
        $sufragante->addUniqueIndex(['documento'], 'UNIQ_770DD5C1B6B12EC7');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('simulacro');
        $schema->dropTable('voto_simulacro');
        $schema->dropTable('sufragante_simulacro');
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
