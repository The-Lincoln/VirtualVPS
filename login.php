<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$error = '';
if (APP_PASSWORD === '') {
    http_response_code(503);
    $error = 'Set VPS_PANEL_PASSWORD in the environment before using the control panel.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    if (!hash_equals((string)$_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        $error = 'Your session expired. Reload this page and try again.';
    } elseif (hash_equals(APP_PASSWORD, $password)) {
        session_regenerate_id(true);
        $_SESSION['authenticated'] = true;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        header('Location: index.php');
        exit;
    } else {
        http_response_code(401);
        $error = 'Incorrect password.';
    }
}
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in · VirtualVPS</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="login-page">
  <main class="login-card">
    <div class="text-center mb-4"><i class="bi bi-hdd-rack text-primary fs-1"></i><h1 class="h4 mt-2">VirtualVPS</h1><p class="text-secondary">Sign in to your management panel</p></div>
    <?php if ($error !== ''): ?><div class="alert alert-<?= APP_PASSWORD === '' ? 'warning' : 'danger' ?>"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if (APP_PASSWORD !== ''): ?>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
      <label class="form-label" for="password">Panel password</label>
      <input class="form-control mb-3" id="password" name="password" type="password" autocomplete="current-password" required autofocus>
      <button class="btn btn-primary w-100" type="submit">Sign in</button>
    </form>
    <?php endif; ?>
  </main>
</body>
</html>
