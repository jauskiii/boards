<?php
declare(strict_types=1);
require __DIR__ . '/lib/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out($data, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function fail(string $msg, int $code = 400): never
{
    out(['error' => $msg], $code);
}

if (!is_installed()) fail('Not installed', 503);
start_session();
$me = current_user();
if (!$me) fail('Not signed in', 401);
$uid = (int)$me['id'];

$action = (string)($_GET['a'] ?? '');
$in = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) fail('Bad CSRF token – reload the page', 403);
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
} elseif ($action !== 'state' && $action !== 'board') {
    fail('POST required', 405);
}

$str = fn(string $k, int $max = 255) => mb_substr(trim((string)($in[$k] ?? '')), 0, $max);
$int = fn(string $k) => (int)($in[$k] ?? $_GET[$k] ?? 0);

function need_folder(int $fid, int $uid, string $min = 'view'): string
{
    $r = folder_role($fid, $uid);
    $rank = ['view' => 1, 'edit' => 2, 'owner' => 3];
    if (!$r || $rank[$r] < $rank[$min]) fail('No access', 403);
    return $r;
}
function board_folder(int $bid): int
{
    $b = one('SELECT folder_id FROM boards WHERE id = ?', [$bid]);
    if (!$b) fail('Board not found', 404);
    return (int)$b['folder_id'];
}
function card_board(int $cid): int
{
    $c = one('SELECT board_id FROM cards WHERE id = ?', [$cid]);
    if (!$c) fail('Card not found', 404);
    return (int)$c['board_id'];
}
function need_admin(array $me): void
{
    if (!(int)$me['is_admin']) fail('Admins only', 403);
}
function clean_color(string $c): string
{
    return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : '#c99a2e';
}
const CARD_TYPES = ['note', 'list', 'table', 'link', 'title', 'boards', 'picker'];

try {
    switch ($action) {

        case 'state':
            $folders = all('SELECT f.*, ? AS role FROM folders f WHERE f.owner_id = ?
                            UNION ALL
                            SELECT f.*, s.role AS role FROM folders f JOIN folder_shares s ON s.folder_id = f.id WHERE s.user_id = ?
                            ORDER BY created_at, id', ['owner', $uid, $uid]);
            $ids = array_map(fn($f) => (int)$f['id'], $folders);
            $in_ids = implode(',', $ids ?: [0]);
            $boards = all("SELECT id, folder_id, name, only_tag, position FROM boards WHERE folder_id IN ($in_ids) ORDER BY position, id");
            $shares = all("SELECT folder_id, user_id, role FROM folder_shares WHERE folder_id IN ($in_ids)");
            foreach ($folders as &$f) {
                $f['id'] = (int)$f['id'];
                $f['owner_id'] = (int)$f['owner_id'];
                $f['boards'] = array_values(array_filter($boards, fn($b) => (int)$b['folder_id'] === $f['id']));
                $f['shares'] = array_values(array_filter($shares, fn($s) => (int)$s['folder_id'] === $f['id']));
            }
            unset($f);
            out([
                'me' => $me,
                'users' => all('SELECT id, username, display_name, color, is_admin FROM users ORDER BY display_name'),
                'folders' => $folders,
                'templates' => list_templates(),
                'version' => APP_VERSION,
            ]);

        case 'board':
            $bid = $int('id');
            $fid = board_folder($bid);
            $role = need_folder($fid, $uid);
            out([
                'board' => one('SELECT * FROM boards WHERE id = ?', [$bid]),
                'cards' => all('SELECT * FROM cards WHERE board_id = ? ORDER BY position, id', [$bid]),
                'role' => $role,
            ]);

        /* ---------- folders ---------- */
        case 'folder.create':
            $name = $str('name', 150) ?: 'New folder';
            $fid = insert('folders', ['owner_id' => $uid, 'name' => $name, 'created_at' => now()]);
            $bid = insert('boards', ['folder_id' => $fid, 'name' => 'First board', 'needs_layout' => 0, 'created_at' => now(), 'updated_at' => now()]);
            out(['id' => $fid, 'board_id' => $bid]);

        case 'folder.rename':
            need_folder($int('id'), $uid, 'owner');
            q('UPDATE folders SET name = ? WHERE id = ?', [$str('name', 150) ?: 'Folder', $int('id')]);
            out(['ok' => true]);

        case 'folder.delete':
            need_folder($int('id'), $uid, 'owner');
            $fid = $int('id');
            q('DELETE FROM cards WHERE board_id IN (SELECT id FROM boards WHERE folder_id = ?)', [$fid]);
            q('DELETE FROM boards WHERE folder_id = ?', [$fid]);
            q('DELETE FROM folder_shares WHERE folder_id = ?', [$fid]);
            q('DELETE FROM folders WHERE id = ?', [$fid]);
            out(['ok' => true]);

        case 'folder.choice':
            $fid = $int('id');
            need_folder($fid, $uid, 'owner');
            $choice = preg_replace('/[^a-z0-9_-]/', '', strtolower($str('choice', 32)));
            q('UPDATE folders SET choice = ?, choice_label = ? WHERE id = ?', [$choice, $str('label', 100), $fid]);
            q('UPDATE boards SET needs_layout = 1 WHERE folder_id = ?', [$fid]);
            out(['ok' => true]);

        case 'folder.shares':
            need_folder($int('id'), $uid);
            out(['shares' => all('SELECT user_id, role FROM folder_shares WHERE folder_id = ?', [$int('id')])]);

        case 'folder.share':
            $fid = $int('id');
            need_folder($fid, $uid, 'owner');
            $target = $int('user_id');
            $role = ($in['role'] ?? '') === 'edit' ? 'edit' : 'view';
            if ($target === $uid || !one('SELECT id FROM users WHERE id = ?', [$target])) fail('Unknown user');
            q('DELETE FROM folder_shares WHERE folder_id = ? AND user_id = ?', [$fid, $target]);
            if (($in['role'] ?? '') !== 'remove') insert('folder_shares', ['folder_id' => $fid, 'user_id' => $target, 'role' => $role]);
            out(['ok' => true]);

        /* ---------- boards ---------- */
        case 'board.create':
            $fid = $int('folder_id');
            need_folder($fid, $uid, 'edit');
            $pos = (int)(one('SELECT MAX(position) m FROM boards WHERE folder_id = ?', [$fid])['m'] ?? 0) + 1;
            $id = insert('boards', ['folder_id' => $fid, 'name' => $str('name', 150) ?: 'New board', 'position' => $pos, 'needs_layout' => 0, 'created_at' => now(), 'updated_at' => now()]);
            out(['id' => $id]);

        case 'board.rename':
            need_folder(board_folder($int('id')), $uid, 'edit');
            q('UPDATE boards SET name = ?, updated_at = ? WHERE id = ?', [$str('name', 150) ?: 'Board', now(), $int('id')]);
            out(['ok' => true]);

        case 'board.delete':
            need_folder(board_folder($int('id')), $uid, 'edit');
            q('DELETE FROM cards WHERE board_id = ?', [$int('id')]);
            q('DELETE FROM boards WHERE id = ?', [$int('id')]);
            out(['ok' => true]);

        case 'board.layout':
            $bid = $int('id');
            $role = need_folder(board_folder($bid), $uid);
            // Viewers may store the automatic layout too – it is only positions.
            $st = db()->prepare('UPDATE cards SET x = ?, y = ?, w = ? WHERE id = ? AND board_id = ?');
            foreach ((array)($in['cards'] ?? []) as $c) {
                $st->execute([(int)$c['x'], (int)$c['y'], max(200, min(1400, (int)$c['w'])), (int)$c['id'], $bid]);
            }
            q('UPDATE boards SET needs_layout = 0 WHERE id = ?', [$bid]);
            out(['ok' => true]);

        /* ---------- cards ---------- */
        case 'card.create':
            $bid = $int('board_id');
            need_folder(board_folder($bid), $uid, 'edit');
            $type = in_array($in['type'] ?? '', CARD_TYPES, true) ? $in['type'] : 'note';
            $id = insert('cards', [
                'board_id' => $bid, 'type' => $type, 'title' => $str('title') ?: 'Untitled',
                'body' => (string)($in['body'] ?? ''), 'color' => clean_color($str('color', 16)),
                'x' => $int('x'), 'y' => $int('y'), 'w' => max(200, min(1400, $int('w') ?: 300)),
                'position' => (int)(one('SELECT MAX(position) m FROM cards WHERE board_id = ?', [$bid])['m'] ?? 0) + 1,
                'updated_at' => now(),
            ]);
            out(['card' => one('SELECT * FROM cards WHERE id = ?', [$id])]);

        case 'card.update':
            $cid = $int('id');
            need_folder(board_folder(card_board($cid)), $uid, 'edit');
            q('UPDATE cards SET title = ?, body = ?, color = ?, updated_at = ? WHERE id = ?',
                [$str('title') ?: 'Untitled', (string)($in['body'] ?? ''), clean_color($str('color', 16)), now(), $cid]);
            out(['card' => one('SELECT * FROM cards WHERE id = ?', [$cid])]);

        case 'card.move':
            $cid = $int('id');
            need_folder(board_folder(card_board($cid)), $uid, 'edit');
            q('UPDATE cards SET x = ?, y = ? WHERE id = ?', [max(0, $int('x')), max(0, $int('y')), $cid]);
            out(['ok' => true]);

        case 'card.delete':
            $cid = $int('id');
            need_folder(board_folder(card_board($cid)), $uid, 'edit');
            q('DELETE FROM cards WHERE id = ?', [$cid]);
            out(['ok' => true]);

        /* ---------- templates ---------- */
        case 'template.import':
            $fid = import_template($str('slug', 100), $uid);
            $first = one('SELECT id FROM boards WHERE folder_id = ? ORDER BY position, id LIMIT 1', [$fid]);
            out(['id' => $fid, 'board_id' => (int)($first['id'] ?? 0)]);

        /* ---------- account ---------- */
        case 'me.update':
            $name = $str('display_name', 100);
            if ($name === '') fail('Name cannot be empty');
            q('UPDATE users SET display_name = ?, color = ? WHERE id = ?', [$name, clean_color($str('color', 16)), $uid]);
            out(['ok' => true]);

        case 'me.password':
            $row = one('SELECT password_hash FROM users WHERE id = ?', [$uid]);
            if (!password_verify((string)($in['old'] ?? ''), $row['password_hash'])) fail('Current password is wrong');
            if ($e = validate_password((string)($in['new'] ?? ''))) fail($e);
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash((string)$in['new'], PASSWORD_DEFAULT), $uid]);
            out(['ok' => true]);

        /* ---------- admin ---------- */
        case 'user.create':
            need_admin($me);
            $id = create_user($str('username', 64), $str('display_name', 100), (string)($in['password'] ?? ''), !empty($in['is_admin']));
            out(['id' => $id]);

        case 'user.reset':
            need_admin($me);
            if ($e = validate_password((string)($in['password'] ?? ''))) fail($e);
            q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash((string)$in['password'], PASSWORD_DEFAULT), $int('id')]);
            out(['ok' => true]);

        case 'user.delete':
            need_admin($me);
            $target = $int('id');
            if ($target === $uid) fail('You cannot delete yourself');
            foreach (all('SELECT id FROM folders WHERE owner_id = ?', [$target]) as $f) {
                q('DELETE FROM cards WHERE board_id IN (SELECT id FROM boards WHERE folder_id = ?)', [$f['id']]);
                q('DELETE FROM boards WHERE folder_id = ?', [$f['id']]);
                q('DELETE FROM folder_shares WHERE folder_id = ?', [$f['id']]);
            }
            q('DELETE FROM folders WHERE owner_id = ?', [$target]);
            q('DELETE FROM folder_shares WHERE user_id = ?', [$target]);
            q('DELETE FROM users WHERE id = ?', [$target]);
            out(['ok' => true]);

        default:
            fail('Unknown action', 404);
    }
} catch (InvalidArgumentException $e) {
    fail($e->getMessage());
} catch (Throwable $e) {
    error_log('[boards] ' . $e);
    fail('Server error', 500);
}
