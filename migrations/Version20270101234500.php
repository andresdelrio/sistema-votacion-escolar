<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101234500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Momento en que se publican los resultados';
    }

    public function up(Schema $schema): void
    {
        $opciones = ['notnull' => false];
        if ($this->connection->getDatabasePlatform() instanceof SqlitePlatform) {
            // Obliga a recrear la tabla: con ALTER TABLE, SQLite pierde el comentario que indica el tipo de la columna.
            $opciones['columnDefinition'] = "DATETIME DEFAULT NULL --(DC2Type:datetime_immutable)\n";
        }
        $schema->getTable('eleccion')->addColumn('publicada', Types::DATETIME_IMMUTABLE, $opciones);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('eleccion')->dropColumn('publicada');
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
