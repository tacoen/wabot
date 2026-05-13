<?php
require_once 'config.php';
requireLogin();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Placeholder — walini</title>
<link rel="stylesheet" href="assets/css/style.css">
<style>
.ph-table { width:100%; border-collapse:collapse; }
.ph-table th { text-align:left; padding:8px 12px; font-size:.78rem;
               text-transform:uppercase; letter-spacing:.04em;
               color:var(--text-muted); border-bottom:2px solid var(--border); }
.ph-table td { padding:10px 12px; border-bottom:1px solid var(--border);
               vertical-align:top; font-size:.88rem; }
.ph-table tr:last-child td { border-bottom:none; }
.ph-table tr:hover td { background:var(--bg-hover, rgba(255,255,255,.03)); }

.ph-tag { display:inline-flex; align-items:center; gap:6px;
          font-family:monospace; font-size:.85rem;
          background:rgba(37,211,102,.1); color:#25d366;
          border:1px solid rgba(37,211,102,.25);
          padding:2px 8px; border-radius:4px; white-space:nowrap; }

.ph-copy { background:none; border:1px solid var(--border); border-radius:4px;
           padding:1px 7px; font-size:.75rem; cursor:pointer; color:var(--text-muted);
           transition:.15s; line-height:1.6; }
.ph-copy:hover  { border-color:#25d366; color:#25d366; }
.ph-copy.copied { border-color:#25d366; color:#25d366; background:rgba(37,211,102,.1); }

.badge-sync  { background:rgba(37,211,102,.15); color:#25d366;
               font-size:.7rem; padding:1px 6px; border-radius:99px; white-space:nowrap; }
.badge-async { background:rgba(245,166,35,.15);  color:#f5a623;
               font-size:.7rem; padding:1px 6px; border-radius:99px; white-space:nowrap; }
.badge-loc   { background:rgba(86,156,214,.15);  color:#569cd6;
               font-size:.7rem; padding:1px 6px; border-radius:99px; white-space:nowrap; }

.section-title { font-size:.8rem; font-weight:700; text-transform:uppercase;
                 letter-spacing:.06em; color:var(--text-muted);
                 padding:10px 12px 4px; background:var(--bg-card);
                 border-bottom:1px solid var(--border); }

.example-box { background:var(--bg); border:1px solid var(--border); border-radius:8px;
               padding:14px 16px; font-family:monospace; font-size:.85rem;
               white-space:pre-wrap; line-height:1.7; margin-top:0; }
.example-box .ph { color:#25d366; }

.note { font-size:.78rem; color:var(--text-muted); margin-top:6px; display:block; }
</style>
</head>
<body>
<?php include 'partials/sidebar.php'; ?>
<main class="main-content">
  <?php include 'partials/topbar.php'; ?>
  <div class="page-body">

    <div class="page-header">
      <div>
        <h2>🏷️ Placeholder Reference</h2>
        <p class="text-muted">Daftar semua placeholder yang bisa digunakan di reply keyword dan menu</p>
      </div>
    </div>

    <div class="two-col" style="align-items:start">

      <!-- ── Tabel placeholder ─────────────────────────────── -->
      <div>
        <div class="card">
          <div class="card-body p-0">

            <!-- Sync -->
            <div class="section-title">🟢 Instant — selalu tersedia, tanpa delay</div>
            <table class="ph-table">
              <thead>
                <tr><th>Placeholder</th><th>Contoh nilai</th><th>Keterangan</th></tr>
              </thead>
              <tbody>
                <?php
                $sync = [
                    ['{nomor}',    '6281234567890',  'Nomor WhatsApp pengirim (tanpa @lid/@c.us)'],
                    ['{nama}',     'Budi Santoso',   'Nama display WhatsApp pengirim'],
                    ['{pesan}',    'harga produk',   'Pesan asli yang dikirim user'],
                    ['{platform}', 'android',        'Perangkat pengirim: android / ios / desktop'],
                    ['{jam}',      '14:32',          'Jam saat pesan diterima'],
                    ['{tanggal}',  '09/05/2026',     'Tanggal saat pesan diterima'],
                    ['{hari}',     'Sabtu',          'Hari dalam bahasa Indonesia'],
                    ['{bot_nama}', 'MyShop Bot',     'Nama display WhatsApp bot (pushname)'],
                    ['{bot_nomor}','6281111111111',  'Nomor WhatsApp bot'],
                    ['{bot_name}', 'walini',         'Nama bot dari pengaturan dashboard'],
                ];
                foreach ($sync as [$ph, $ex, $desc]): ?>
                <tr>
                  <td><span class="ph-tag"><?= $ph ?> <button class="ph-copy" onclick="copyPh(this,'<?= $ph ?>')">copy</button></span></td>
                  <td><code><?= htmlspecialchars($ex) ?></code></td>
                  <td><?= $desc ?> <span class="badge-sync">sync</span></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>

            <!-- Async -->
            <div class="section-title">🟡 Async — hanya diambil jika placeholder ada di reply</div>
            <table class="ph-table">
              <tbody>
                <?php
                $async = [
                    ['{foto}',   'https://pps.whatsapp.net/…', 'URL foto profil pengirim (kosong jika private)', '~500ms'],
                    ['{status}', 'Busy',                       'Teks about/status pengirim (kosong jika private)', '~1-2 detik'],
                ];
                foreach ($async as [$ph, $ex, $desc, $delay]): ?>
                <tr>
                  <td><span class="ph-tag"><?= $ph ?> <button class="ph-copy" onclick="copyPh(this,'<?= $ph ?>')">copy</button></span></td>
                  <td><code><?= htmlspecialchars($ex) ?></code></td>
                  <td><?= $desc ?> <span class="badge-async">async ±<?= $delay ?></span></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>

            <!-- Lokasi current -->
            <div class="section-title">🔵 Lokasi pesan — hanya tersedia jika user kirim pin lokasi</div>
            <table class="ph-table">
              <tbody>
                <?php
                $loc = [
                    ['{lokasi_lat}',  '-7.2575',                              'Latitude dari pin lokasi yang dikirim'],
                    ['{lokasi_lng}',  '112.7521',                             'Longitude dari pin lokasi yang dikirim'],
                    ['{lokasi_nama}', 'Surabaya, Jawa Timur',                 'Nama lokasi dari WhatsApp (jika ada)'],
                    ['{lokasi_url}',  'https://maps.google.com/?q=-7.26,112.75', 'Link Google Maps langsung buka titik lokasi'],
                ];
                foreach ($loc as [$ph, $ex, $desc]): ?>
                <tr>
                  <td><span class="ph-tag"><?= $ph ?> <button class="ph-copy" onclick="copyPh(this,'<?= $ph ?>')">copy</button></span></td>
                  <td><code style="font-size:.78rem"><?= htmlspecialchars($ex) ?></code></td>
                  <td><?= $desc ?> <span class="badge-loc">lokasi</span></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>

            <!-- Lokasi session -->
            <div class="section-title">🔵 Lokasi terakhir — dari lokasi yang pernah dikirim user (disimpan di session)</div>
            <table class="ph-table">
              <tbody>
                <?php
                $locSess = [
                    ['{lokasi_terakhir_lat}', '-7.2575',                              'Latitude lokasi terakhir user'],
                    ['{lokasi_terakhir_lng}', '112.7521',                             'Longitude lokasi terakhir user'],
                    ['{lokasi_terakhir_url}', 'https://maps.google.com/?q=-7.26,112.75', 'Link Maps lokasi terakhir user'],
                ];
                foreach ($locSess as [$ph, $ex, $desc]): ?>
                <tr>
                  <td><span class="ph-tag"><?= $ph ?> <button class="ph-copy" onclick="copyPh(this,'<?= $ph ?>')">copy</button></span></td>
                  <td><code style="font-size:.78rem"><?= htmlspecialchars($ex) ?></code></td>
                  <td><?= $desc ?> <span class="badge-loc">session</span></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>

          </div>
        </div>
      </div>

      <!-- ── Contoh penggunaan ──────────────────────────────── -->
      <div style="display:flex;flex-direction:column;gap:16px;">

        <div class="card">
          <div class="card-header"><h3>💡 Contoh penggunaan</h3></div>
          <div class="card-body" style="display:flex;flex-direction:column;gap:16px;">

            <div>
              <p class="text-muted text-sm" style="margin-bottom:6px">Sapa pengirim dengan nama & waktu:</p>
              <div class="example-box">Halo <span class="ph">{nama}</span>! 👋
Selamat datang di layanan kami.
Hari ini hari <span class="ph">{hari}</span>, <span class="ph">{tanggal}</span> pukul <span class="ph">{jam}</span>.
Ada yang bisa kami bantu?</div>
            </div>

            <div>
              <p class="text-muted text-sm" style="margin-bottom:6px">Konfirmasi nomor pengirim:</p>
              <div class="example-box">Nomor WhatsApp kamu terdaftar sebagai:
📱 +<span class="ph">{nomor}</span>

Apakah nomor ini benar?</div>
            </div>

            <div>
              <p class="text-muted text-sm" style="margin-bottom:6px">Balas setelah user kirim lokasi:</p>
              <div class="example-box">📍 Lokasi kamu diterima!
Koordinat: <span class="ph">{lokasi_lat}</span>, <span class="ph">{lokasi_lng}</span>
Nama: <span class="ph">{lokasi_nama}</span>
Buka di Maps: <span class="ph">{lokasi_url}</span></div>
              <span class="note">⚠️ Set di Pengaturan → "Balasan Lokasi"</span>
            </div>

            <div>
              <p class="text-muted text-sm" style="margin-bottom:6px">Keyword yang minta user kirim lokasi dulu:</p>
              <div class="example-box">Lokasi terakhir kamu:
<span class="ph">{lokasi_terakhir_url}</span>

Kalau belum kirim lokasi, silakan kirim
pin lokasi kamu terlebih dahulu 📍</div>
            </div>

            <div>
              <p class="text-muted text-sm" style="margin-bottom:6px">Info perangkat pengirim:</p>
              <div class="example-box">Terima kasih sudah menghubungi kami!
Bot: <span class="ph">{bot_name}</span>
Platform kamu: <span class="ph">{platform}</span></div>
            </div>

          </div>
        </div>

        <div class="card">
          <div class="card-header"><h3>ℹ️ Catatan penting</h3></div>
          <div class="card-body" style="font-size:.875rem;line-height:1.7">
            <p>• Placeholder <strong>tidak case-sensitive</strong>: <code>{Nama}</code> sama dengan <code>{nama}</code></p>
            <p>• Placeholder <strong>{foto}</strong> dan <strong>{status}</strong> hanya diambil jika ada di teks reply — tidak mempengaruhi performa keyword lain</p>
            <p>• <strong>{lokasi_*}</strong> hanya terisi jika user mengirim pin lokasi WhatsApp (bukan teks alamat)</p>
            <p>• <strong>{lokasi_terakhir_*}</strong> tersimpan per-user di session DB — bisa dipakai di keyword teks biasa selama user pernah kirim lokasi</p>
            <p>• Placeholder yang tidak ada datanya (misal foto private) akan diganti dengan <em>string kosong</em></p>
          </div>
        </div>

      </div>
    </div><!-- /two-col -->

  </div><!-- /page-body -->
</main>

<script src="assets/js/app.js"></script>
<script>
function copyPh(btn, text) {
    navigator.clipboard.writeText(text).then(() => {
        btn.textContent = '✓';
        btn.classList.add('copied');
        setTimeout(() => { btn.textContent = 'copy'; btn.classList.remove('copied'); }, 1500);
    }).catch(() => {
        // fallback
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.cssText = 'position:fixed;left:-9999px';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        btn.textContent = '✓';
        btn.classList.add('copied');
        setTimeout(() => { btn.textContent = 'copy'; btn.classList.remove('copied'); }, 1500);
    });
}
</script>
</body>
</html>