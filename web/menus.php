<?php
require_once 'config.php';
requireLogin();

$menus = apiGet('/menus/flat');
$menuTree = apiGet('/menus');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Menu — WA Bot</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php include 'partials/sidebar.php'; ?>
<main class="main-content">
  <?php include 'partials/topbar.php'; ?>
  <div class="page-body">

    <div class="page-header">
      <div>
        <h2>📋 Menu Interaktif</h2>
        <p class="text-muted">Susun menu berbasis angka untuk WhatsApp</p>
      </div>
      <button class="btn btn-primary" onclick="openModal()">+ Tambah Menu</button>
    </div>

    <!-- Menu Preview -->
    <div class="two-col">
      <div>
        <div class="card">
          <div class="card-header"><h3>Daftar Menu</h3></div>
          <div class="card-body p-0">
            <table class="table">
              <thead>
                <tr><th>No.</th><th>Judul</th><th>Parent</th><th>Balasan</th><th>Status</th><th>Aksi</th></tr>
              </thead>
              <tbody>
                <?php foreach ($menus as $m):
                    $parent = null;
                    foreach ($menus as $p) { if ($p['id'] === $m['parent_id']) { $parent = $p; break; } }
                ?>
                <tr id="mrow-<?= $m['id'] ?>">
                  <td><code><?= htmlspecialchars($m['number']) ?></code></td>
                  <td><?= htmlspecialchars($m['title']) ?></td>
                  <td class="text-muted text-sm"><?= $parent ? htmlspecialchars($parent['title']) : '<em>Root</em>' ?></td>
                  <td class="reply-preview text-sm"><?= $m['reply'] ? htmlspecialchars(substr($m['reply'], 0, 40)) . '…' : '<em class="text-muted">Sub-menu</em>' ?></td>
                  <td>
                    <span class="status-dot <?= $m['is_active'] ? 'active' : 'inactive' ?>"></span>
                    <?= $m['is_active'] ? 'Aktif' : 'Nonaktif' ?>
                  </td>
                  <td class="actions">
                    <button class="btn btn-sm btn-outline" onclick='editMenu(<?= json_encode($m) ?>)'>✏️</button>
                    <button class="btn btn-sm btn-danger" onclick="deleteMenu(<?= $m['id'] ?>, this)">🗑️</button>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- WhatsApp Preview -->
      <div>
        <div class="card">
          <div class="card-header"><h3>📱 Preview WhatsApp</h3></div>
          <div class="card-body">
            <div class="wa-preview">
              <div class="wa-bubble wa-bubble-in">
                <div class="wa-bubble-text" id="wa-preview-text">
                  <?php
                  $rootItems = array_filter($menus, fn($m) => $m['parent_id'] === null && $m['is_active']);
                  $botName = 'WA Bot';
                  echo htmlspecialchars("*{$botName} — Menu Utama*\n\n");
                  foreach ($rootItems as $item) {
                      echo htmlspecialchars("*{$item['number']}.* {$item['title']}\n");
                  }
                  echo htmlspecialchars("\n_Balas dengan angka pilihan Anda_");
                  ?>
                </div>
              </div>
            </div>
            <p class="text-muted text-sm mt-2">Preview menu utama saat user ketik <strong>menu</strong></p>
          </div>
        </div>
      </div>
    </div>
  </div>
</main>

<!-- Modal -->
<div id="modal-overlay" class="modal-overlay hidden" onclick="closeModal(event)">
  <div class="modal">
    <div class="modal-header">
      <h3 id="modal-title">Tambah Menu</h3>
      <button class="modal-close" onclick="closeModal()">×</button>
    </div>
    <form id="menu-form" class="modal-body">
      <input type="hidden" id="m-id">
      <div class="form-row">
        <div class="form-group">
          <label>Nomor <span class="required">*</span></label>
          <input type="text" id="m-number" placeholder="1 / 1.1 / 0" required>
          <small class="hint">Gunakan "0" untuk opsi Kembali</small>
        </div>
        <div class="form-group">
          <label>Parent Menu</label>
          <select id="m-parent">
            <option value="">— Root (Menu Utama) —</option>
            <?php foreach ($menus as $m): ?>
              <?php if (!$m['reply'] || count(array_filter($menus, fn($x) => $x['parent_id'] === $m['id']))): ?>
              <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['number'] . ' — ' . $m['title']) ?></option>
              <?php endif; ?>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="form-group">
        <label>Judul <span class="required">*</span></label>
        <input type="text" id="m-title" placeholder="contoh: Informasi Produk" required>
      </div>
      <div class="form-group">
        <label>Balasan <small class="text-muted">(kosongkan jika memiliki sub-menu)</small></label>
        <textarea id="m-reply" rows="5" placeholder="Pesan yang dikirim saat pilihan ini dipilih..."></textarea>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Urutan</label>
          <input type="number" id="m-sort" value="0" min="0">
        </div>
        <div class="form-group">
          <label>Status</label>
          <select id="m-active">
            <option value="1">Aktif</option>
            <option value="0">Nonaktif</option>
          </select>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal()">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<script src="assets/js/app.js"></script>
<script>
function openModal(data = null) {
    document.getElementById('modal-title').textContent = data ? 'Edit Menu' : 'Tambah Menu';
    document.getElementById('m-id').value = data?.id || '';
    document.getElementById('m-number').value = data?.number || '';
    document.getElementById('m-parent').value = data?.parent_id || '';
    document.getElementById('m-title').value = data?.title || '';
    document.getElementById('m-reply').value = data?.reply || '';
    document.getElementById('m-sort').value = data?.sort_order ?? 0;
    document.getElementById('m-active').value = data?.is_active ?? 1;
    document.getElementById('modal-overlay').classList.remove('hidden');
}
function editMenu(data) { openModal(data); }
function closeModal(e) {
    if (!e || e.target === document.getElementById('modal-overlay'))
        document.getElementById('modal-overlay').classList.add('hidden');
}

document.getElementById('menu-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('m-id').value;
    const parentVal = document.getElementById('m-parent').value;
    const payload = {
        number: document.getElementById('m-number').value,
        title: document.getElementById('m-title').value,
        reply: document.getElementById('m-reply').value || null,
        parent_id: parentVal ? parseInt(parentVal) : null,
        sort_order: parseInt(document.getElementById('m-sort').value),
        is_active: document.getElementById('m-active').value === '1',
    };

    const method = id ? 'PUT' : 'POST';
    const endpoint = id ? `/menus/${id}` : '/menus';

    const res = await fetch(`api/proxy.php?endpoint=${encodeURIComponent(endpoint)}&method=${method}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
    });
    const data = await res.json();
    if (data.success || data.id) {
        showToast('Menu berhasil disimpan!', 'success');
        closeModal();
        setTimeout(() => location.reload(), 800);
    } else {
        showToast('Gagal: ' + (data.error || 'Unknown'), 'error');
    }
});

async function deleteMenu(id, btn) {
    if (!confirm('Hapus menu ini? Sub-menu di dalamnya juga akan terhapus.')) return;
    btn.disabled = true;
    const res = await fetch(`api/proxy.php?endpoint=${encodeURIComponent('/menus/'+id)}&method=DELETE`, { method: 'POST' });
    const data = await res.json();
    if (data.success) {
        document.getElementById('mrow-' + id).remove();
        showToast('Menu dihapus', 'success');
    }
}
</script>
</body>
</html>
