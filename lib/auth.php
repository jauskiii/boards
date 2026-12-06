<?php
declare(strict_types=1);

const USER_COLORS = ['#c99a2e', '#2a8c82', '#c2413b', '#3b63c4', '#7a4fb5', '#5f8a2f', '#6b7176'];

function current_user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = one('SELECT id, username, display_name, color, is_admin FROM users WHERE id = ?', [$_SESSION['uid']]);
        }
    }
    return $u;
}

function login(string $username, string $password): bool
{
    $u = one('SELECT id, password_hash FROM users WHERE username = ?', [trim($username)]);
    if (!$u || !password_verify($password, $u['password_hash'])) {
        usleep(700000); // slow down guessing
        return false;
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    return true;
}

function logout(): void
{
    $_SESSION = [];
    session_destroy();
}

function validate_username(string $u): ?string
{
    if (!preg_match('/^[a-zA-Z0-9._-]{2,64}$/', $u)) return 'Username: 2–64 letters, numbers, dot, dash or underscore.';
    return null;
}

function validate_password(string $p): ?string
{
    if (strlen($p) < 8) return 'Password must be at least 8 characters.';
    return null;
}

/** Creates a user and an empty "My boards" folder. Returns user id. */
function create_user(string $username, string $display, string $password, bool $admin = false): int
{
    if ($e = validate_username($username)) throw new InvalidArgumentException($e);
    if ($e = validate_password($password)) throw new InvalidArgumentException($e);
    if (one('SELECT id FROM users WHERE username = ?', [$username])) throw new InvalidArgumentException('That username is taken.');
    $count = (int)one('SELECT COUNT(*) c FROM users')['c'];
    $id = insert('users', [
        'username' => $username,
        'display_name' => $display !== '' ? $display : $username,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'color' => USER_COLORS[$count % count(USER_COLORS)],
        'is_admin' => $admin ? 1 : 0,
        'created_at' => now(),
    ]);
    $fid = insert('folders', ['owner_id' => $id, 'name' => 'My boards', 'created_at' => now()]);
    $bid = insert('boards', ['folder_id' => $fid, 'name' => 'First board', 'position' => 0, 'needs_layout' => 0, 'created_at' => now(), 'updated_at' => now()]);
    insert('cards', ['board_id' => $bid, 'type' => 'note', 'title' => 'Welcome',
        'body' => "Add cards with the tools on the left.\n- Drag cards by their title\n- Double-click a card to edit it\n- {Name} in curly braces links to ESO-Hub\n?? How do I share? | Use the Share button – sharing works per folder.",
        'color' => '#6b7176', 'x' => 120, 'y' => 40, 'w' => 300, 'updated_at' => now()]);
    return $id;
}

/** Role of a user in a folder: owner, edit, view or null. */
function folder_role(int $folderId, int $userId): ?string
{
    $f = one('SELECT owner_id FROM folders WHERE id = ?', [$folderId]);
    if (!$f) return null;
    if ((int)$f['owner_id'] === $userId) return 'owner';
    $s = one('SELECT role FROM folder_shares WHERE folder_id = ? AND user_id = ?', [$folderId, $userId]);
    return $s ? ($s['role'] === 'edit' ? 'edit' : 'view') : null;
}
