<?php
require_once 'config.php';
requireLogin();

$settings = apiGet('/settings');
$saved = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $keys = ['bot_name','welcome_message','fallback_message','menu_trigger','session_timeout_minutes'];
    $data = [];
    foreach ($keys as $k) {
        if (isset($_POST[$k])) $data[$k] = trim($_POST[$k]);
    }
    $result = api('POST', '/settings', ['settings' => $data]);
    if (!isset($result['error'])) {
        $saved = true;
        $settings = apiGet('/settings');
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pengaturan — WA Bot</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php include 'partials/sidebar.php'; ?>
<main class="main-content">
  <?php include 'partials/topbar.php'; ?>
  <div class="page-body">
    <div class="page-header">
      <div>
        <h2>⚙️ Pengaturan Bot</h2>
        <p class="text-muted">Konfigurasi perilaku chatbot</p>
      </div>
    </div>

    <?php if ($saved): ?>
      <div class="alert alert-success">✅ Pengaturan berhasil disimpan!</div>
    <?php endif; ?>

    <form method="POST">
      <div class="card">
        <div class="card-header"><h3>🤖 Pesan Bot</h3></div>
        <div class="card-body">
          <div class="form-group">
            <label>Nama Bot</label>
            <input type="text" name="bot_name" value="<?= htmlspecialchars($settings['bot_name'] ?? 'WA Bot') ?>">
          </div>
          <div class="form-group">
            <label>Pesan Sambutan</label>
            <textarea name="welcome_message" rows="4"><?= htmlspecialchars($settings['welcome_message'] ?? '') ?></textarea>
            <small class="hint">Dikirim saat user pertama kali berinteraksi atau mengetik kata trigger menu</small>
          </div>
          <div class="form-group">
            <label>Pesan Fallback</label>
            <textarea name="fallback_message" rows="3"><?= htmlspecialchars($settings['fallback_message'] ?? '') ?></textarea>
            <small class="hint">Dikirim jika pesan tidak cocok dengan keyword atau menu manapun</small>
          </div>
        </div>
      </div>

      <div class="card mt-4">
        <div class="card-header"><h3>🔧 Konfigurasi</h3></div>
        <div class="card-body">
          <div class="form-row">
            <div class="form-group">
              <label>Kata Trigger Menu</label>
              <input type="text" name="menu_trigger" value="<?= htmlspecialchars($settings['menu_trigger'] ?? 'menu') ?>">
              <small class="hint">Kata yang memunculkan menu utama (default: "menu")</small>
            </div>
            <div class="form-group">
              <label>Timeout Sesi (menit)</label>
              <input type="number" name="session_timeout_minutes" min="1" max="1440"
                value="<?= htmlspecialchars($settings['session_timeout_minutes'] ?? '30') ?>">
              <small class="hint">Sesi menu reset setelah tidak aktif selama X menit</small>
            </div>
          </div>
        </div>
      </div>

      <div class="form-actions mt-4">
        <button type="submit" class="btn btn-primary">💾 Simpan Pengaturan</button>
      </div>
    </form>
  </div>
</main>

<script src="assets/js/app.js"></script>
</body>
</html>
