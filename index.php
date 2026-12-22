<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
  <title><?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg border-bottom sticky-top bg-body-tertiary">
  <div class="container-fluid px-4">
    <a class="navbar-brand fw-bold" href="#overview"><i class="bi bi-hdd-rack text-primary me-2"></i>VirtualVPS</a>
    <div class="d-flex align-items-center gap-3"><span class="badge text-bg-success">demo mode</span>
      <form method="post" action="logout.php" class="m-0"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"><button class="btn btn-sm btn-outline-secondary" type="submit">Sign out</button></form>
    </div>
  </div>
</nav>
<div class="container-fluid px-3 px-lg-4 py-4">
  <div class="row g-4">
    <aside class="col-lg-2"><nav class="list-group shadow-sm" id="navMenu" aria-label="Dashboard sections">
      <a class="list-group-item list-group-item-action active" data-view="overview" href="#overview"><i class="bi bi-speedometer2 me-2"></i>Overview</a>
      <a class="list-group-item list-group-item-action" data-view="services" href="#services"><i class="bi bi-gear me-2"></i>Services</a>
      <a class="list-group-item list-group-item-action" data-view="users" href="#users"><i class="bi bi-people me-2"></i>Users</a>
      <a class="list-group-item list-group-item-action" data-view="firewall" href="#firewall"><i class="bi bi-shield-lock me-2"></i>Firewall</a>
      <a class="list-group-item list-group-item-action" data-view="cron" href="#cron"><i class="bi bi-clock-history me-2"></i>Cron Jobs</a>
      <a class="list-group-item list-group-item-action" data-view="databases" href="#databases"><i class="bi bi-database me-2"></i>Databases</a>
      <a class="list-group-item list-group-item-action" data-view="dns" href="#dns"><i class="bi bi-globe2 me-2"></i>DNS</a>
      <a class="list-group-item list-group-item-action" data-view="logs" href="#logs"><i class="bi bi-journal-text me-2"></i>Logs</a>
      <a class="list-group-item list-group-item-action" data-view="settings" href="#settings"><i class="bi bi-sliders me-2"></i>Settings</a>
    </nav></aside>
    <main class="col-lg-10" id="viewRoot" aria-live="polite">
      <div class="text-center py-5 text-secondary"><div class="spinner-border"></div><p class="mt-3">Loading dashboard…</p></div>
    </main>
  </div>
</div>
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toastBox"></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
