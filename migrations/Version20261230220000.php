<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Usa la API de esquema en lugar de SQL para que sirva en PostgreSQL, MySQL, MariaDB y SQLite.
 */
final class Version20261230220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Esquema inicial de la aplicación';
    }

    public function up(Schema $schema): void
    {
        $sede = $schema->createTable('sede');
        $sede->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $sede->addColumn('nombre', Types::STRING, ['length' => 255]);
        $sede->setPrimaryKey(['id']);

        $grado = $schema->createTable('grado');
        $grado->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $grado->addColumn('sede_id', Types::INTEGER);
        $grado->addColumn('nombre', Types::STRING, ['length' => 255]);
        $grado->setPrimaryKey(['id']);
        $grado->addIndex(['sede_id'], 'IDX_B98F472AE19F41BF');
        $grado->addForeignKeyConstraint('sede', ['sede_id'], ['id'], [], 'FK_B98F472AE19F41BF');

        $grupo = $schema->createTable('grupo');
        $grupo->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $grupo->addColumn('grado_id', Types::INTEGER);
        $grupo->addColumn('nombre', Types::STRING, ['length' => 255]);
        $grupo->setPrimaryKey(['id']);
        $grupo->addIndex(['grado_id'], 'IDX_8C0E9BD391A441CC');
        $grupo->addForeignKeyConstraint('grado', ['grado_id'], ['id'], [], 'FK_8C0E9BD391A441CC');

        $estudiante = $schema->createTable('estudiante');
        $estudiante->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $estudiante->addColumn('grupo_id', Types::INTEGER);
        $estudiante->addColumn('nombre', Types::STRING, ['length' => 255]);
        $estudiante->addColumn('documento', Types::STRING, ['length' => 50]);
        $estudiante->setPrimaryKey(['id']);
        $estudiante->addIndex(['grupo_id'], 'IDX_3B3F3FAD9C833003');
        $estudiante->addForeignKeyConstraint('grupo', ['grupo_id'], ['id'], [], 'FK_3B3F3FAD9C833003');

        $sufragante = $schema->createTable('sufragante');
        $sufragante->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $sufragante->addColumn('estudiante_id', Types::INTEGER);
        $sufragante->setPrimaryKey(['id']);
        // Este índice es el que impide el doble voto.
        $sufragante->addUniqueIndex(['estudiante_id'], 'UNIQ_7651908259590C39');
        $sufragante->addForeignKeyConstraint('estudiante', ['estudiante_id'], ['id'], [], 'FK_7651908259590C39');

        $candidato = $schema->createTable('candidato');
        $candidato->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $candidato->addColumn('nombre', Types::STRING, ['length' => 255]);
        $candidato->addColumn('documento', Types::STRING, ['length' => 255]);
        $candidato->addColumn('eslogan', Types::STRING, ['length' => 255, 'notnull' => false]);
        $candidato->addColumn('imagen', Types::STRING, ['length' => 255]);
        $candidato->setPrimaryKey(['id']);

        $voto = $schema->createTable('voto');
        $voto->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $voto->addColumn('candidato_id', Types::INTEGER);
        $voto->setPrimaryKey(['id']);
        $voto->addIndex(['candidato_id'], 'IDX_BAC56C7AFE0067E5');
        $voto->addForeignKeyConstraint('candidato', ['candidato_id'], ['id'], [], 'FK_BAC56C7AFE0067E5');

        $institucion = $schema->createTable('institucion');
        $institucion->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $institucion->addColumn('nombre', Types::STRING, ['length' => 255]);
        foreach (['imagen', 'telefono', 'direccion', 'sitioweb'] as $columna) {
            $institucion->addColumn($columna, Types::STRING, ['length' => 255, 'notnull' => false]);
        }
        $institucion->setPrimaryKey(['id']);

        $usuario = $schema->createTable('usuario');
        $usuario->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $usuario->addColumn('email', Types::STRING, ['length' => 180]);
        $usuario->addColumn('roles', Types::JSON);
        $usuario->addColumn('password', Types::STRING, ['length' => 255]);
        $usuario->addColumn('nombre', Types::STRING, ['length' => 255]);
        $usuario->addColumn('estado', Types::BOOLEAN);
        $usuario->setPrimaryKey(['id']);
        $usuario->addUniqueIndex(['email'], 'UNIQ_2265B05DE7927C74');
    }

    public function down(Schema $schema): void
    {
        foreach (['voto', 'candidato', 'sufragante', 'estudiante', 'grupo', 'grado', 'sede', 'institucion', 'usuario'] as $tabla) {
            $schema->dropTable($tabla);
        }
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
