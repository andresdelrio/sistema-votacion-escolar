<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102040100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'La elección actual pasa a ser el primer cargo';
    }

    /** Se puede repetir sin duplicar nada, por si la migración se interrumpe a la mitad. */
    public function preUp(Schema $schema): void
    {
        $cargo = $this->connection->fetchOne('SELECT MIN(id) FROM votacion');
        if (!$cargo) {
            $eleccion = $this->connection->fetchAssociative('SELECT nombre, publicada FROM eleccion ORDER BY id LIMIT 1') ?: ['nombre' => '', 'publicada' => null];
            $this->connection->insert('votacion', ['nombre' => $this->cargo($eleccion['nombre']), 'publicada' => $eleccion['publicada']]);
            $cargo = $this->connection->fetchOne('SELECT MIN(id) FROM votacion');
        }
        $this->connection->executeStatement('UPDATE candidato SET votacion_id = ? WHERE votacion_id IS NULL', [$cargo]);
    }

    public function up(Schema $schema): void
    {
        $candidato = $schema->getTable('candidato');
        $candidato->modifyColumn('votacion_id', ['notnull' => true]);
        $candidato->addIndex(['votacion_id'], 'IDX_2867675A20CC3039');
        $candidato->addForeignKeyConstraint('votacion', ['votacion_id'], ['id'], [], 'FK_2867675A20CC3039');
    }

    public function down(Schema $schema): void
    {
        $candidato = $schema->getTable('candidato');
        $candidato->removeForeignKey('FK_2867675A20CC3039');
        $candidato->dropIndex('IDX_2867675A20CC3039');
        $candidato->modifyColumn('votacion_id', ['notnull' => false]);
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }

    /** «Elección de personero» pasa a «Personero». */
    private function cargo(string $eleccion): string
    {
        $cargo = trim(preg_replace('/^\s*elecci[oó]n(?:es)?\s+(?:del?|para)\s+/iu', '', $eleccion) ?? '');
        $cargo = mb_substr($cargo, 0, 100) ?: 'Personero';

        return mb_strtoupper(mb_substr($cargo, 0, 1)).mb_substr($cargo, 1);
    }
}
