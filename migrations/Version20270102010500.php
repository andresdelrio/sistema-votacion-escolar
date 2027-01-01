<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102010500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mesa de jurados: habilitación de cada estudiante';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('eleccion')->addColumn('exige_mesa', Types::BOOLEAN, ['default' => false]);

        $habilitacion = $schema->createTable('habilitacion');
        $habilitacion->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $habilitacion->addColumn('estudiante_id', Types::INTEGER);
        $habilitacion->addColumn('jurado_id', Types::INTEGER);
        $habilitacion->setPrimaryKey(['id']);
        $habilitacion->addUniqueIndex(['estudiante_id'], 'UNIQ_6A72484E59590C39');
        $habilitacion->addIndex(['jurado_id'], 'IDX_6A72484EE55CB767');
        $habilitacion->addForeignKeyConstraint('estudiante', ['estudiante_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_6A72484E59590C39');
        $habilitacion->addForeignKeyConstraint('usuario', ['jurado_id'], ['id'], [], 'FK_6A72484EE55CB767');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('habilitacion');
        $schema->getTable('eleccion')->dropColumn('exige_mesa');
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
