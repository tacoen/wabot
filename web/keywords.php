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
<title>Keywords — walini</title>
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

/* Placeholder widget */
.ph-widget { display:flex; flex-wrap:wrap; gap:4px; margin-bottom:8px; }
.ph-btn    { font-size:.72rem; font-family:monospace; padding:2px 7px;
             border-radius:4px; border:1px solid rgba(37,211,102,.35);
             background:rgba(37,211,102,.08); color:#25d366;
             cursor:pointer; transition:.15s; white-space:nowrap; }
.ph-btn:hover { background:rgba(37,211,102,.2); }
.ph-widget-label { font-size:.72rem; color:var(--text-muted); width:100%;
                   margin-bottom:2px; }

/* System keyword (#update) UI */
.kw-system-badge { font-size:.7rem; padding:1px 6px; border-radius:99px;
                   background:rgba(150,150,150,.2); color:var(--text-muted, #999); margin-left:4px; }
.kw-action-badge { font-size:.7rem; padding:1px 6px; border-radius:99px;
                   background:rgba(53,130,220,.15); color:#5aaaff; margin-left:4px; }
.media-type-checks { display:flex; gap:14px; flex-wrap:wrap; padding:8px 0; }
.check-inline      { display:inline-flex; align-items:center; gap:6px; font-size:.9rem;
                     cursor:pointer; user-select:none; }
.check-inline input { margin:0; }
.input-readonly  { background:rgba(0,0,0,.15); color:var(--text-muted, #999); cursor:not-allowed; }
.save-media-divider { border:0; border-top:1px solid var(--border); margin:16px 0; }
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
                <?php if (!empty($kw['is_system'])): ?>
                  <span class="kw-system-badge" title="Keyword sistem — tidak bisa dihapus atau diubah namanya">🔒 sistem</span>
                <?php endif; ?>
                <?php if (($kw['action'] ?? null) === 'save_media'): ?>
                  <span class="kw-action-badge" title="Menyimpan media yang dikirim user">💾 simpan-media</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge badge-<?= $kw['match_type'] === 'exact' ? 'purple' : 'blue' ?>">
                  <?= $kw['match_type'] ?>
                </span>
              </td>
              <td class="reply-preview">
                <?php if (($kw['reply_type'] ?? 'text') === 'image'): ?>
                  <?php $imgFile = $kw['image_path'] ?? ''; ?>
                  <img src="api/proxy.php?img=<?= urlencode($imgFile) ?>"
                       style="max-height:48px;border-radius:4px;vertical-align:middle;"
                       alt="<?= htmlspecialchars($imgFile) ?>">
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
                <?php if (empty($kw['is_system'])): ?>
                <button class="btn btn-sm btn-danger" onclick="deleteKeyword(<?= $kw['id'] ?>, this)">🗑️</button>
                <?php endif; ?>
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
      <input type="hidden" id="kw-is-system" value="0">
      <input type="hidden" id="kw-action" value="">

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

      <div class="form-group">
        <label>Tipe Balasan</label>
        <div class="reply-type-tabs" id="reply-type-tabs">
          <button type="button" class="reply-type-tab active" onclick="setReplyType('text')">💬 Teks</button>
          <button type="button" class="reply-type-tab" onclick="setReplyType('image')">🖼️ Gambar</button>
          <button type="button" class="reply-type-tab" onclick="setReplyType('bash')">🖥️ Bash</button>
        </div>

        <!-- Text panel -->
        <div id="panel-text" class="tab-panel active">
          <!-- Placeholder widget -->
          <div class="ph-widget" id="ph-widget-reply">
            <span class="ph-widget-label">🏷️ Klik untuk sisipkan placeholder:</span>
          </div>
          <textarea id="kw-reply" rows="5" placeholder="Balasan teks yang akan dikirim..."></textarea>
          <small class="hint">Gunakan *bold*, _italic_, ~coret~ &nbsp;|&nbsp; <a href="placeholders.php" target="_blank">Lihat semua placeholder →</a></small>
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
            <!-- Placeholder widget for caption -->
            <div class="ph-widget" id="ph-widget-caption">
              <span class="ph-widget-label">🏷️ Klik untuk sisipkan placeholder di caption:</span>
            </div>
            <textarea id="kw-caption" rows="3" placeholder="Teks yang dikirim bersama gambar..."></textarea>
          </div>
        </div>

        <!-- Bash panel -->
        <div id="panel-bash" class="tab-panel">
          <div class="form-group">
            <label>Script (.sh)</label>
            <select id="kw-bash-script">
              <option value="">— Memuat daftar script... —</option>
            </select>
            <small class="hint">File <code>.sh</code> di folder <code>scripts/</code>. Harus <code>chmod +x</code> dan dimiliki oleh user yang dikonfigurasi di bawah.</small>
          </div>
          <div class="form-group">
            <label>Unix User (bash_user)</label>
            <input type="text" id="kw-bash-user" placeholder="contoh: tacoen" autocomplete="off">
            <small class="hint">
              User Unix yang harus menjadi <em>owner</em> file script tersebut.
            </small>
          </div>
        </div>
      </div>

      <!-- Save-media config — only visible for system rows with action=save_media -->
      <div id="save-media-config" style="display:none">
        <hr class="save-media-divider">
        <div class="form-group">
          <label style="display:block;margin-bottom:8px">⚙️ Pengaturan Simpan Media</label>
          <small class="hint" style="display:block;margin-bottom:12px">
            Saat user mengirim media dengan caption keyword ini, file akan disimpan ke server.
            Pesan sukses di atas adalah balasan teks jika berhasil; pesan gagal di bawah dikirim jika gagal.
          </small>
        </div>

        <div class="form-group">
          <label>Pesan Gagal</label>
          <textarea id="kw-failure-reply" rows="2" maxlength="500" placeholder="Pesan saat penyimpanan gagal..."></textarea>
          <small class="hint">
            <span id="failure-reply-counter">0</span>/500 karakter —
            Dikirim jika file terlalu besar (>20MB), jenis tidak diizinkan, atau gagal disimpan.
          </small>
        </div>

        <div class="form-group">
          <label>Jenis File yang Diizinkan</label>
          <div class="media-type-checks">
            <label class="check-inline"><input type="checkbox" id="mt-image"    value="image"> 🖼️ Gambar</label>
            <label class="check-inline"><input type="checkbox" id="mt-video"    value="video"> 🎬 Video</label>
            <label class="check-inline"><input type="checkbox" id="mt-audio"    value="audio"> 🎵 Audio</label>
            <label class="check-inline"><input type="checkbox" id="mt-document" value="document"> 📄 Dokumen</label>
          </div>
          <small class="hint">
            Catatan suara (voice note) selalu diabaikan untuk menghindari konflik dengan AI auto-respond.
            Batas ukuran file: 20MB.
          </small>
        </div>
      </div>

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
// ── Placeholder widget ────────────────────────────────────────
const PLACEHOLDERS = [
    '{nomor}','{nama}','{pesan}','{platform}','{jam}','{tanggal}','{hari}',
    '{bot_nama}','{bot_nomor}','{bot_name}',
    '{foto}','{status}',
    '{lokasi_lat}','{lokasi_lng}','{lokasi_nama}','{lokasi_url}',
    '{lokasi_terakhir_lat}','{lokasi_terakhir_lng}','{lokasi_terakhir_url}',
];

function buildPhWidget(containerId, targetId) {
    const container = document.getElementById(containerId);
    const label = container.querySelector('.ph-widget-label');
    PLACEHOLDERS.forEach(ph => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ph-btn';
        btn.textContent = ph;
        btn.onclick = () => insertPlaceholder(targetId, ph);
        container.appendChild(btn);
    });
}

function insertPlaceholder(targetId, ph) {
    const ta = document.getElementById(targetId);
    const start = ta.selectionStart;
    const end   = ta.selectionEnd;
    const val   = ta.value;
    ta.value = val.slice(0, start) + ph + val.slice(end);
    ta.selectionStart = ta.selectionEnd = start + ph.length;
    ta.focus();
}

// Build widgets on load
buildPhWidget('ph-widget-reply',   'kw-reply');
buildPhWidget('ph-widget-caption', 'kw-caption');

// ── Image URL helper ──────────────────────────────────────────
function imgUrl(filename) {
    return 'api/proxy.php?img=' + encodeURIComponent(filename);
}

let replyType = 'text';
let uploadedFilename = null;

function setReplyType(type) {
    replyType = type;
    document.querySelectorAll('.reply-type-tab').forEach((t,i) => {
        t.classList.toggle('active',
            (i===0 && type==='text') ||
            (i===1 && type==='image') ||
            (i===2 && type==='bash'));
    });
    document.getElementById('panel-text').classList.toggle('active',  type==='text');
    document.getElementById('panel-image').classList.toggle('active', type==='image');
    document.getElementById('panel-bash').classList.toggle('active',  type==='bash');
    if (type === 'bash') loadScripts();
}

// ── Load .sh scripts from /api/scripts ──────────────────────
async function loadScripts() {
    const sel = document.getElementById('kw-bash-script');
    if (!sel) return;
    try {
        const res  = await fetch('api/proxy.php?endpoint=/scripts&method=GET', { method: 'POST' });
        const list = await res.json();
        const cur  = sel.getAttribute('data-current') || sel.value || '';
        sel.innerHTML = list.length
            ? list.map(f => `<option value="${f}" ${f===cur?'selected':''}>${f}</option>`).join('')
            : '<option value="">— Tidak ada script di folder scripts/ —</option>';
    } catch {
        sel.innerHTML = '<option value="">— Gagal memuat daftar script —</option>';
    }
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
    uploadedFilename = null;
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
    const isSystem    = !!(data?.is_system);
    const isSaveMedia = (data?.action === 'save_media');

    document.getElementById('modal-title').textContent = data ? 'Edit Keyword' : 'Tambah Keyword';
    document.getElementById('kw-id').value = data?.id || '';
    document.getElementById('kw-keyword').value = data?.keyword || '';
    document.getElementById('kw-match-type').value = data?.match_type || 'partial';
    document.getElementById('kw-reply').value = data?.reply || '';
    document.getElementById('kw-priority').value = data?.priority ?? 0;
    document.getElementById('kw-active').value = (data?.is_active ?? 1) ? '1' : '0';
    document.getElementById('kw-caption').value = data?.image_caption || '';
    document.getElementById('kw-current-image').value = data?.image_path || '';
    document.getElementById('kw-is-system').value = isSystem ? '1' : '0';
    document.getElementById('kw-action').value = data?.action || '';
    clearImage();

    const type = data?.reply_type || 'text';
    setReplyType(type);

    if (type === 'image' && data?.image_path) {
        uploadedFilename = data.image_path;
        document.getElementById('image-preview').src = imgUrl(data.image_path);
        document.getElementById('image-preview-wrap').style.display = 'block';
        document.getElementById('upload-placeholder').style.display = 'none';
    }

    // ── Bash fields ──
    const bashScript = data?.bash_script || '';
    const bashUser   = data?.bash_user   || '';
    const bashSel    = document.getElementById('kw-bash-script');
    if (bashSel) {
        bashSel.setAttribute('data-current', bashScript);
        // populate will happen in loadScripts() when tab is activated
        bashSel.innerHTML = bashScript
            ? `<option value="${bashScript}" selected>${bashScript}</option>`
            : '<option value="">— pilih script —</option>';
    }
    const bashUserEl = document.getElementById('kw-bash-user');
    if (bashUserEl) bashUserEl.value = bashUser;

    // ── System-row UI adjustments ──
    const kwInput        = document.getElementById('kw-keyword');
    const matchTypeInput = document.getElementById('kw-match-type');
    const replyTypeTabs  = document.getElementById('reply-type-tabs');
    if (isSystem) {
        kwInput.readOnly = true;
        kwInput.classList.add('input-readonly');
        matchTypeInput.disabled = true;
        matchTypeInput.classList.add('input-readonly');
        // System rows always use text reply — hide the type switcher
        replyTypeTabs.style.display = 'none';
        setReplyType('text');
    } else {
        kwInput.readOnly = false;
        kwInput.classList.remove('input-readonly');
        matchTypeInput.disabled = false;
        matchTypeInput.classList.remove('input-readonly');
        replyTypeTabs.style.display = '';
    }

    // ── Save-media config block ──
    const saveMediaCfg = document.getElementById('save-media-config');
    if (isSaveMedia) {
        saveMediaCfg.style.display = 'block';
        document.getElementById('kw-failure-reply').value = data?.failure_reply || '';
        updateFailureReplyCounter();

        const allowed = (data?.allowed_media_types || '').split(',').map(s => s.trim()).filter(Boolean);
        ['image', 'video', 'audio', 'document'].forEach(t => {
            document.getElementById('mt-' + t).checked = allowed.includes(t);
        });
    } else {
        saveMediaCfg.style.display = 'none';
    }

    document.getElementById('modal-overlay').classList.remove('hidden');
}

function updateFailureReplyCounter() {
    const el = document.getElementById('kw-failure-reply');
    const counter = document.getElementById('failure-reply-counter');
    if (el && counter) counter.textContent = el.value.length;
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
    const res = await fetch(`api/proxy.php?endpoint=/upload&method=POST`, { method: 'POST', body: formData });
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
            bash_script:   replyType === 'bash'  ? (document.getElementById('kw-bash-script')?.value || '') : null,
            bash_user:     replyType === 'bash'  ? (document.getElementById('kw-bash-user')?.value.trim() || '') : null,
            priority:      parseInt(document.getElementById('kw-priority').value) || 0,
            is_active:     document.getElementById('kw-active').value === '1',
        };

        // Save-media fields — only sent when editing a save_media row.
        // API enforces immutability of `keyword` and `action` for system rows.
        const isSaveMedia = document.getElementById('kw-action').value === 'save_media';
        if (isSaveMedia) {
            const failureReply = document.getElementById('kw-failure-reply').value.trim();
            if (failureReply.length > 500) {
                showToast('Pesan gagal maksimal 500 karakter', 'error');
                btn.disabled = false; btn.textContent = 'Simpan'; return;
            }
            const checkedTypes = ['image','video','audio','document']
                .filter(t => document.getElementById('mt-' + t).checked);
            if (checkedTypes.length === 0) {
                showToast('Pilih minimal satu jenis file', 'error');
                btn.disabled = false; btn.textContent = 'Simpan'; return;
            }
            payload.action              = 'save_media';
            payload.failure_reply       = failureReply;
            payload.allowed_media_types = checkedTypes.join(',');
        }

        if (!payload.keyword) { showToast('Keyword wajib diisi!', 'error'); btn.disabled=false; btn.textContent='Simpan'; return; }
        if (replyType === 'text' && !payload.reply) { showToast('Balasan teks wajib diisi!', 'error'); btn.disabled=false; btn.textContent='Simpan'; return; }
        if (replyType === 'bash' && !payload.bash_script) { showToast('Pilih script terlebih dahulu!', 'error'); btn.disabled=false; btn.textContent='Simpan'; return; }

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

// Wire up failure-reply character counter
document.addEventListener('DOMContentLoaded', () => {
    const el = document.getElementById('kw-failure-reply');
    if (el) el.addEventListener('input', updateFailureReplyCounter);
});
</script>
</body>
</html>