<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102060000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'El simulacro guarda los cargos que había al iniciarlo';
    }

    public function up(Schema $schema): void
    {
        $opciones = ['notnull' => false];
        if ($this->connection->getDatabasePlatform() instanceof SqlitePlatform) {
            // Obliga a recrear la tabla: con ALTER TABLE, SQLite pierde el comentario que indica el tipo de la columna.
            $opciones['columnDefinition'] = "CLOB DEFAULT NULL --(DC2Type:json)\n";
        }
        $schema->getTable('simulacro')->addColumn('cargos', Types::JSON, $opciones);
    }

    public function down(Schema $schema): void
    {
        // Las migraciones anteriores quitan los cargos. Se comprueba aquí, antes del primer cambio,
        // porque en MariaDB cada una se confirma por separado.
        $this->abortIf(
            1 < (int) $this->connection->fetchOne('SELECT COUNT(*) FROM votacion'),
            'Hay más de un cargo y volver atrás mezclaría sus candidatos y sus votos. Restaura una copia de seguridad anterior, o elimina los otros cargos en Candidatos.'
        );

        $schema->getTable('simulacro')->dropColumn('cargos');
    }

    public function isTransactional(): bool
    {
        // MySQL y MariaDB confirman cada cambio de esquema por su cuenta.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
