<?php
require_once 'config.php';
requireLogin();

$stats = apiGet('/stats');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard — WA Bot</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php include 'partials/sidebar.php'; ?>

<main class="main-content">
  <?php include 'partials/topbar.php'; ?>

  <div class="page-body">

    <!-- QR / Status Banner — fully JS driven, no PHP status check -->
    <div id="status-banner" class="status-banner">
      <div id="status-content">
        <div class="status-init">⏳ Menghubungkan ke bot...</div>
      </div>
    </div>

    <!-- Stats Cards -->
    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-icon">📨</div>
        <div class="stat-body">
          <div class="stat-value"><?= number_format($stats['totalMessages'] ?? 0) ?></div>
          <div class="stat-label">Total Pesan</div>
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon">👥</div>
        <div class="stat-body">
          <div class="stat-value"><?= number_format($stats['uniqueContacts'] ?? 0) ?></div>
          <div class="stat-label">Kontak Unik</div>
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon">📅</div>
        <div class="stat-body">
          <div class="stat-value"><?= number_format($stats['todayMessages'] ?? 0) ?></div>
          <div class="stat-label">Pesan Hari Ini</div>
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon">⬇️</div>
        <div class="stat-body">
          <div class="stat-value"><?= number_format($stats['totalIncoming'] ?? 0) ?></div>
          <div class="stat-label">Pesan Masuk</div>
        </div>
      </div>
    </div>

    <!-- Top Keywords -->
    <?php if (!empty($stats['topKeywords'])): ?>
    <div class="card">
      <div class="card-header"><h3>🔑 Keyword Terpopuler</h3></div>
      <div class="card-body">
        <table class="table">
          <thead><tr><th>Keyword</th><th>Hit</th></tr></thead>
          <tbody>
            <?php foreach ($stats['topKeywords'] as $kw): ?>
            <tr>
              <td><code><?= htmlspecialchars($kw['keyword']) ?></code></td>
              <td><span class="badge"><?= $kw['hit_count'] ?></span></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>

    <!-- Recent Logs -->
    <div class="card">
      <div class="card-header">
        <h3>📋 Log Terbaru</h3>
        <a href="logs.php" class="btn btn-sm">Lihat Semua</a>
      </div>
      <div class="card-body">
        <div id="live-logs"><p class="text-muted">Memuat log...</p></div>
      </div>
    </div>

  </div>
</main>

<script src="assets/js/app.js"></script>
<script>
let lastQR      = null;
let lastStatus  = null;
let pollInterval = 2000; // Start fast (2s), slow down after ready

function renderStatusBanner(data) {
    const content = document.getElementById('status-content');
    const status  = data.status;

    // QR mode — use server-generated PNG image, no browser QR library needed
    if (status === 'qr' && data.qr_image) {
        if (data.qr !== lastQR) {
            lastQR = data.qr;
            content.innerHTML = `
                <div class="qr-section">
                    <h3>📱 Scan QR Code untuk menghubungkan WhatsApp</h3>
                    <div id="qr-container">
                        <img src="${data.qr_image}" width="220" height="220" alt="QR Code WhatsApp" style="border-radius:8px;background:#fff;padding:8px;display:block;margin:0 auto;">
                    </div>
                    <p class="qr-hint">Buka WhatsApp → Perangkat Tertaut → Tautkan Perangkat</p>
                    <p class="qr-hint text-muted" style="margin-top:6px">QR diperbarui otomatis jika expired</p>
                </div>`;
        }
        document.getElementById('status-banner').className = 'status-banner status-qr';
        pollInterval = 2000;
        return;
    }

    // Ready
    if (status === 'ready') {
        if (lastStatus !== 'ready') {
            qrInstance = null; lastQR = null;
            const active = data.bot_active ? '' : ' <span style="color:var(--yellow)">(Paused)</span>';
            content.innerHTML = `<div class="status-ready">✅ <strong>Bot Aktif</strong> — WhatsApp terhubung${active}</div>`;
            document.getElementById('status-banner').className = 'status-banner status-ready-banner';
        }
        pollInterval = 5000; // slow down when ready
        return;
    }

    // Disconnected
    if (status === 'disconnected') {
        content.innerHTML = `<div class="status-error">❌ <strong>Bot Terputus</strong> — Jalankan <code>npm start</code> lalu refresh halaman ini</div>`;
        document.getElementById('status-banner').className = 'status-banner status-error-banner';
        pollInterval = 4000;
        return;
    }

    // Initializing
    content.innerHTML = `<div class="status-init">⏳ <strong>Menginisialisasi</strong> — Harap tunggu...</div>`;
    document.getElementById('status-banner').className = 'status-banner';
    pollInterval = 2000;
}

// Poll bot status
async function pollStatus() {
    try {
        const res  = await fetch('api/proxy.php?endpoint=/status');
        const data = await res.json();
        if (!data._error) {
            renderStatusBanner(data);
            lastStatus = data.status;
        }
    } catch (e) {
        // API unreachable
        if (lastStatus !== 'offline') {
            document.getElementById('status-content').innerHTML =
                `<div class="status-error">⚠️ Dashboard tidak dapat menjangkau bot API</div>`;
            lastStatus = 'offline';
        }
    }
    setTimeout(pollStatus, pollInterval);
}

// Poll logs
async function loadLogs() {
    try {
        const res  = await fetch('api/proxy.php?endpoint=/logs&limit=10');
        const logs = await res.json();
        const el   = document.getElementById('live-logs');
        if (!Array.isArray(logs) || !logs.length) {
            el.innerHTML = '<p class="text-muted">Belum ada log.</p>';
            return;
        }
        el.innerHTML = `<table class="table table-sm">
            <thead><tr><th>Waktu</th><th>Nomor</th><th>Arah</th><th>Pesan</th></tr></thead>
            <tbody>${logs.map(l => `
            <tr>
                <td class="text-muted text-sm">${formatTime(l.created_at)}</td>
                <td>${escHtml((l.phone||'').replace('@c.us',''))}</td>
                <td><span class="badge badge-${l.direction==='in'?'blue':'green'}">${l.direction==='in'?'⬇ Masuk':'⬆ Keluar'}</span></td>
                <td class="log-msg">${escHtml((l.message||'').substring(0,80))}${(l.message||'').length>80?'…':''}</td>
            </tr>`).join('')}
            </tbody></table>`;
    } catch(e) {}
}

// Start polling immediately
pollStatus();
loadLogs();
setInterval(loadLogs, 8000);
</script>
</body>
</html>
