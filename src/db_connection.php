
<?php

declare(strict_types=1);

/**
 * MDRRMO Response Emergency System
 * PostgreSQL Database Connection
 *
 * Requires DATABASE_URL in Render Environment Variables.
 */

if (!function_exists('getDatabaseConnection')) {

    function getDatabaseConnection(): PDO
    {
        static $pdo = null;

        // Reuse existing connection
        if ($pdo instanceof PDO) {
            return $pdo;
        }

        // Check PostgreSQL extension
        if (!extension_loaded('pdo_pgsql')) {
            throw new RuntimeException(
                'PostgreSQL PDO extension is not installed.'
            );
        }

        // Get database URL from Render
        $databaseUrl = getenv('DATABASE_URL');

        if (!$databaseUrl) {
            error_log('MDRRMO: DATABASE_URL is not configured.');

            throw new RuntimeException(
                'Database configuration is unavailable.'
            );
        }

        // Parse database URL
        $db = parse_url($databaseUrl);

        if (
            $db === false ||
            empty($db['host']) ||
            empty($db['user']) ||
            !isset($db['pass']) ||
            empty($db['path']) ||
            $db['path'] === '/'
        ) {
            error_log('MDRRMO: Invalid DATABASE_URL.');

            throw new RuntimeException(
                'Database configuration is invalid.'
            );
        }

        // Database credentials
        $host = $db['host'];
        $port = (int) ($db['port'] ?? 5432);

        $username = rawurldecode($db['user']);
        $password = rawurldecode($db['pass']);

        $database = rawurldecode(
            ltrim($db['path'], '/')
        );

        // SSL configuration
        $query = [];

        parse_str($db['query'] ?? '', $query);

        $sslmode = $query['sslmode']
            ?? (getenv('PGSSLMODE') ?: 'require');

        // PostgreSQL DSN
        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
            $host,
            $port,
            $database,
            $sslmode
        );

        try {

            $pdo = new PDO(
                $dsn,
                $username,
                $password,
                [
                    PDO::ATTR_ERRMODE =>
                        PDO::ERRMODE_EXCEPTION,

                    PDO::ATTR_DEFAULT_FETCH_MODE =>
                        PDO::FETCH_ASSOC,

                    PDO::ATTR_EMULATE_PREPARES =>
                        false,

                    PDO::ATTR_TIMEOUT => 10
                ]
            );

            return $pdo;

        } catch (PDOException $e) {

            error_log(
                'MDRRMO PostgreSQL connection failed: '
                . $e->getMessage()
            );

            throw new RuntimeException(
                'Database connection failed.',
                0,
                $e
            );
        }
    }
}

