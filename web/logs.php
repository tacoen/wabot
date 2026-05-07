<?php
require_once 'config.php';
requireLogin();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Log Pesan — WA Bot</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php include 'partials/sidebar.php'; ?>
<main class="main-content">
  <?php include 'partials/topbar.php'; ?>
  <div class="page-body">

    <div class="page-header">
      <div>
        <h2>📜 Log Pesan</h2>
        <p class="text-muted">Riwayat percakapan masuk dan keluar</p>
      </div>
      <div class="filter-row">
        <input type="text" id="filter-phone" placeholder="Filter nomor HP..." class="input-sm">
        <select id="filter-dir" class="input-sm">
          <option value="">Semua</option>
          <option value="in">Masuk</option>
          <option value="out">Keluar</option>
        </select>
        <button class="btn btn-sm btn-primary" onclick="applyFilter()">Filter</button>
      </div>
    </div>

    <div class="card">
      <div class="card-body p-0">
        <table class="table">
          <thead>
            <tr>
              <th>Waktu</th>
              <th>Nomor</th>
              <th>Arah</th>
              <th>Pesan</th>
              <th>Rule</th>
            </tr>
          </thead>
          <tbody id="logs-tbody">
            <tr><td colspan="5" class="text-center text-muted">Memuat...</td></tr>
          </tbody>
        </table>
      </div>
      <div class="card-footer">
        <button class="btn btn-outline btn-sm" id="load-more-btn" onclick="loadMore()">Muat Lebih Banyak</button>
      </div>
    </div>
  </div>
</main>

<script src="assets/js/app.js"></script>
<script>
let currentLimit = 50;
let currentPhone = '';

function applyFilter() {
    currentPhone = document.getElementById('filter-phone').value.trim();
    currentLimit = 50;
    fetchLogs();
}

function loadMore() {
    currentLimit += 50;
    fetchLogs();
}

function fetchLogs() {
    let url = `api/proxy.php?endpoint=/logs&limit=${currentLimit}`;
    if (currentPhone) url += `&phone=${encodeURIComponent(currentPhone + '@c.us')}`;

    fetch(url).then(r => r.json()).then(logs => {
        const dir = document.getElementById('filter-dir').value;
        const filtered = dir ? logs.filter(l => l.direction === dir) : logs;
        const tbody = document.getElementById('logs-tbody');

        if (!filtered.length) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted">Tidak ada log.</td></tr>';
            return;
        }

        tbody.innerHTML = filtered.map(l => `
        <tr>
            <td class="text-sm text-muted">${formatTime(l.created_at)}</td>
            <td><span class="phone-tag">${escHtml(l.phone.replace('@c.us',''))}</span></td>
            <td><span class="badge badge-${l.direction === 'in' ? 'blue' : 'green'}">${l.direction === 'in' ? '⬇ Masuk' : '⬆ Keluar'}</span></td>
            <td class="log-msg">${escHtml(l.message)}</td>
            <td class="text-sm text-muted">${escHtml(l.matched_rule || '—')}</td>
        </tr>`).join('');
    });
}

fetchLogs();
setInterval(fetchLogs, 10000);
</script>
</body>
</html>
