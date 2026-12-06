<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/installer.php';

if (is_installed()) {
    http_response_code(403);
    echo '<!DOCTYPE html><meta charset="utf-8"><link rel="stylesheet" href="assets/app.css"><body class="auth"><div class="authbox"><h1>Already installed</h1><p>Boards is already set up. <a href="./">Open it</a>.</p><p class="hint">To reinstall, delete config.php and empty the database first.</p></div>';
    exit;
}
if (app_config()) {
    // config.php exists but the app is not reachable: never let the web form overwrite it.
    http_response_code(503);
    echo '<!DOCTYPE html><meta charset="utf-8"><link rel="stylesheet" href="assets/app.css"><body class="auth"><div class="authbox"><h1>Database not reachable</h1><p>config.php exists, but Boards cannot use the database it points to.</p><p class="hint">Check that MySQL/MariaDB is running and the details in config.php are right. To start over, delete config.php and reload this page.</p></div>';
    exit;
}

$checks = [
    'PHP 8.1 or newer' => version_compare(PHP_VERSION, '8.1.0', '>='),
    'PDO MySQL driver (php-mysql)' => extension_loaded('pdo_mysql'),
    'mbstring (php-mbstring)' => extension_loaded('mbstring'),
    'Folder writable for config.php' => is_writable(__DIR__),
];
$templates = list_templates();
$result = null;
$f = $_POST + ['host' => 'localhost', 'port' => '3306', 'name' => 'boards', 'user' => 'boards', 'pass' => '', 'admin' => 'admin', 'admin_name' => '', 'tpl' => array_column($templates, 'slug')];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['pass2'] ?? '') !== ($_POST['admin_pass'] ?? '')) {
        $result = ['ok' => false, 'error' => 'The two admin passwords do not match.', 'config' => ''];
    } else {
        $result = run_install(
            ['driver' => 'mysql', 'host' => trim($f['host']), 'port' => (int)$f['port'], 'name' => trim($f['name']), 'user' => trim($f['user']), 'pass' => (string)$f['pass']],
            trim((string)$f['admin']), trim((string)$f['admin_name']), (string)($_POST['admin_pass'] ?? ''),
            array_values(array_intersect((array)($_POST['tpl'] ?? []), array_column($templates, 'slug')))
        );
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Install Boards</title>
<link rel="stylesheet" href="assets/app.css?v=<?= h(APP_VERSION) ?>">
</head>
<body class="auth">
<?php if ($result && $result['ok']): ?>
<div class="authbox">
  <div class="brand dark"><i></i>Boards</div>
  <h1>Installed</h1>
  <p>Boards v<?= h(APP_VERSION) ?> is ready.</p>
  <p class="hint">For safety you can now delete <code>install.php</code> – it locks itself anyway once installed.</p>
  <a class="btn pri wide" href="login.php">Sign in</a>
</div>
<?php else: ?>
<form class="authbox wide" method="post">
  <div class="brand dark"><i></i>Boards</div>
  <h1>Install</h1>
  <ul class="checks">
    <?php foreach ($checks as $label => $ok): ?><li class="<?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? '✓' : '✗' ?> <?= h($label) ?></li><?php endforeach; ?>
  </ul>
  <?php if ($result && !$result['ok']): ?>
    <p class="err"><?= h($result['error']) ?></p>
    <?php if ($result['config'] && !is_writable(__DIR__)): ?><textarea readonly rows="10"><?= h($result['config']) ?></textarea><?php endif; ?>
  <?php endif; ?>
  <h2>Database (MySQL / MariaDB)</h2>
  <p class="hint">Create an empty database and a user for it first (your web host's panel, or <code>install.sh</code> does it for you).</p>
  <div class="inl"><div><label>Host</label><input name="host" value="<?= h($f['host']) ?>" required></div><div style="flex:0 0 90px"><label>Port</label><input name="port" value="<?= h($f['port']) ?>"></div></div>
  <label>Database name</label><input name="name" value="<?= h($f['name']) ?>" required>
  <div class="inl"><div><label>DB user</label><input name="user" value="<?= h($f['user']) ?>" required></div><div><label>DB password</label><input name="pass" type="password" value="<?= h($f['pass']) ?>"></div></div>
  <h2>Admin account</h2>
  <div class="inl"><div><label>Username</label><input name="admin" value="<?= h($f['admin']) ?>" required></div><div><label>Display name</label><input name="admin_name" value="<?= h($f['admin_name']) ?>" placeholder="e.g. Mikael"></div></div>
  <div class="inl"><div><label>Password (8+ chars)</label><input name="admin_pass" type="password" required minlength="8"></div><div><label>Again</label><input name="pass2" type="password" required minlength="8"></div></div>
  <?php if ($templates): ?>
  <h2>Build templates</h2>
  <?php foreach ($templates as $t): ?>
    <label class="chk"><input type="checkbox" name="tpl[]" value="<?= h($t['slug']) ?>" <?= in_array($t['slug'], (array)$f['tpl'], true) ? 'checked' : '' ?>> <?= h($t['name']) ?> <span class="hint">– <?= (int)$t['boards'] ?> boards</span></label>
  <?php endforeach; ?>
  <?php endif; ?>
  <button class="btn pri wide">Install</button>
</form>
<?php endif; ?>
</body>
</html>
