<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Bridge\Doctrine\Types\UuidType;

final class Version20261230230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Identifica cada voto con un UUID aleatorio para que no se pueda relacionar con el votante';
    }

    public function up(Schema $schema): void
    {
        $voto = new Table('voto');
        $voto->addColumn('id', UuidType::NAME);
        $this->recrearTablaVacia($voto);
    }

    public function down(Schema $schema): void
    {
        $voto = new Table('voto');
        $voto->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $this->recrearTablaVacia($voto);
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }

    private function recrearTablaVacia(Table $voto): void
    {
        $this->abortIf(
            0 < (int) $this->connection->fetchOne('SELECT COUNT(*) FROM voto'),
            'Hay votos guardados y esta migración recrea la tabla. Haz una copia y vacía las tablas voto y sufragante antes de continuar.'
        );

        $voto->addColumn('candidato_id', Types::INTEGER);
        $voto->setPrimaryKey(['id']);
        $voto->addIndex(['candidato_id'], 'IDX_BAC56C7AFE0067E5');
        $voto->addForeignKeyConstraint('candidato', ['candidato_id'], ['id'], [], 'FK_BAC56C7AFE0067E5');

        // Mismo juego de caracteres que el resto de las tablas.
        foreach ($this->connection->createSchemaManager()->createSchemaConfig()->getDefaultTableOptions() as $opcion => $valor) {
            $voto->addOption($opcion, $valor);
        }

        $plataforma = $this->connection->getDatabasePlatform();
        $this->addSql($plataforma->getDropTableSQL('voto'));
        foreach ($plataforma->getCreateTableSQL($voto, AbstractPlatform::CREATE_INDEXES | AbstractPlatform::CREATE_FOREIGNKEYS) as $sql) {
            $this->addSql($sql);
        }
    }
}
