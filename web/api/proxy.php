<?php
require_once '../config.php';

// Start session via the shared helper, but respond with JSON on failure
session_name(SESSION_NAME);
session_start();

header('Content-Type: application/json');

if (empty($_SESSION['logged_in'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$endpoint = $_GET['endpoint'] ?? '/status';
$method   = strtoupper($_GET['method'] ?? 'GET');

// ── Multipart file upload — must use raw curl (config.php api() is JSON-only) ──
if (!empty($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $ch = curl_init(BOT_API_URL . '/api' . $endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => ['X-Api-Key: ' . BOT_API_KEY],
        CURLOPT_POSTFIELDS     => [
            'image' => new CURLFile(
                $_FILES['image']['tmp_name'],
                $_FILES['image']['type'],
                basename($_FILES['image']['name'])
            ),
        ],
    ]);
    $response  = curl_exec($ch);
    $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($curlError || $response === false) {
        http_response_code(503);
        echo json_encode(['error' => 'Bot API tidak dapat dihubungi.', 'detail' => $curlError]);
        exit;
    }
    http_response_code($httpCode ?: 500);
    echo $response;
    exit;
}

// ── All other requests — use shared curl helper ───────────────
$url = BOT_API_URL . '/api' . $endpoint;
$ch  = curl_init($url);

$headers = ['X-Api-Key: ' . BOT_API_KEY];

if (in_array($method, ['POST', 'PUT', 'PATCH'])) {
    $body = file_get_contents('php://input');
    if ($body) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $headers[] = 'Content-Type: application/json';
    }
}

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_CUSTOMREQUEST  => $method,
    CURLOPT_HTTPHEADER     => $headers,
]);

$response  = curl_exec($ch);
$httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
curl_close($ch);

if ($curlError || $response === false) {
    http_response_code(503);
    echo json_encode(['error' => 'Bot API tidak dapat dihubungi.', 'detail' => $curlError]);
    exit;
}

http_response_code($httpCode ?: 500);
echo $response;
