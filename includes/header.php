<?php
/**
 * InvoQuick — includes/header.php
 * Sticky Bootstrap 5 navbar + <head>. Included at top of every page.
 *
 * Expects $pageTitle to be set before including.
 */

declare(strict_types=1);

$currentUser  = getCurrentUser();
$isLoggedIn   = !empty($currentUser);
$pageTitle    = isset($pageTitle) ? e($pageTitle) . ' — ' . APP_NAME : APP_NAME;
$currentPath  = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="<?= isset($metaDesc) ? e($metaDesc) : 'InvoQuick — Professional invoice generator for freelancers. Create, send, get paid via card from anywhere in the world.' ?>">
  <title><?= $pageTitle ?></title>


  <!-- PWA & Mobile Web App Manifest (iOS, Android, Huawei, PC) -->
  <link rel="manifest" href="<?= APP_URL ?>/manifest.json">
  <meta name="theme-color" content="#4F46E5">
  <meta name="mobile-web-app-capable" content="yes">
  
  <!-- Apple iOS Safari Web App Settings -->
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="<?= APP_NAME ?>">
  <link rel="apple-touch-icon" href="<?= APP_URL ?>/assets/icons/apple-touch-icon.png">

  <!-- Favicon -->
  <link rel="icon" type="image/png" sizes="192x192" href="<?= APP_URL ?>/assets/icons/icon-192.png">
  <link rel="shortcut icon" href="<?= APP_URL ?>/assets/icons/icon-192.png">

  <!-- Google Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">

  <!-- Bootstrap 5.3.3 CSS (Latest) -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

  <!-- Bootstrap Icons 1.11.3 -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

  <!-- App Styles -->
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">

  <?= isset($extraHead) ? $extraHead : '' ?>
</head>
<body data-app-url="<?= APP_URL ?>">

<!-- ── Navbar ──────────────────────────────────────────── -->
<nav class="navbar navbar-expand-lg app-navbar sticky-top" id="appNavbar">
  <div class="container">

    <!-- Brand -->
    <a class="navbar-brand brand-logo" href="<?= APP_URL ?>/<?= $isLoggedIn ? 'dashboard.php' : '' ?>">
      <span class="brand-icon"><i class="bi bi-lightning-fill"></i></span>
      <span class="brand-text"><?= APP_NAME ?></span>
    </a>

    <!-- Hamburger -->
    <button class="navbar-toggler border-0" type="button"
            data-bs-toggle="collapse" data-bs-target="#navbarMain"
            aria-controls="navbarMain" aria-expanded="false"
            aria-label="Toggle navigation">
      <i class="bi bi-list fs-4"></i>
    </button>

    <div class="collapse navbar-collapse" id="navbarMain">

      <?php if ($isLoggedIn): ?>
      <!-- Logged-in nav links -->
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
          <a class="nav-link nav-link-app <?= $currentPath === 'dashboard.php' ? 'active' : '' ?>"
             href="<?= APP_URL ?>/dashboard.php">
            <i class="bi bi-grid-1x2-fill me-1"></i>Dashboard
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link nav-link-app <?= $currentPath === 'invoices.php' || $currentPath === 'invoice_form.php' || $currentPath === 'invoice_view.php' ? 'active' : '' ?>"
             href="<?= APP_URL ?>/invoices.php">
            <i class="bi bi-file-earmark-text-fill me-1"></i>Invoices
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link nav-link-app <?= $currentPath === 'clients.php' ? 'active' : '' ?>"
             href="<?= APP_URL ?>/clients.php">
            <i class="bi bi-people-fill me-1"></i>Clients
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link nav-link-app <?= $currentPath === 'reports.php' ? 'active' : '' ?>"
             href="<?= APP_URL ?>/reports.php">
            <i class="bi bi-graph-up-arrow me-1"></i>Reports
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link nav-link-app <?= $currentPath === 'payments.php' ? 'active' : '' ?>"
             href="<?= APP_URL ?>/payments.php">
            <i class="bi bi-cash-stack me-1"></i>Payments
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link nav-link-app <?= $currentPath === 'feedback.php' ? 'active' : '' ?>"
             href="<?= APP_URL ?>/feedback.php">
            <i class="bi bi-headset me-1"></i>Support &amp; Feedback
          </a>
        </li>
      </ul>

      <!-- Right side (logged in) -->
      <div class="d-flex align-items-center gap-2 ms-auto">

        <?php if ($currentUser['plan'] === 'free'): ?>
        <a href="<?= APP_URL ?>/pricing.php" class="btn btn-upgrade btn-sm">
          <i class="bi bi-stars me-1"></i>Upgrade
        </a>
        <?php endif; ?>

        <a href="<?= APP_URL ?>/invoice_form.php" class="btn btn-primary btn-sm d-none d-md-inline-flex align-items-center gap-1">
          <i class="bi bi-plus-lg"></i>New Invoice
        </a>

        <!-- User Dropdown -->
        <div class="dropdown">
          <button class="btn p-0 border-0 bg-transparent d-flex align-items-center gap-2"
                  type="button" id="userMenuBtn"
                  data-bs-toggle="dropdown" aria-expanded="false">
            <span class="user-avatar"><?= strtoupper(substr($currentUser['name'], 0, 1)) ?></span>
            <span class="d-none d-lg-inline-flex flex-column text-start" style="max-width:140px">
              <small class="fw-semibold text-truncate" style="color:var(--text);line-height:1.2"><?= e($currentUser['name']) ?></small>
              <small class="badge-plan"><?= strtoupper($currentUser['plan']) ?></small>
            </span>
            <i class="bi bi-chevron-down small text-muted d-none d-lg-inline"></i>
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow" aria-labelledby="userMenuBtn"
              style="min-width:220px;border-radius:var(--radius-sm);border-color:var(--border)">
            <li class="px-3 py-2 border-bottom">
              <div class="fw-semibold" style="color:var(--text)"><?= e($currentUser['name']) ?></div>
              <div class="small text-muted"><?= e($currentUser['email']) ?></div>
              <span class="badge mt-1" style="background:var(--primary-light);color:var(--primary);font-size:.7rem">
                <?= strtoupper($currentUser['plan']) ?> PLAN
              </span>
            </li>
            <li>
              <a class="dropdown-item py-2" href="<?= APP_URL ?>/settings.php">
                <i class="bi bi-gear-fill me-2 text-muted"></i>Settings
              </a>
            </li>
            <li>
              <a class="dropdown-item py-2" href="<?= APP_URL ?>/settings.php?tab=billing">
                <i class="bi bi-credit-card-fill me-2 text-muted"></i>Billing
              </a>
            </li>
            <li>
              <a class="dropdown-item py-2" href="<?= APP_URL ?>/security_2fa.php">
                <i class="bi bi-shield-lock-fill me-2 text-success"></i>2FA Security
              </a>
            </li>
            <li>
              <a class="dropdown-item py-2" href="<?= APP_URL ?>/backup.php">
                <i class="bi bi-hdd-network-fill me-2 text-muted"></i>Offline Backup &amp; Export
              </a>
            </li>
            <li>
              <a class="dropdown-item py-2" href="<?= APP_URL ?>/invoice_form.php">
                <i class="bi bi-plus-circle-fill me-2 text-muted"></i>New Invoice
              </a>
            </li>
            <li>
              <a class="dropdown-item py-2" href="<?= APP_URL ?>/feedback.php">
                <i class="bi bi-chat-heart-fill me-2 text-primary"></i>Support &amp; Complaints
              </a>
            </li>
            <?php if ((int)$currentUser['id'] === 1): ?>
            <li>
              <a class="dropdown-item py-2" href="<?= APP_URL ?>/cluster_status.php">
                <i class="bi bi-hdd-rack-fill me-2 text-info"></i>Cluster &amp; Scaling
              </a>
            </li>
            <?php endif; ?>
            <li><hr class="dropdown-divider"></li>
            <li>
              <a class="dropdown-item py-2 text-danger" href="<?= APP_URL ?>/logout.php">
                <i class="bi bi-box-arrow-right me-2"></i>Logout
              </a>
            </li>
          </ul>
        </div>

      </div>
      <?php else: ?>
      <!-- Right side (logged out) -->
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
          <a class="nav-link nav-link-app <?= $currentPath === 'pricing.php' ? 'active' : '' ?>"
             href="<?= APP_URL ?>/pricing.php">Pricing</a>
        </li>
      </ul>
      <div class="d-flex align-items-center gap-2">
        <a href="<?= APP_URL ?>/login.php" class="btn btn-ghost btn-sm">Login</a>
        <a href="<?= APP_URL ?>/register.php" class="btn btn-primary btn-sm">
          <i class="bi bi-rocket-takeoff-fill me-1"></i>Get Started Free
        </a>
      </div>
      <?php endif; ?>

    </div>
  </div>
</nav>
<!-- ── /Navbar ─────────────────────────────────────────── -->
