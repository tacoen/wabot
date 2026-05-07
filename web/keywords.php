<?php
require_once 'config.php';
requireLogin();

$keywords = apiGet('/keywords/all');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Keywords — WA Bot</title>
<link rel="stylesheet" href="assets/css/style.css">
<style>
.reply-type-tabs { display:flex; gap:8px; margin-bottom:12px; }
.reply-type-tab  { padding:6px 16px; border-radius:6px; border:1px solid var(--border);
                   background:var(--bg); cursor:pointer; font-size:.85rem; transition:.15s; }
.reply-type-tab.active { background:var(--green); color:#000; border-color:var(--green); }
.tab-panel { display:none; }
.tab-panel.active { display:block; }
.image-preview-wrap { margin-top:10px; }
.image-preview-wrap img { max-width:200px; max-height:160px; border-radius:8px;
                           border:1px solid var(--border); display:block; }
.upload-area { border:2px dashed var(--border); border-radius:8px; padding:20px;
               text-align:center; cursor:pointer; transition:.15s; }
.upload-area:hover { border-color:var(--green); }
.upload-area input[type=file] { display:none; }
.kw-type-badge { font-size:.7rem; padding:1px 6px; border-radius:99px;
                 background:rgba(245,166,35,.15); color:var(--yellow); margin-left:4px; }
</style>
</head>
<body>
<?php include 'partials/sidebar.php'; ?>
<main class="main-content">
  <?php include 'partials/topbar.php'; ?>
  <div class="page-body">

    <div class="page-header">
      <div>
        <h2>🔑 Keyword Auto-Reply</h2>
        <p class="text-muted">Atur kata kunci — balas dengan teks atau gambar</p>
      </div>
      <button class="btn btn-primary" onclick="openModal()">+ Tambah Keyword</button>
    </div>

    <div class="card">
      <div class="card-body p-0">
        <table class="table">
          <thead>
            <tr><th>Keyword</th><th>Tipe</th><th>Balasan</th><th>Prioritas</th><th>Hit</th><th>Status</th><th>Aksi</th></tr>
          </thead>
          <tbody id="keywords-tbody">
            <?php if (empty($keywords)): ?>
            <tr><td colspan="7" class="text-center text-muted">Belum ada keyword.</td></tr>
            <?php else: ?>
            <?php foreach ($keywords as $kw): ?>
            <tr id="row-<?= $kw['id'] ?>">
              <td>
                <code><?= htmlspecialchars($kw['keyword']) ?></code>
                <?php if (($kw['reply_type'] ?? 'text') === 'image'): ?>
                  <span class="kw-type-badge">🖼 gambar</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge badge-<?= $kw['match_type'] === 'exact' ? 'purple' : 'blue' ?>">
                  <?= $kw['match_type'] ?>
                </span>
              </td>
              <td class="reply-preview">
                <?php if (($kw['reply_type'] ?? 'text') === 'image'): ?>
                  <?php
                    $imgFile = $kw['image_path'] ?? '';
                    $imgUrl  = BOT_API_URL . '/uploads/' . $imgFile;
                  ?>
                  <img src="<?= htmlspecialchars($imgUrl) ?>" style="max-height:48px;border-radius:4px;vertical-align:middle;">
                  <?php if (!empty($kw['image_caption'])): ?>
                    <span class="text-muted text-sm"> <?= htmlspecialchars(substr($kw['image_caption'],0,40)) ?></span>
                  <?php endif; ?>
                <?php else: ?>
                  <?= htmlspecialchars(substr($kw['reply'] ?? '', 0, 60)) ?><?= strlen($kw['reply'] ?? '') > 60 ? '…' : '' ?>
                <?php endif; ?>
              </td>
              <td><?= $kw['priority'] ?></td>
              <td><span class="badge"><?= $kw['hit_count'] ?></span></td>
              <td>
                <span class="status-dot <?= $kw['is_active'] ? 'active' : 'inactive' ?>"></span>
                <?= $kw['is_active'] ? 'Aktif' : 'Nonaktif' ?>
              </td>
              <td class="actions">
                <button class="btn btn-sm btn-outline" onclick='editKeyword(<?= json_encode($kw) ?>)'>✏️</button>
                <button class="btn btn-sm btn-danger" onclick="deleteKeyword(<?= $kw['id'] ?>, this)">🗑️</button>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</main>

<!-- Modal -->
<div id="modal-overlay" class="modal-overlay hidden" onclick="closeModal(event)">
  <div class="modal" style="max-width:580px">
    <div class="modal-header">
      <h3 id="modal-title">Tambah Keyword</h3>
      <button class="modal-close" onclick="closeModal()">×</button>
    </div>
    <div class="modal-body">
      <input type="hidden" id="kw-id">
      <input type="hidden" id="kw-current-image">

      <!-- Keyword & match type -->
      <div class="form-row">
        <div class="form-group">
          <label>Keyword <span class="required">*</span></label>
          <input type="text" id="kw-keyword" placeholder="contoh: katalog" required>
        </div>
        <div class="form-group">
          <label>Tipe Pencocokan</label>
          <select id="kw-match-type">
            <option value="partial">Partial (mengandung kata)</option>
            <option value="exact">Exact (persis sama)</option>
          </select>
        </div>
      </div>

      <!-- Reply type tabs -->
      <div class="form-group">
        <label>Tipe Balasan</label>
        <div class="reply-type-tabs">
          <button type="button" class="reply-type-tab active" onclick="setReplyType('text')">💬 Teks</button>
          <button type="button" class="reply-type-tab" onclick="setReplyType('image')">🖼️ Gambar</button>
        </div>

        <!-- Text panel -->
        <div id="panel-text" class="tab-panel active">
          <textarea id="kw-reply" rows="5" placeholder="Balasan teks yang akan dikirim..."></textarea>
          <small class="hint">Gunakan *bold*, _italic_, ~coret~</small>
        </div>

        <!-- Image panel -->
        <div id="panel-image" class="tab-panel">
          <div class="upload-area" id="upload-area" onclick="document.getElementById('image-file').click()">
            <input type="file" id="image-file" accept="image/jpeg,image/png,image/gif,image/webp" onchange="handleFileSelect(this)">
            <div id="upload-placeholder">
              <div style="font-size:2rem">🖼️</div>
              <div>Klik untuk pilih gambar</div>
              <div class="text-muted text-sm">JPG, PNG, GIF, WEBP — maks 10MB</div>
            </div>
          </div>
          <div class="image-preview-wrap" id="image-preview-wrap" style="display:none">
            <img id="image-preview" src="" alt="Preview">
            <button type="button" class="btn btn-sm btn-danger" style="margin-top:6px" onclick="clearImage()">🗑 Hapus Gambar</button>
          </div>
          <div class="form-group" style="margin-top:12px">
            <label>Caption <span class="text-muted">(opsional)</span></label>
            <textarea id="kw-caption" rows="3" placeholder="Teks yang dikirim bersama gambar..."></textarea>
          </div>
        </div>
      </div>

      <!-- Priority & status -->
      <div class="form-row">
        <div class="form-group">
          <label>Prioritas</label>
          <input type="number" id="kw-priority" value="0" min="0" max="100">
        </div>
        <div class="form-group">
          <label>Status</label>
          <select id="kw-active">
            <option value="1">Aktif</option>
            <option value="0">Nonaktif</option>
          </select>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal()">Batal</button>
        <button type="button" id="submit-btn" class="btn btn-primary" onclick="saveKeyword()">Simpan</button>
      </div>
    </div>
  </div>
</div>

<script src="assets/js/app.js"></script>
<script>
const BOT_API_URL = '<?= BOT_API_URL ?>';
let replyType = 'text';
let uploadedFilename = null;

function setReplyType(type) {
    replyType = type;
    document.querySelectorAll('.reply-type-tab').forEach((t,i) => t.classList.toggle('active', (i===0&&type==='text')||(i===1&&type==='image')));
    document.getElementById('panel-text').classList.toggle('active', type==='text');
    document.getElementById('panel-image').classList.toggle('active', type==='image');
}

function handleFileSelect(input) {
    const file = input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = (e) => {
        document.getElementById('image-preview').src = e.target.result;
        document.getElementById('image-preview-wrap').style.display = 'block';
        document.getElementById('upload-placeholder').style.display = 'none';
    };
    reader.readAsDataURL(file);
    uploadedFilename = null; // will upload on save
}

function clearImage() {
    document.getElementById('image-file').value = '';
    document.getElementById('image-preview-wrap').style.display = 'none';
    document.getElementById('upload-placeholder').style.display = 'block';
    document.getElementById('kw-current-image').value = '';
    uploadedFilename = null;
}

function openModal(data = null) {
    uploadedFilename = null;
    document.getElementById('modal-title').textContent = data ? 'Edit Keyword' : 'Tambah Keyword';
    document.getElementById('kw-id').value = data?.id || '';
    document.getElementById('kw-keyword').value = data?.keyword || '';
    document.getElementById('kw-match-type').value = data?.match_type || 'partial';
    document.getElementById('kw-reply').value = data?.reply || '';
    document.getElementById('kw-priority').value = data?.priority ?? 0;
    document.getElementById('kw-active').value = (data?.is_active ?? 1) ? '1' : '0';
    document.getElementById('kw-caption').value = data?.image_caption || '';
    document.getElementById('kw-current-image').value = data?.image_path || '';
    clearImage();

    const type = data?.reply_type || 'text';
    setReplyType(type);

    // If editing an image keyword, show existing image preview
    if (type === 'image' && data?.image_path) {
        uploadedFilename = data.image_path;
        document.getElementById('image-preview').src = BOT_API_URL + '/uploads/' + data.image_path;
        document.getElementById('image-preview-wrap').style.display = 'block';
        document.getElementById('upload-placeholder').style.display = 'none';
    }

    document.getElementById('modal-overlay').classList.remove('hidden');
}

function editKeyword(data) { openModal(data); }

function closeModal(e) {
    if (!e || e.target === document.getElementById('modal-overlay')) {
        document.getElementById('modal-overlay').classList.add('hidden');
    }
}

async function uploadImage() {
    const fileInput = document.getElementById('image-file');
    if (!fileInput.files[0]) return null;

    const formData = new FormData();
    formData.append('image', fileInput.files[0]);

    const res = await fetch(`api/proxy.php?endpoint=/upload&method=POST`, {
        method: 'POST',
        body: formData,
    });
    const data = await res.json();
    if (data.filename) return data.filename;
    throw new Error(data.error || 'Upload gagal');
}

async function saveKeyword() {
    const id  = document.getElementById('kw-id').value;
    const btn = document.getElementById('submit-btn');
    btn.disabled = true;
    btn.textContent = 'Menyimpan...';

    try {
        let imagePath = document.getElementById('kw-current-image').value || uploadedFilename;

        // Upload new image if selected
        if (document.getElementById('image-file').files[0]) {
            btn.textContent = 'Mengupload gambar...';
            imagePath = await uploadImage();
        }

        if (replyType === 'image' && !imagePath) {
            showToast('Pilih gambar terlebih dahulu!', 'error');
            btn.disabled = false; btn.textContent = 'Simpan'; return;
        }

        const payload = {
            keyword:       document.getElementById('kw-keyword').value.trim(),
            match_type:    document.getElementById('kw-match-type').value,
            reply:         replyType === 'text' ? document.getElementById('kw-reply').value.trim() : '',
            reply_type:    replyType,
            image_path:    replyType === 'image' ? imagePath : null,
            image_caption: replyType === 'image' ? document.getElementById('kw-caption').value.trim() : null,
            priority:      parseInt(document.getElementById('kw-priority').value) || 0,
            is_active:     document.getElementById('kw-active').value === '1',
        };

        if (!payload.keyword) { showToast('Keyword wajib diisi!', 'error'); return; }
        if (replyType === 'text' && !payload.reply) { showToast('Balasan teks wajib diisi!', 'error'); return; }

        const method   = id ? 'PUT' : 'POST';
        const endpoint = id ? `/keywords/${id}` : '/keywords';

        const res = await fetch(`api/proxy.php?endpoint=${encodeURIComponent(endpoint)}&method=${method}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        const data = await res.json();

        if (res.ok && (data.success || data.id)) {
            showToast('Keyword berhasil disimpan! ✅', 'success');
            closeModal();
            setTimeout(() => location.reload(), 900);
        } else {
            showToast('Gagal: ' + (data.error || `HTTP ${res.status}`), 'error');
        }
    } catch (err) {
        showToast('Error: ' + err.message, 'error');
    }

    btn.disabled = false; btn.textContent = 'Simpan';
}

async function deleteKeyword(id, btn) {
    if (!confirm('Hapus keyword ini?')) return;
    btn.disabled = true;
    const res  = await fetch(`api/proxy.php?endpoint=${encodeURIComponent('/keywords/'+id)}&method=DELETE`, { method:'POST' });
    const data = await res.json();
    if (data.success) { document.getElementById('row-'+id)?.remove(); showToast('Keyword dihapus','success'); }
    else { showToast('Gagal: '+(data.error||'Unknown'),'error'); btn.disabled=false; }
}
</script>
</body>
</html>
