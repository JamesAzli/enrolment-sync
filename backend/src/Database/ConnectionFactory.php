<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

final class ConnectionFactory
{
    public static function createFromEnvironment(): PDO
    {
        $host = getenv('DB_HOST') ?: 'db';
        $port = getenv('DB_PORT') ?: '5432';
        $database = getenv('DB_NAME') ?: 'sync';
        $username = getenv('DB_USER') ?: 'sync';
        $password = getenv('DB_PASSWORD') ?: 'sync';

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            $host,
            $port,
            $database
        );

        try {
            return new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (\PDOException $exception) {
            throw new RuntimeException(
                'Unable to connect to the database.',
                0,
                $exception
            );
        }
    }
}
