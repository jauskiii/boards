<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

if (!is_installed()) { header('Location: install.php'); exit; }
start_session();
if (current_user()) { header('Location: ./'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        $error = 'Session expired – try again.';
    } elseif (login((string)($_POST['username'] ?? ''), (string)($_POST['password'] ?? ''))) {
        header('Location: ./');
        exit;
    } else {
        $error = 'Wrong username or password.';
    }
}
$name = app_config()['app']['name'] ?? 'Boards';
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sign in – <?= h($name) ?></title>
<link rel="stylesheet" href="assets/app.css?v=<?= h(APP_VERSION) ?>">
</head>
<body class="auth">
<form class="authbox" method="post" autocomplete="on">
  <div class="brand dark"><i></i><?= h($name) ?></div>
  <h1>Sign in</h1>
  <?php if ($error): ?><p class="err"><?= h($error) ?></p><?php endif; ?>
  <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
  <label for="u">Username</label>
  <input id="u" name="username" autocomplete="username" required autofocus value="<?= h($_POST['username'] ?? '') ?>">
  <label for="p">Password</label>
  <input id="p" name="password" type="password" autocomplete="current-password" required>
  <button class="btn pri wide">Sign in</button>
  <p class="hint">No account? Ask the admin to create one for you.</p>
</form>
</body>
</html>
