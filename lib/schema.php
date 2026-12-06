<?php
declare(strict_types=1);

/*
 * Database migrations. Never edit a released migration – add a new number.
 * Each migration gets the PDO and the driver name ('mysql' or 'sqlite').
 */
function migrations(): array
{
    return [
        1 => function (PDO $pdo, string $d): void {
            $pk   = $d === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
            $fk   = $d === 'sqlite' ? 'INTEGER' : 'INT UNSIGNED';
            $text = $d === 'sqlite' ? 'TEXT' : 'MEDIUMTEXT';
            $tail = $d === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            $pdo->exec("CREATE TABLE users (
                id $pk,
                username VARCHAR(64) NOT NULL UNIQUE,
                display_name VARCHAR(100) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                color VARCHAR(16) NOT NULL DEFAULT '#c99a2e',
                is_admin TINYINT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL
            )$tail");
            $pdo->exec("CREATE TABLE folders (
                id $pk,
                owner_id $fk NOT NULL,
                name VARCHAR(150) NOT NULL,
                choice VARCHAR(32) NOT NULL DEFAULT '',
                choice_label VARCHAR(100) NOT NULL DEFAULT '',
                template_slug VARCHAR(100) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL,
                FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
            )$tail");
            $pdo->exec("CREATE TABLE folder_shares (
                folder_id $fk NOT NULL,
                user_id $fk NOT NULL,
                role VARCHAR(8) NOT NULL DEFAULT 'view',
                PRIMARY KEY (folder_id, user_id),
                FOREIGN KEY (folder_id) REFERENCES folders(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            )$tail");
            $pdo->exec("CREATE TABLE boards (
                id $pk,
                folder_id $fk NOT NULL,
                name VARCHAR(150) NOT NULL,
                only_tag VARCHAR(100) NOT NULL DEFAULT '',
                position INT NOT NULL DEFAULT 0,
                needs_layout TINYINT NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (folder_id) REFERENCES folders(id) ON DELETE CASCADE
            )$tail");
            $pdo->exec("CREATE TABLE cards (
                id $pk,
                board_id $fk NOT NULL,
                type VARCHAR(16) NOT NULL,
                title VARCHAR(255) NOT NULL DEFAULT '',
                body $text,
                color VARCHAR(16) NOT NULL DEFAULT '#c99a2e',
                only_tag VARCHAR(100) NOT NULL DEFAULT '',
                x INT NOT NULL DEFAULT 0,
                y INT NOT NULL DEFAULT 0,
                w INT NOT NULL DEFAULT 300,
                position INT NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (board_id) REFERENCES boards(id) ON DELETE CASCADE
            )$tail");
            $pdo->exec("CREATE INDEX idx_cards_board ON cards(board_id)");
            $pdo->exec("CREATE INDEX idx_boards_folder ON boards(folder_id)");
        },
    ];
}

function schema_version(PDO $pdo): int
{
    $d = db_driver($pdo);
    $exists = $d === 'sqlite'
        ? $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='settings'")->fetchColumn()
        : $pdo->query("SHOW TABLES LIKE 'settings'")->fetchColumn();
    if (!$exists) return 0;
    $v = $pdo->query("SELECT v FROM settings WHERE k='schema_version'")->fetchColumn();
    return (int)$v;
}

/** Runs pending migrations. Returns list of applied versions. */
function migrate(PDO $pdo): array
{
    $d = db_driver($pdo);
    $tail = $d === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (k VARCHAR(64) NOT NULL PRIMARY KEY, v TEXT)$tail");
    $current = schema_version($pdo);
    $applied = [];
    foreach (migrations() as $ver => $fn) {
        if ($ver <= $current) continue;
        $fn($pdo, $d);
        $pdo->prepare("DELETE FROM settings WHERE k='schema_version'")->execute();
        $pdo->prepare("INSERT INTO settings (k, v) VALUES ('schema_version', ?)")->execute([(string)$ver]);
        $applied[] = $ver;
    }
    return $applied;
}
