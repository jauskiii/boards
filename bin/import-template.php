<?php
declare(strict_types=1);
/*
 * Import a build template for a user from the command line:
 *   php bin/import-template.php <template-slug> <username>
 * Users can also do this themselves in the app ("New from build template").
 */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
require dirname(__DIR__) . '/lib/bootstrap.php';

[$_, $slug, $username] = $argv + [null, null, null];
if (!$slug || !$username) {
    echo "Usage: php bin/import-template.php <slug> <username>\nTemplates:\n";
    foreach (list_templates() as $t) echo "  {$t['slug']}  –  {$t['name']}\n";
    exit(1);
}
$u = one('SELECT id FROM users WHERE username = ?', [$username]);
if (!$u) { fwrite(STDERR, "No such user\n"); exit(1); }
$fid = import_template($slug, (int)$u['id']);
echo "Imported $slug as folder #$fid for $username\n";
