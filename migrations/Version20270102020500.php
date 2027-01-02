<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102020500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Historial de cambios del panel';
    }

    public function up(Schema $schema): void
    {
        $historial = $schema->createTable('historial');
        $historial->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $historial->addColumn('fecha', Types::DATETIME_IMMUTABLE);
        $historial->addColumn('tema', Types::STRING, ['length' => 20]);
        $historial->addColumn('accion', Types::STRING, ['length' => 255]);
        $historial->addColumn('sobre', Types::STRING, ['length' => 255, 'notnull' => false]);
        $historial->addColumn('cambios', Types::JSON);
        $historial->addColumn('autor', Types::STRING, ['length' => 255]);
        $historial->addColumn('correo', Types::STRING, ['length' => 180, 'notnull' => false]);
        $historial->setPrimaryKey(['id']);
        $historial->addIndex(['tema'], 'IDX_HISTORIAL_TEMA');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('historial');
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
