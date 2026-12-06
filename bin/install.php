<?php
declare(strict_types=1);
/*
 * Command line installer (used by install.sh).
 *   php bin/install.php --db-host=localhost --db-name=boards --db-user=boards --db-pass=... \
 *       --admin=mikael --admin-name="Mikael" [--templates=all|none|slug,slug] [--driver=sqlite]
 * The admin password is read from the BOARDS_ADMIN_PASS environment variable,
 * or asked for interactively, so it never shows up in the process list.
 */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
require dirname(__DIR__) . '/lib/bootstrap.php';
require dirname(__DIR__) . '/lib/installer.php';

$o = getopt('', ['driver::', 'db-host::', 'db-port::', 'db-name::', 'db-user::', 'db-pass::', 'db-path::', 'admin:', 'admin-name::', 'templates::']);

function ask(string $q, bool $hidden = false): string
{
    echo $q;
    if ($hidden && DIRECTORY_SEPARATOR === '/') system('stty -echo');
    $v = trim((string)fgets(STDIN));
    if ($hidden && DIRECTORY_SEPARATOR === '/') { system('stty echo'); echo "\n"; }
    return $v;
}

$driver = $o['driver'] ?? 'mysql';
$db = $driver === 'sqlite'
    ? ['driver' => 'sqlite', 'path' => $o['db-path'] ?? (APP_ROOT . '/data/boards.sqlite')]
    : ['driver' => 'mysql', 'host' => $o['db-host'] ?? 'localhost', 'port' => (int)($o['db-port'] ?? 3306),
       'name' => $o['db-name'] ?? 'boards', 'user' => $o['db-user'] ?? 'boards', 'pass' => $o['db-pass'] ?? getenv('BOARDS_DB_PASS') ?: ''];

$admin = $o['admin'] ?? ask('Admin username: ');
$name = $o['admin-name'] ?? $admin;
$pass = getenv('BOARDS_ADMIN_PASS') ?: '';
while ($pass === '') {
    $a = ask('Admin password (8+ chars): ', true);
    $b = ask('Again: ', true);
    if ($a !== $b) { echo "Passwords do not match.\n"; continue; }
    if ($e = validate_password($a)) { echo $e . "\n"; continue; }
    $pass = $a;
}

$all = array_column(list_templates(), 'slug');
$t = $o['templates'] ?? 'all';
$tpl = $t === 'all' ? $all : ($t === 'none' ? [] : array_values(array_intersect(explode(',', $t), $all)));

if (is_file(APP_ROOT . '/config.php')) {
    fwrite(STDERR, "config.php already exists – Boards looks installed. Use update.sh to upgrade.\n");
    exit(1);
}
$r = run_install($db, $admin, $name, $pass, $tpl);
if (!$r['ok']) {
    fwrite(STDERR, 'Install failed: ' . $r['error'] . "\n");
    exit(1);
}
echo "Installed Boards v" . APP_VERSION . " (templates: " . ($tpl ? implode(', ', $tpl) : 'none') . ")\n";
