<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230230100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Elección configurable, número de candidato y voto en blanco';
    }

    public function up(Schema $schema): void
    {
        $eleccion = $schema->createTable('eleccion');
        $eleccion->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $eleccion->addColumn('institucion', Types::STRING, ['length' => 255]);
        $eleccion->addColumn('nombre', Types::STRING, ['length' => 255]);
        $eleccion->addColumn('anio', Types::INTEGER);
        $eleccion->addColumn('inicio', Types::DATETIME_IMMUTABLE);
        $eleccion->addColumn('fin', Types::DATETIME_IMMUTABLE);
        $eleccion->setPrimaryKey(['id']);

        $candidato = $schema->getTable('candidato');
        $candidato->addColumn('numero', Types::INTEGER, ['notnull' => false]);
        $candidato->addColumn('en_blanco', Types::BOOLEAN, ['default' => false]);
        $candidato->modifyColumn('documento', ['notnull' => false]);
        $candidato->modifyColumn('imagen', ['notnull' => false]);
    }

    public function postUp(Schema $schema): void
    {
        // Hasta ahora el voto en blanco se cargaba como un candidato más.
        $this->connection->executeStatement(
            'UPDATE candidato SET en_blanco = ? WHERE LOWER(TRIM(nombre)) IN (?, ?)',
            [true, 'voto en blanco', 'en blanco'],
            [Types::BOOLEAN, Types::STRING, Types::STRING],
        );
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('eleccion');
        $candidato = $schema->getTable('candidato');
        $candidato->dropColumn('numero');
        $candidato->dropColumn('en_blanco');
        $candidato->modifyColumn('documento', ['notnull' => true]);
        $candidato->modifyColumn('imagen', ['notnull' => true]);
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
