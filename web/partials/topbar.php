<?php
$pageTitle = [
    'index.php'        => 'Dashboard',
    'keywords.php'     => 'Keyword Auto-Reply',
    'menus.php'        => 'Menu Interaktif',
    'ai.php'           => 'AI Chat',
    'placeholders.php' => 'Placeholder Reference',
    'logs.php'         => 'Log Pesan',
    'settings.php'     => 'Pengaturan',
];
$current = basename($_SERVER['PHP_SELF']);
$title = $pageTitle[$current] ?? 'Dashboard';
?>
<header class="topbar">
    <div class="topbar-left">
        <button class="sidebar-toggle" onclick="document.querySelector('.sidebar').classList.toggle('open')">☰</button>
        <h1 class="page-title"><?= $title ?></h1>
    </div>
    <div class="topbar-right">
        <span id="bot-status-indicator" class="bot-status-pill">⏳ Memuat...</span>
        <button class="btn btn-sm btn-outline" id="toggle-bot-btn" onclick="toggleBot()">Pause/Resume Bot</button>
    </div>
</header>
<script>
// Fetch bot status once for the topbar pill, then broadcast a custom event
// so any page (e.g. index.php) can react without making a second request.
(async function initTopbarStatus() {
    const pill = document.getElementById('bot-status-indicator');
    const statusMap = {
        ready:        ['✅ Connected',  'pill-green'],
        qr:           ['📱 Scan QR',    'pill-yellow'],
        disconnected: ['❌ Disconnected','pill-red'],
        initializing: ['⏳ Init...',     'pill-gray'],
    };

    try {
        const res  = await fetch('api/proxy.php?endpoint=/status');
        const data = await res.json();

        const [label, cls] = statusMap[data.status] || ['❓ Unknown', 'pill-gray'];
        pill.textContent  = label + (data.bot_active ? '' : ' (Paused)');
        pill.className    = 'bot-status-pill ' + cls;

        // Broadcast so index.php's status banner can consume without a 2nd fetch
        window.dispatchEvent(new CustomEvent('wa:status', { detail: data }));
    } catch {
        pill.textContent = '⚠ API Offline';
    }
})();

async function toggleBot() {
    const { data } = await apiFetch('/bot/toggle', 'POST');
    showToast(data.bot_active ? 'Bot diaktifkan' : 'Bot dijeda', 'success');
    // Re-run the topbar status poll so the pill updates immediately
    initTopbarStatus?.();
}
</script>
