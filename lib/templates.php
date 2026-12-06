<?php
declare(strict_types=1);

/*
 * Build templates live in /templates/*.json:
 * { slug, name, description, source, default_choice,
 *   boards: [ { name, only, cards: [ { type, title, body, color, only, w } ] } ] }
 * "only" is a comma list of choice keys; empty = always shown.
 */

function list_templates(): array
{
    $out = [];
    foreach (glob(APP_ROOT . '/templates/*.json') ?: [] as $file) {
        $t = json_decode((string)file_get_contents($file), true);
        if (!is_array($t) || empty($t['slug']) || empty($t['boards'])) continue;
        $out[] = [
            'slug' => (string)$t['slug'],
            'name' => (string)($t['name'] ?? $t['slug']),
            'description' => (string)($t['description'] ?? ''),
            'source' => (string)($t['source'] ?? ''),
            'boards' => count($t['boards']),
        ];
    }
    usort($out, fn($a, $b) => strcmp($a['name'], $b['name']));
    return $out;
}

function load_template(string $slug): ?array
{
    if (!preg_match('/^[a-z0-9-]+$/', $slug)) return null;
    $file = APP_ROOT . '/templates/' . $slug . '.json';
    if (!is_file($file)) return null;
    $t = json_decode((string)file_get_contents($file), true);
    return is_array($t) ? $t : null;
}

/** Label of a choice key, read from the template's picker card. */
function template_choice_label(array $t, string $choice): string
{
    foreach ($t['boards'] as $b) {
        foreach ($b['cards'] as $c) {
            if (($c['type'] ?? '') !== 'picker') continue;
            foreach (explode("\n", (string)$c['body']) as $line) {
                $p = array_map('trim', explode('|', $line));
                if (($p[0] ?? '') === $choice) return $p[1] ?? $choice;
            }
        }
    }
    return '';
}

/** Copies a template into a new folder owned by $userId. Returns folder id. */
function import_template(string $slug, int $userId, ?string $name = null): int
{
    $t = load_template($slug);
    if (!$t) throw new InvalidArgumentException('Template not found.');
    $choice = (string)($t['default_choice'] ?? '');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $fid = insert('folders', [
            'owner_id' => $userId,
            'name' => $name ?: (string)$t['name'],
            'choice' => $choice,
            'choice_label' => $choice ? template_choice_label($t, $choice) : '',
            'template_slug' => $slug,
            'created_at' => now(),
        ]);
        foreach (array_values($t['boards']) as $i => $b) {
            $bid = insert('boards', [
                'folder_id' => $fid,
                'name' => mb_substr((string)$b['name'], 0, 150),
                'only_tag' => (string)($b['only'] ?? ''),
                'position' => $i,
                'needs_layout' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            foreach (array_values($b['cards'] ?? []) as $j => $c) {
                insert('cards', [
                    'board_id' => $bid,
                    'type' => (string)($c['type'] ?? 'note'),
                    'title' => mb_substr((string)($c['title'] ?? ''), 0, 255),
                    'body' => (string)($c['body'] ?? ''),
                    'color' => (string)($c['color'] ?? '#c99a2e'),
                    'only_tag' => (string)($c['only'] ?? ''),
                    'w' => (int)($c['w'] ?? 300),
                    'position' => $j,
                    'updated_at' => now(),
                ]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $fid;
}
