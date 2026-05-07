<?php
// web/debug.php — connection diagnostics (delete after setup is confirmed working)
require_once 'config.php';

echo "<pre style='font-family:monospace; background:#111; color:#0f0; padding:20px'>";
echo "=== WA Bot Dashboard — Debug ===\n\n";
echo "PHP version : " . PHP_VERSION . "\n";
echo "BOT_API_URL : " . BOT_API_URL . "\n";
echo "BOT_API_KEY : " . BOT_API_KEY . "\n\n";

// Test curl
echo "--- curl extension ---\n";
echo function_exists('curl_init') ? "✅ curl loaded\n" : "❌ curl NOT loaded\n";

// Test raw TCP connection
echo "\n--- TCP connect to bot API ---\n";
$host = parse_url(BOT_API_URL, PHP_URL_HOST);
$port = parse_url(BOT_API_URL, PHP_URL_PORT) ?: 3001;
$fp = @fsockopen($host, $port, $errno, $errstr, 3);
if ($fp) {
    echo "✅ TCP connect to $host:$port OK\n";
    fclose($fp);
} else {
    echo "❌ TCP connect to $host:$port FAILED: $errstr ($errno)\n";
    echo "   → Make sure 'npm start' is running in wa-chatbot folder\n";
}

// Test API call
echo "\n--- GET /api/status ---\n";
$result = apiGet('/status');
if (isset($result['_error'])) {
    echo "❌ API error: " . $result['_error'] . "\n";
} else {
    echo "✅ API response: " . json_encode($result) . "\n";
}

echo "\n=== Done ===\n";
echo "</pre>";

// ── Test keywords/all ─────────────────────────────────────────
echo "\n--- GET /api/keywords/all ---\n";
$ch = curl_init(BOT_API_URL . '/api/keywords/all');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 8,
    CURLOPT_HTTPHEADER     => ['X-Api-Key: ' . BOT_API_KEY],
]);
$raw = curl_exec($ch);
curl_close($ch);

echo "Raw response (first 300 chars):\n" . substr($raw, 0, 300) . "\n\n";

$decoded = json_decode($raw, true);
echo "json_decode type: " . gettype($decoded) . "\n";
echo "json_last_error: " . json_last_error_msg() . "\n";

if (is_array($decoded)) {
    echo "Count: " . count($decoded) . "\n";
    if (!empty($decoded[0])) {
        echo "First item keys: " . implode(', ', array_keys($decoded[0])) . "\n";
        echo "First item: " . json_encode($decoded[0]) . "\n";
    }
} else {
    echo "NOT an array! Value: " . var_export($decoded, true) . "\n";
}
