<?php
declare(strict_types=1);
/* Database part of "install.sh doctor". */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
require dirname(__DIR__) . '/lib/bootstrap.php';

$ok = fn($m) => print("  \e[32m✔\e[0m $m\n");
$bad = fn($m) => print("  \e[33m!\e[0m $m\n");
try {
    $pdo = db();
    $ok('Database connection works (' . db_driver() . ')');
    $v = schema_version($pdo);
    $v > 0 ? $ok("Database schema version $v") : $bad('Database has no Boards tables – run: php bin/migrate.php');
    $n = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $n > 0 ? $ok("$n user(s): " . implode(', ', array_column(all('SELECT username FROM users ORDER BY id LIMIT 10'), 'username'))) : $bad('No users');
    $ok((int)$pdo->query('SELECT COUNT(*) FROM folders')->fetchColumn() . ' folder(s), ' . (int)$pdo->query('SELECT COUNT(*) FROM boards')->fetchColumn() . ' board(s)');
} catch (Throwable $e) {
    $bad('Database problem: ' . $e->getMessage());
}
