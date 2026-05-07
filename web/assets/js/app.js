// assets/js/app.js — Shared dashboard utilities

// ── Toast ─────────────────────────────────────────────────────
(function () {
    const container = document.createElement('div');
    container.id = 'toast-container';
    document.body.appendChild(container);
})();

function showToast(message, type = 'success', duration = 3000) {
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.textContent = (type === 'success' ? '✅ ' : '❌ ') + message;
    document.getElementById('toast-container').appendChild(toast);
    setTimeout(() => toast.remove(), duration);
}

// ── Format helpers ────────────────────────────────────────────
function formatTime(dateStr) {
    if (!dateStr) return '—';
    const d = new Date(dateStr);
    const now = new Date();
    const diff = now - d;

    if (diff < 60000) return 'Baru saja';
    if (diff < 3600000) return Math.floor(diff / 60000) + ' mnt lalu';
    if (diff < 86400000) return Math.floor(diff / 3600000) + ' jam lalu';

    return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
}

function escHtml(str) {
    if (!str) return '';
    return str
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

// ── API fetch helper ──────────────────────────────────────────
/**
 * Thin wrapper around proxy.php for JSON API calls.
 *   apiFetch('/keywords')              → GET
 *   apiFetch('/keywords/5', 'DELETE')  → DELETE
 *   apiFetch('/keywords', 'POST', {…}) → POST with JSON body
 *
 * Returns { ok, status, data } — never throws (errors become ok:false).
 */
async function apiFetch(endpoint, method = 'GET', body = null) {
    const url  = `api/proxy.php?endpoint=${encodeURIComponent(endpoint)}&method=${method}`;
    const opts = { method: 'POST' }; // proxy always receives POST from the browser
    if (body !== null) {
        opts.headers = { 'Content-Type': 'application/json' };
        opts.body    = JSON.stringify(body);
    }
    try {
        const res  = await fetch(url, opts);
        const data = await res.json().catch(() => ({}));
        return { ok: res.ok, status: res.status, data };
    } catch (err) {
        return { ok: false, status: 0, data: { error: err.message } };
    }
}

// ── Modal helpers ─────────────────────────────────────────────
/**
 * Open or close the page's single #modal-overlay.
 *   modalToggle(true)        → open
 *   modalToggle(false)       → close (from button click)
 *   modalToggle(false, e)    → close only if user clicked the backdrop
 */
function modalToggle(open, e = null) {
    const overlay = document.getElementById('modal-overlay');
    if (!overlay) return;
    if (!open && e && e.target !== overlay) return; // only close on backdrop click
    overlay.classList.toggle('hidden', !open);
}
