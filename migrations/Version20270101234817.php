<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101234817 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Resumen de las elecciones anteriores';
    }

    public function up(Schema $schema): void
    {
        $tabla = $schema->createTable('eleccion_anterior');
        $tabla->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $tabla->addColumn('institucion', Types::STRING, ['length' => 255]);
        $tabla->addColumn('nombre', Types::STRING, ['length' => 255]);
        $tabla->addColumn('anio', Types::INTEGER);
        $tabla->addColumn('inicio', Types::DATETIME_IMMUTABLE);
        $tabla->addColumn('fin', Types::DATETIME_IMMUTABLE);
        $tabla->addColumn('estudiantes', Types::INTEGER);
        $tabla->addColumn('votantes', Types::INTEGER);
        $tabla->addColumn('resultados', Types::JSON);
        $tabla->setPrimaryKey(['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('eleccion_anterior');
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
