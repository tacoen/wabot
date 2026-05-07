<?php
// web/config.php

// Load .env file manually if present (PHP built-in server doesn't auto-load it)
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        if (strpos($line, '=') === false) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key); $val = trim($val);
        if (!getenv($key)) putenv("$key=$val");
    }
}

define('BOT_API_URL',         getenv('BOT_API_URL')         ?: 'http://127.0.0.1:3001');
define('BOT_API_KEY',         getenv('BOT_API_KEY')         ?: 'changeme-secret-key');
define('DASHBOARD_PASSWORD',  getenv('DASHBOARD_PASSWORD')  ?: 'admin123');
define('SESSION_NAME', 'wa_dashboard');

// ─── API Helper ───────────────────────────────────────────────
function apiGet(string $endpoint, array $params = []): array {
    $url = BOT_API_URL . '/api' . $endpoint;
    if ($params) $url .= '?' . http_build_query($params);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER     => ['X-Api-Key: ' . BOT_API_KEY],
        CURLOPT_FAILONERROR    => false,
    ]);
    $response = curl_exec($ch);
    $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($curlError || $response === false) {
        error_log("Bot API curl error [$endpoint]: $curlError");
        return ['_error' => $curlError ?: 'No response', '_code' => 0];
    }
    if ($httpCode >= 400) {
        error_log("Bot API HTTP $httpCode [$endpoint]: $response");
        return ['_error' => "HTTP $httpCode", '_code' => $httpCode];
    }

    return json_decode($response, true) ?? [];
}

function api(string $method, string $endpoint, array $data = []): array {
    $url = BOT_API_URL . '/api' . $endpoint;
    $ch  = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'X-Api-Key: ' . BOT_API_KEY,
        ],
    ]);
    if (!empty($data)) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    }
    $response  = curl_exec($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($curlError || $response === false) return ['error' => $curlError];
    return json_decode($response, true) ?? ['error' => 'Invalid JSON'];
}

// ─── Auth ─────────────────────────────────────────────────────
function requireLogin(): void {
    session_name(SESSION_NAME);
    session_start();
    if (empty($_SESSION['logged_in'])) {
        header('Location: login.php');
        exit;
    }
}

function jsonResponse(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}
