<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$currentUser = $_SESSION['user'] ?? null;
?>
<header class="top-header">
    <div style="display: flex; align-items: center; gap: 16px;">
        <button id="toggle-sidebar" class="toggle-sidebar-btn">
            <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
        </button>
        <h1 class="page-title"><?php echo htmlspecialchars($pageTitle ?? 'LMS Attendance'); ?></h1>
    </div>
    
    <div class="header-actions">
        <!-- Theme Toggle -->
        <button id="theme-toggle" class="theme-toggle-btn" title="Toggle Theme">☀️</button>
        
        <!-- Welcome badge -->
        <div style="display: flex; align-items: center; gap: 8px; font-size: 14px;">
            <span style="color: var(--text-muted);">Halo,</span>
            <strong><?php echo htmlspecialchars($currentUser['nama'] ?? 'User'); ?></strong>
        </div>
        
        <!-- Logout action -->
        <a href="<?php echo $base; ?>logout.php" class="btn btn-secondary" style="padding: 8px 16px; font-size: 13px; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px;">
            <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
            Keluar
        </a>
    </div>
</header>
