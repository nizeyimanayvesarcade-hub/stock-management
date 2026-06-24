<?php
$csrfToken = generateCsrfToken();
// Default values – override in each page before including
if (!isset($pageTitle)) $pageTitle = 'Dashboard';
if (!isset($activeMenu)) $activeMenu = 'dashboard';

require_once 'config.php'; // Only loaded once thanks to require_once

// Fetch current user details
$currentUser = [];
if (isLoggedIn()) {
    $stmt = $pdo->prepare(
        "SELECT u.*, s.name as station_name 
         FROM users u 
         LEFT JOIN stations s ON u.station_id = s.id 
         WHERE u.id = ?"
    );
    $stmt->execute([$_SESSION['user_id']]);
    $currentUser = $stmt->fetch();
}

$isAdmin = isAdmin();
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pageTitle) ?> — Coffee Stock Management</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="layout.css">
<link rel="stylesheet" href="style.css">
</head>
<body>
  <input type="hidden" name="csrf_token" value="<?= $csrfToken ?>">
<div class="app-layout">

  <!-- Sidebar -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
      <div class="brand-icon">☕</div>
      <div>
        <div class="brand-name">CWS Stock</div>
        <div class="brand-role"><?= $isAdmin ? '⚡ Admin' : '👤 User' ?></div>
      </div>
    </div>

    <nav class="sidebar-nav">
      <div class="nav-section">MAIN</div>
      <a href="dashboard.php" class="nav-item <?= $activeMenu === 'dashboard' ? 'active' : '' ?>">
        <span class="nav-icon">📊</span> Dashboard
      </a>

      <?php if ($isAdmin): ?>
      <div class="nav-section">MANAGEMENT</div>
      <a href="stations.php" class="nav-item <?= $activeMenu === 'stations' ? 'active' : '' ?>">
        <span class="nav-icon">🏭</span> CWS Stations
      </a>
      <a href="users.php" class="nav-item <?= $activeMenu === 'users' ? 'active' : '' ?>">
        <span class="nav-icon">👥</span> Users
      </a>
      <a href="parchment_types.php" class="nav-item <?= $activeMenu === 'parchment_types' ? 'active' : '' ?>">
        <span class="nav-icon">📦</span> Parchment Types
      </a>
            <a href="adjustments.php" class="nav-item <?= $activeMenu === 'adjustments' ? 'active' : '' ?>">
  <span class="nav-icon">🔧</span> Adjustments
</a>

<a href="settings.php " class="nav-item <?= $activeMenu === 'settings' ? 'active' : '' ?>">
  <span class="nav-icon">⚙️</span> Settings & Users
</a>
      <?php endif; ?>

      <div class="nav-section">STOCK</div>
      <a href="cherries.php" class="nav-item <?= $activeMenu === 'cherries' ? 'active' : '' ?>">
        <span class="nav-icon">🍒</span> Cherries Received
      </a>
      <a href="production.php" class="nav-item <?= $activeMenu === 'production' ? 'active' : '' ?>">
        <span class="nav-icon">📥</span> Production (Stock In)
      </a>
      <a href="transfer.php" class="nav-item <?= $activeMenu === 'transfer' ? 'active' : '' ?>">
        <span class="nav-icon">🚛</span> Transfers
      </a>
      <a href="stock.php" class="nav-item <?= $activeMenu === 'stock' ? 'active' : '' ?>">
        <span class="nav-icon">📋</span> Stock Balances
      </a>
      <?php if ($isAdmin): ?>
      <a href="sale.php" class="nav-item <?= $activeMenu === 'sale' ? 'active' : '' ?>">
        <span class="nav-icon">💰</span> Sales
      </a>
      <?php endif; ?>



      <div class="nav-section">REPORTS</div>
      <a href="reports.php" class="nav-item <?= $activeMenu === 'reports' ? 'active' : '' ?>">
        <span class="nav-icon">📊</span> Reports
      </a>
      <a href="expected_report.php" class="nav-item <?= $activeMenu === 'expected_report' ? 'active' : '' ?>">
        <span class="nav-icon">📈</span> Expected Parchment
      </a>
    </nav>

    <div class="sidebar-footer">
      <div class="user-info">
        <div class="user-avatar">
          <?= isset($currentUser['full_name']) ? strtoupper(substr($currentUser['full_name'], 0, 1)) : '?' ?>
        </div>
        <div>
          <div class="user-name"><?= htmlspecialchars($currentUser['full_name'] ?? 'User') ?></div>
          <div class="user-station">
            <?= htmlspecialchars($currentUser['station_name'] ?? ($isAdmin ? 'All Stations' : 'Unknown')) ?>
          </div>
        </div>
      </div>
      <button id="themeToggle" class="btn-logout" style="background:transparent;border:1px solid var(--text-color);color:var(--text-color);margin-bottom:8px;">🌙</button>
      <a href="logout.php" class="btn-logout">Logout</a>
    </div>
    
  </aside>

  <!-- Main -->
  <div class="main-content">
    <header class="top-bar">
      <button class="menu-toggle" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h1 class="page-title"><?= htmlspecialchars($pageTitle) ?></h1>
      <div class="top-right">
        <span class="date-badge"><?= date('D, M j Y') ?></span>

        <?php $flash = getFlash(); ?>
<?php if ($flash): ?>
<div class="toast align-items-center text-bg-<?= $flash['type'] ?> border-0 position-fixed bottom-0 end-0 m-3" role="alert" id="liveToast">
  <div class="d-flex">
    <div class="toast-body"><?= htmlspecialchars($flash['message']) ?></div>
    <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast"></button>
  </div>
</div>
<script>
  window.addEventListener('load', () => {
    const toastEl = document.getElementById('liveToast');
    if (toastEl) new bootstrap.Toast(toastEl).show();
  });
</script>
<?php endif; ?>
      </div>
      
    </header>
    <div class="content-area">