<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101234712 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Propuestas de los candidatos y publicación de su página';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('candidato')->addColumn('propuestas', Types::TEXT, ['notnull' => false]);
        $schema->getTable('eleccion')->addColumn('propuestas_publicadas', Types::BOOLEAN, ['default' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('candidato')->dropColumn('propuestas');
        $schema->getTable('eleccion')->dropColumn('propuestas_publicadas');
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
