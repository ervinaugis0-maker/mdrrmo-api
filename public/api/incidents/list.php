<?php
declare(strict_types=1);

/**
 * Tomas Oppus MDRRMO Emergency Response System
 * GET /api/incidents/list.php
 *
 * Optional query parameters: ?status=reported&type=Flood&limit=100
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function mdrrmoIncidentListResponse(int $statusCode, array $payload): never
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET, OPTIONS');
    mdrrmoIncidentListResponse(405, [
        'success' => false,
        'message' => 'Method not allowed. Use GET to retrieve incidents.',
    ]);
}

try {
    require_once dirname(__DIR__, 3) . '/src/db_connection.php';
    $pdo = getDatabaseConnection();

    $selectCols = [
        'incident_id',
        'emergency_type',
        'description',
        'persons_affected',
        'latitude',
        'longitude',
        'gps_accuracy',
        'status',
        'reported_at',
    ];
    if (tableHasColumn($pdo, 'emergency_incidents', 'photo_path')) {
        $selectCols[] = 'photo_path';
    }
    if (tableHasColumn($pdo, 'emergency_incidents', 'updated_at')) {
        $selectCols[] = 'updated_at';
    }

    $sql = 'SELECT ' . implode(', ', $selectCols) . ' FROM public.emergency_incidents WHERE 1 = 1';
    $params = [];

    if (isset($_GET['status']) && trim((string) $_GET['status']) !== '') {
        $sql .= ' AND LOWER(status) = LOWER(:status)';
        $params[':status'] = trim((string) $_GET['status']);
    }

    if (isset($_GET['type']) && trim((string) $_GET['type']) !== '') {
        $sql .= ' AND LOWER(emergency_type) = LOWER(:type)';
        $params[':type'] = trim((string) $_GET['type']);
    }

    $requestedLimit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
    if ($requestedLimit === false || $requestedLimit === null) {
        $requestedLimit = 100;
    }
    $limit = max(1, min(500, $requestedLimit));

    $sql .= ' ORDER BY reported_at DESC NULLS LAST, incident_id DESC LIMIT ' . $limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $incidents = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($incidents as &$incident) {
        if (isset($incident['incident_id'])) {
            $incident['incident_id'] = (int) $incident['incident_id'];
        }
        if (isset($incident['persons_affected']) && is_numeric($incident['persons_affected'])) {
            $incident['persons_affected'] = (int) $incident['persons_affected'];
        }
        foreach (['latitude', 'longitude', 'gps_accuracy'] as $field) {
            if (isset($incident[$field]) && is_numeric($incident[$field])) {
                $incident[$field] = (float) $incident[$field];
            }
        }
    }
    unset($incident);

    mdrrmoIncidentListResponse(200, [
        'success' => true,
        'message' => 'Emergency reports retrieved successfully.',
        'count' => count($incidents),
        'data' => $incidents,
    ]);
} catch (Throwable $e) {
    error_log('MDRRMO incident list API error: ' . $e->getMessage());
    $msg = $e->getMessage();
    $code = 'server_error';
    if (str_contains($msg, 'Database configuration is unavailable')) {
        $code = 'database_url_missing';
    } elseif (str_contains($msg, 'Database configuration is invalid')) {
        $code = 'database_url_invalid';
    } elseif (str_contains($msg, 'Database connection failed')) {
        $code = 'database_connection_failed';
    } elseif (str_contains($msg, '42P01') || str_contains(strtolower($msg), 'does not exist')) {
        $code = 'schema_missing';
    }
    mdrrmoIncidentListResponse(500, [
        'success' => false,
        'code' => $code,
        'message' => 'Unable to retrieve incident reports. Check the Render server logs.',
    ]);
}
