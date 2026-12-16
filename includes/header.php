<?php
// includes/header.php - set $pageTitle sebelum include file ini
$user = current_user();
$current = basename($_SERVER['SCRIPT_NAME']);
$inAdmin = str_contains($_SERVER['SCRIPT_NAME'], '/admin/');
$taskCount = has_permission('document.approve') ? count(my_pending_approvals()) : 0;
$unread = unread_notification_count();
?>
<!doctype html>
<html lang="<?= e(html_lang()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? 'EDMS') ?> - EDMS</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <!-- Tailwind CSS v4.3.3 (build browser dari CDN). Dipakai bersama Bootstrap:
       semua class Tailwind diberi awalan "tw:" (contoh: tw:rounded-2xl tw:bg-white),
       dan reset CSS bawaan Tailwind (preflight) TIDAK dimuat agar tampilan Bootstrap tidak berubah. -->
  <style type="text/tailwindcss">
    @import "tailwindcss/theme.css" layer(theme) prefix(tw);
    @import "tailwindcss/utilities.css";
  </style>
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4.3.3"></script>
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
  <div class="container">
    <a class="navbar-brand fw-semibold" href="<?= BASE_URL ?>/dashboard.php"><i class="bi bi-folder2-open"></i> EDMS</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="mainNav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item">
          <a class="nav-link <?= $current === 'dashboard.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>/dashboard.php"><?= e(t('Dashboard')) ?></a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= $current === 'documents.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>/documents.php"><?= e(t('Dokumen')) ?></a>
        </li>
        <li class="nav-item">
          <a class="nav-link <?= $current === 'search.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>/search.php"><?= e(t('Cari')) ?></a>
        </li>
        <?php if (has_permission('document.upload')): ?>
        <li class="nav-item">
          <a class="nav-link <?= $current === 'upload.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>/upload.php"><?= e(t('Upload')) ?></a>
        </li>
        <?php endif; ?>
        <li class="nav-item">
          <a class="nav-link <?= $current === 'tasks.php' ? 'active' : '' ?>" href="<?= BASE_URL ?>/tasks.php">
            <?= e(t('Tugas saya')) ?> <?php if ($taskCount): ?><span class="badge rounded-pill text-bg-warning"><?= $taskCount ?></span><?php endif; ?>
          </a>
        </li>
        <?php if (has_permission('user.manage') || has_permission('audit.view')): ?>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle <?= $inAdmin ? 'active' : '' ?>" href="#" data-bs-toggle="dropdown"><?= e(t('Admin')) ?></a>
          <ul class="dropdown-menu">
            <?php if (has_permission('user.manage')): ?>
              <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/users.php"><i class="bi bi-people"></i> <?= e(t('Kelola user')) ?></a></li>
              <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/departments.php"><i class="bi bi-building"></i> <?= e(t('Departemen')) ?></a></li>
              <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/folders.php"><i class="bi bi-folder"></i> <?= e(t('Folder')) ?></a></li>
              <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/reindex.php"><i class="bi bi-arrow-repeat"></i> <?= e(t('Reindex pencarian')) ?></a></li>
              <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/sus_report.php"><i class="bi bi-clipboard-data"></i> <?= e(t('Hasil SUS')) ?></a></li>
            <?php endif; ?>
            <?php if (has_permission('audit.view')): ?>
              <li><a class="dropdown-item" href="<?= BASE_URL ?>/admin/audit.php"><i class="bi bi-journal-text"></i> <?= e(t('Audit log')) ?></a></li>
            <?php endif; ?>
          </ul>
        </li>
        <?php endif; ?>
      </ul>
      <?php if ($current !== 'search.php'): ?>
      <form class="d-flex me-3 my-2 my-lg-0" method="get" action="<?= BASE_URL ?>/search.php" role="search">
        <input class="form-control form-control-sm" type="search" name="q" placeholder="<?= e(t('Cari dokumen...')) ?>" aria-label="<?= e(t('Cari dokumen')) ?>" maxlength="200">
      </form>
      <?php endif; ?>
      <a class="nav-link text-white me-3 position-relative" href="<?= BASE_URL ?>/notifications.php" title="<?= e(t('Notifikasi')) ?>">
        <i class="bi bi-bell fs-5"></i>
        <?php if ($unread): ?>
          <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger"><?= $unread ?></span>
        <?php endif; ?>
      </a>
      <div class="dropdown me-2">
        <a class="nav-link dropdown-toggle text-white" href="#" data-bs-toggle="dropdown" title="<?= e(t('Bahasa')) ?>">
          <i class="bi bi-globe2"></i> <?= e(LANGUAGES[current_lang()]['short']) ?>
        </a>
        <ul class="dropdown-menu dropdown-menu-end">
          <?= lang_switcher('dropdown') ?>
        </ul>
      </div>
      <div class="dropdown">
        <a class="nav-link dropdown-toggle text-white" href="#" data-bs-toggle="dropdown">
          <i class="bi bi-person-circle"></i> <?= e($user['name']) ?>
        </a>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><span class="dropdown-item-text small text-muted"><?= e(implode(', ', $user['roles'])) ?></span></li>
          <li><a class="dropdown-item" href="<?= BASE_URL ?>/profile.php"><i class="bi bi-person"></i> <?= e(t('Profil & password')) ?></a></li>
          <li><a class="dropdown-item" href="<?= BASE_URL ?>/survey.php"><i class="bi bi-ui-checks"></i> <?= e(t('Kuesioner')) ?></a></li>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item" href="<?= BASE_URL ?>/logout.php"><i class="bi bi-box-arrow-right"></i> <?= e(t('Logout')) ?></a></li>
        </ul>
      </div>
    </div>
  </div>
</nav>
<main class="container py-4">
<?php foreach (get_flashes() as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show">
    <?= e($f['message']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endforeach; ?>