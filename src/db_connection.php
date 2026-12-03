<?php
declare(strict_types=1);

/**
 * Tomas Oppus MDRRMO Emergency Response System
 * PostgreSQL / PostGIS Database Connection Helper
 *
 * Supports DATABASE_URL (recommended on Render) as well as common
 * PostgreSQL URL aliases or discrete DB_HOST/DB_NAME/DB_USER/DB_PASSWORD vars.
 */

if (!function_exists('resolveDatabaseUrlFromEnv')) {
    function resolveDatabaseUrlFromEnv(): ?string
    {
        $candidates = [
            'DATABASE_URL',
            'INTERNAL_DATABASE_URL',
            'EXTERNAL_DATABASE_URL',
            'POSTGRES_URL',
            'POSTGRESQL_URL',
            'DB_URL',
            'DATABASE_URI',
        ];

        foreach ($candidates as $key) {
            $val = getenv($key);
            if ($val !== false && trim((string) $val) !== '') {
                return trim((string) $val);
            }
            if (isset($_ENV[$key]) && trim((string) $_ENV[$key]) !== '') {
                return trim((string) $_ENV[$key]);
            }
            if (isset($_SERVER[$key]) && trim((string) $_SERVER[$key]) !== '') {
                return trim((string) $_SERVER[$key]);
            }
        }

        // Case-insensitive & whitespace-tolerant fallback for common Render typo variants
        $allEnv = getenv();
        if (is_array($allEnv)) {
            foreach ($allEnv as $k => $v) {
                $norm = strtoupper(trim((string) $k));
                if (in_array($norm, $candidates, true) && trim((string) $v) !== '') {
                    return trim((string) $v);
                }
            }
        }

        return null;
    }
}

if (!function_exists('getDatabaseConnection')) {
    function getDatabaseConnection(): PDO
    {
        static $pdo = null;

        if ($pdo instanceof PDO) {
            return $pdo;
        }

        if (!extension_loaded('pdo_pgsql')) {
            throw new RuntimeException('PostgreSQL PDO extension is not installed.');
        }

        $databaseUrl = resolveDatabaseUrlFromEnv();

        if ($databaseUrl !== null) {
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
                throw new RuntimeException('Database configuration is invalid.');
            }

            $host = $db['host'];
            $port = (int) ($db['port'] ?? 5432);
            $username = rawurldecode($db['user']);
            $password = rawurldecode($db['pass']);
            $database = rawurldecode(ltrim($db['path'], '/'));

            $query = [];
            parse_str($db['query'] ?? '', $query);
            $defaultSslMode = str_contains($host, '.') ? 'require' : 'prefer';
            $sslmode = $query['sslmode'] ?? (getenv('PGSSLMODE') ?: $defaultSslMode);
        } else {
            // Fallback to discrete PostgreSQL environment variables
            $host = trim((string) (getenv('DB_HOST') ?: getenv('PGHOST') ?: ''));
            $database = trim((string) (getenv('DB_NAME') ?: getenv('DB_DATABASE') ?: getenv('PGDATABASE') ?: ''));
            $username = trim((string) (getenv('DB_USER') ?: getenv('DB_USERNAME') ?: getenv('PGUSER') ?: ''));
            $password = (string) (getenv('DB_PASSWORD') ?: getenv('DB_PASS') ?: getenv('PGPASSWORD') ?: '');
            $port = (int) (getenv('DB_PORT') ?: getenv('PGPORT') ?: 5432);

            if ($host === '' || $database === '' || $username === '') {
                error_log('MDRRMO: DATABASE_URL is not configured.');
                throw new RuntimeException('Database configuration is unavailable.');
            }

            $defaultSslMode = str_contains($host, '.') ? 'require' : 'prefer';
            $sslmode = getenv('PGSSLMODE') ?: $defaultSslMode;
        }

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
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_TIMEOUT => 10,
                ]
            );
            return $pdo;
        } catch (PDOException $e) {
            error_log('MDRRMO PostgreSQL connection failed: ' . $e->getMessage());
            throw new RuntimeException('Database connection failed.', 0, $e);
        }
    }
}

if (!function_exists('tableHasColumn')) {
    function tableHasColumn(PDO $pdo, string $tableName, string $columnName): bool
    {
        static $cache = [];
        $key = $tableName . '.' . $columnName;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $stmt = $pdo->prepare(
            "SELECT 1
             FROM information_schema.columns
             WHERE table_schema = 'public'
               AND table_name = :table_name
               AND column_name = :column_name
             LIMIT 1"
        );
        $stmt->execute([
            ':table_name' => $tableName,
            ':column_name' => $columnName,
        ]);

        $cache[$key] = (bool) $stmt->fetchColumn();
        return $cache[$key];
    }
}
