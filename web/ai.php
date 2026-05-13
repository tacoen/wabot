<?php
require_once 'config.php';
requireLogin();

$aiConfig = apiGet('/ai');
$toast    = null;
$toastType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_config') {
        $result = api('POST', '/ai', [
            'url'   => trim($_POST['url']   ?? ''),
            'model' => trim($_POST['model'] ?? ''),
        ]);
        if (isset($result['error'])) {
            $toast = 'Gagal: ' . $result['error'];
            $toastType = 'error';
        } else {
            $toast = '✅ Konfigurasi AI berhasil disimpan!';
        }

    } elseif ($action === 'save_key') {
        $key = trim($_POST['key'] ?? '');
        if (!$key) {
            $toast = 'API Key tidak boleh kosong.';
            $toastType = 'error';
        } else {
            $result = api('POST', '/ai/key', ['key' => $key]);
            if (isset($result['error'])) {
                $toast = 'Gagal: ' . $result['error'];
                $toastType = 'error';
            } else {
                $toast = '✅ API Key berhasil disimpan!';
            }
        }

    } elseif ($action === 'save_prefixes') {
        $triggers  = $_POST['trigger']       ?? [];
        $prompts   = $_POST['system_prompt'] ?? [];
        $prefixes  = [];
        foreach ($triggers as $i => $trigger) {
            $trigger = trim($trigger);
            if (!$trigger) continue;
            $prefixes[] = [
                'trigger'       => $trigger,
                'system_prompt' => trim($prompts[$i] ?? ''),
            ];
        }
        $result = api('POST', '/ai/prefixes', ['prefixes' => $prefixes]);
        if (isset($result['error'])) {
            $toast = 'Gagal: ' . $result['error'];
            $toastType = 'error';
        } else {
            $toast = '✅ Prefix AI berhasil disimpan!';
        }

    } elseif ($action === 'save_fallback') {
        $fallback = trim($_POST['fallback_ai'] ?? '');
        $result   = api('POST', '/ai/fallback', ['fallback_ai' => $fallback ?: null]);
        if (isset($result['error'])) {
            $toast = 'Gagal: ' . $result['error'];
            $toastType = 'error';
        } else {
            $toast = $fallback
                ? "✅ Fallback diatur ke \"$fallback\""
                : '✅ Fallback dinonaktifkan (pakai teks statis)';
        }
    }

    // Reload config after any save
    $aiConfig = apiGet('/ai');
}

$prefixes   = $aiConfig['prefixes']   ?? [];
$fallbackAi = $aiConfig['fallback_ai'] ?? null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>AI Chat — walini</title>
<link rel="stylesheet" href="assets/css/style.css">
<style>
.key-status       { display:inline-flex; align-items:center; gap:6px; font-size:.85rem;
                    padding:4px 10px; border-radius:99px; margin-left:8px; }
.key-status.set   { background:rgba(37,211,102,.15); color:#25d366; }
.key-status.unset { background:rgba(220,53,69,.15);  color:#dc3545; }

.prefix-row       { display:grid; grid-template-columns:160px 1fr auto;
                    gap:10px; align-items:start; margin-bottom:10px; }
.prefix-row input,
.prefix-row textarea { width:100%; }
.prefix-row textarea { resize:vertical; min-height:64px; }
.btn-remove       { background:none; border:1px solid var(--border); border-radius:6px;
                    padding:6px 10px; cursor:pointer; color:var(--text-muted);
                    transition:.15s; margin-top:2px; }
.btn-remove:hover { border-color:#dc3545; color:#dc3545; }
.prefix-header    { display:grid; grid-template-columns:160px 1fr auto;
                    gap:10px; margin-bottom:6px; }
.prefix-header span { font-size:.78rem; font-weight:600; color:var(--text-muted);
                      text-transform:uppercase; letter-spacing:.04em; }
.hint             { font-size:.78rem; color:var(--text-muted); margin-top:4px; display:block; }
.alert            { padding:12px 16px; border-radius:8px; margin-bottom:16px; font-size:.9rem; }
.alert-success    { background:rgba(37,211,102,.12); color:#25d366; border:1px solid rgba(37,211,102,.3); }
.alert-error      { background:rgba(220,53,69,.12);  color:#dc3545; border:1px solid rgba(220,53,69,.3); }
</style>
</head>
<body>
<?php include 'partials/sidebar.php'; ?>
<main class="main-content">
  <?php include 'partials/topbar.php'; ?>
  <div class="page-body">

    <div class="page-header">
      <div>
        <h2>🤖 AI Chat</h2>
        <p class="text-muted">Konfigurasi AI, prefix trigger, dan fallback</p>
      </div>
    </div>

    <?php if ($toast): ?>
      <div class="alert alert-<?= $toastType === 'error' ? 'error' : 'success' ?>">
        <?= htmlspecialchars($toast) ?>
      </div>
    <?php endif; ?>

    <!-- ── 1. API Config ───────────────────────────────────── -->
    <form method="POST">
      <input type="hidden" name="action" value="save_config">
      <div class="card">
        <div class="card-header">
          <h3>🔌 Koneksi API</h3>
        </div>
        <div class="card-body">
          <div class="form-group">
            <label>API URL</label>
            <input type="url" name="url"
              value="<?= htmlspecialchars($aiConfig['url'] ?? '') ?>"
              placeholder="https://api.groq.com/openai/v1/chat/completions">
            <span class="hint">Endpoint OpenAI-compatible, contoh: Groq, OpenRouter, OpenAI</span>
          </div>
          <div class="form-group">
            <label>Model</label>
            <input type="text" name="model"
              value="<?= htmlspecialchars($aiConfig['model'] ?? '') ?>"
              placeholder="llama-3.3-70b-versatile">
          </div>
        </div>
        <div class="card-footer">
          <button type="submit" class="btn btn-primary">💾 Simpan Konfigurasi</button>
        </div>
      </div>
    </form>

    <!-- ── 2. API Key ──────────────────────────────────────── -->
    <form method="POST" class="mt-4">
      <input type="hidden" name="action" value="save_key">
      <div class="card">
        <div class="card-header">
          <h3>
            🔑 API Key
            <?php if (!empty($aiConfig['key_set'])): ?>
              <span class="key-status set">✅ Sudah diset</span>
            <?php else: ?>
              <span class="key-status unset">⚠️ Belum diset</span>
            <?php endif; ?>
          </h3>
        </div>
        <div class="card-body">
          <div class="form-group">
            <label>API Key Baru</label>
            <input type="password" name="key" placeholder="sk-••••••••••••••••••••••••">
            <span class="hint">Key tidak pernah ditampilkan kembali. Isi hanya jika ingin mengganti.</span>
          </div>
        </div>
        <div class="card-footer">
          <button type="submit" class="btn btn-primary">🔐 Simpan Key</button>
        </div>
      </div>
    </form>

    <!-- ── 3. Prefixes ────────────────────────────────────── -->
    <form method="POST" class="mt-4" id="prefix-form">
      <input type="hidden" name="action" value="save_prefixes">
      <div class="card">
        <div class="card-header" style="display:flex;align-items:center;justify-content:space-between;">
          <h3>🏷️ Prefix Trigger</h3>
          <button type="button" class="btn btn-sm btn-outline" onclick="addPrefix()">+ Tambah Prefix</button>
        </div>
        <div class="card-body">
          <div class="prefix-header">
            <span>Trigger</span>
            <span>System Prompt</span>
            <span></span>
          </div>
          <div id="prefix-list">
            <?php if (empty($prefixes)): ?>
              <!-- rendered by addPrefix() on load -->
            <?php else: ?>
              <?php foreach ($prefixes as $p): ?>
              <div class="prefix-row">
                <input type="text" name="trigger[]"
                  value="<?= htmlspecialchars($p['trigger'] ?? '') ?>"
                  placeholder="bot:">
                <textarea name="system_prompt[]"
                  placeholder="You are a helpful WhatsApp assistant."><?= htmlspecialchars($p['system_prompt'] ?? '') ?></textarea>
                <button type="button" class="btn-remove" onclick="removePrefix(this)" title="Hapus">🗑</button>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
          <span class="hint">Trigger bersifat case-insensitive. Contoh: <code>bot:</code>, <code>ai:</code>, <code>jarvis:</code></span>
        </div>
        <div class="card-footer">
          <button type="submit" class="btn btn-primary">💾 Simpan Prefix</button>
        </div>
      </div>
    </form>

    <!-- ── 4. Fallback AI ─────────────────────────────────── -->
    <form method="POST" class="mt-4">
      <input type="hidden" name="action" value="save_fallback">
      <div class="card">
        <div class="card-header"><h3>↩️ Fallback AI</h3></div>
        <div class="card-body">
          <div class="form-group">
            <label>Gunakan AI sebagai fallback</label>
            <select name="fallback_ai">
              <option value="">❌ Tidak — pakai teks statis</option>
              <?php foreach ($prefixes as $p): ?>
                <option value="<?= htmlspecialchars($p['trigger']) ?>"
                  <?= ($fallbackAi === $p['trigger']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($p['trigger']) ?>
                  — <?= htmlspecialchars(mb_strimwidth($p['system_prompt'] ?? '', 0, 50, '…')) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <span class="hint">
              Jika diaktifkan, pesan yang tidak cocok keyword/menu akan diteruskan ke AI ini,
              bukan menampilkan pesan fallback statis.
            </span>
          </div>
        </div>
        <div class="card-footer">
          <button type="submit" class="btn btn-primary">💾 Simpan Fallback</button>
        </div>
      </div>
    </form>

  </div><!-- /page-body -->
</main>

<script src="assets/js/app.js"></script>
<script>
function addPrefix() {
    const list = document.getElementById('prefix-list');
    const row  = document.createElement('div');
    row.className = 'prefix-row';
    row.innerHTML = `
        <input type="text" name="trigger[]" placeholder="jarvis:">
        <textarea name="system_prompt[]" placeholder="You are a helpful WhatsApp assistant."></textarea>
        <button type="button" class="btn-remove" onclick="removePrefix(this)" title="Hapus">🗑</button>
    `;
    list.appendChild(row);
    row.querySelector('input').focus();
}

function removePrefix(btn) {
    btn.closest('.prefix-row').remove();
}

// Auto-add one row if list is empty on page load
document.addEventListener('DOMContentLoaded', () => {
    const list = document.getElementById('prefix-list');
    if (!list.querySelector('.prefix-row')) addPrefix();
});
</script>
</body>
</html>