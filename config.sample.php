<?php
// Copy to config.php (the installers do this for you).
return [
    'db' => [
        'driver' => 'mysql',          // mysql (MySQL/MariaDB) or sqlite
        'host'   => 'localhost',
        'port'   => 3306,
        'name'   => 'boards',
        'user'   => 'boards',
        'pass'   => 'change-me',
        'path'   => __DIR__ . '/data/boards.sqlite', // sqlite only
    ],
    'app' => [
        'name' => 'Boards',
    ],
];
