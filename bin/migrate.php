<?php
declare(strict_types=1);
/* Applies new database migrations. Run after every git pull (update.sh does it). */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
require dirname(__DIR__) . '/lib/bootstrap.php';

if (!app_config()) {
    fwrite(STDERR, "No config.php – run install first.\n");
    exit(1);
}
$before = schema_version(db());
$applied = migrate(db());
echo $applied
    ? 'Database updated: schema ' . $before . ' → ' . end($applied) . "\n"
    : 'Database already up to date (schema ' . $before . ")\n";
echo 'Boards v' . APP_VERSION . "\n";
