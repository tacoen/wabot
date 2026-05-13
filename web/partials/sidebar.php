<?php
$currentPage = basename($_SERVER['PHP_SELF']);
function navItem($href, $icon, $label, $current) {
    $active = basename($href) === $current ? 'active' : '';
    echo "<a href=\"{$href}\" class=\"nav-item {$active}\">{$icon} <span>{$label}</span></a>";
}
?>
<aside class="sidebar">
    <div class="sidebar-logo">
        <span class="logo-icon">💬</span>
        <span class="logo-text">walini</span>
    </div>
    <nav class="sidebar-nav">
        <?php
        navItem('index.php',        '🏠', 'Dashboard',    $currentPage);
        navItem('keywords.php',     '🔑', 'Keywords',     $currentPage);
        navItem('menus.php',        '📋', 'Menu',          $currentPage);
        navItem('ai.php',           '🤖', 'AI Chat',       $currentPage);
        navItem('placeholders.php', '🏷️',  'Placeholder',  $currentPage);
        navItem('logs.php',         '📜', 'Log Pesan',     $currentPage);
        navItem('settings.php',     '⚙️',  'Pengaturan',   $currentPage);
        ?>
    </nav>
    <div class="sidebar-footer">
        <a href="logout.php" class="nav-item nav-item-danger">🚪 <span>Keluar</span></a>
    </div>
</aside>