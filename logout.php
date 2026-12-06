<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';
start_session();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
    logout();
}
header('Location: login.php');
