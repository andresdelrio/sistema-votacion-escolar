<?php

/*
 * Imprime una variable de configuración leída del entorno o de los archivos .env.
 * Las tareas de cron de cPanel no permiten definir variables, así que se guardan en .env.local.
 */

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
echo $_SERVER[$argv[1]] ?? $_ENV[$argv[1]] ?? '';
