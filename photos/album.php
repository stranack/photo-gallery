<?php
/*
 * Album settings from the gallery page. Only the owner (signed in with the
 * admin password in this browser) can change them.
 *   POST slug, public=1|0      makes an album public (open to anyone, without
 *                              the gallery password) or private
 *   POST action=cover, id      makes a photo its album's cover on the Albums page
 *   POST action=place, id, home, also[]
 *                              puts a photo in album "home" (moving its file in
 *                              Dropbox if that's a change) and also shows it in
 *                              the albums in "also" (slugs)
 *   POST action=order, slug, ids
 *                              puts the album's photos in this order (photo ids,
 *                              comma-separated, first to last); reset=1 goes
 *                              back to newest first
 */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(int $code, array $body): void
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(405, ['error' => 'POST only']);
}
if (!is_owner()) {
    reply(403, ['error' => 'Sign in to admin.php to change who can see an album.']);
}
if (!hash_equals(owner_csrf(), (string) ($_SERVER['HTTP_X_CSRF'] ?? ''))) {
    reply(403, ['error' => 'This page is out of date. Reload it and try again.']);
}
if (($_POST['action'] ?? '') === 'place') {
    $id = (string) ($_POST['id'] ?? '');
    if (!preg_match('/^[0-9a-f]{16}$/', $id)) {
        reply(400, ['error' => 'Unknown photo']);
    }
    @set_time_limit(60);
    try {
        $also = array_map('strval', (array) ($_POST['also'] ?? []));
        reply(200, set_photo_albums($id, (string) ($_POST['home'] ?? ''), $also, make_source()));
    } catch (Throwable $e) {
        log_line('Album change: ' . $e->getMessage());
        reply(500, ['error' => $e->getMessage()]);
    }
}
if (($_POST['action'] ?? '') === 'order') {
    // One comma-separated field, so a long album isn't cut off by PHP's max_input_vars.
    $ids = !empty($_POST['reset']) ? [] : array_values(array_filter(
        explode(',', (string) ($_POST['ids'] ?? '')),
        fn($id) => (bool) preg_match('/^[0-9a-f]{16}$/', $id)
    ));
    $order = set_album_order((string) ($_POST['slug'] ?? ''), $ids);
    if ($order === null) {
        reply(404, ['error' => 'That album is no longer in the gallery.']);
    }
    reply(200, ['slug' => (string) $_POST['slug'], 'order' => $order]);
}
if (($_POST['action'] ?? '') === 'cover') {
    $id = (string) ($_POST['id'] ?? '');
    $slug = preg_match('/^[0-9a-f]{16}$/', $id) ? set_album_cover($id) : null;
    if ($slug === null) {
        reply(404, ['error' => 'That photo is no longer in the gallery.']);
    }
    reply(200, ['slug' => $slug, 'cover' => $id]);
}
$slug = (string) ($_POST['slug'] ?? '');
$public = ($_POST['public'] ?? '') === '1';
if (!set_album_public($slug, $public)) {
    reply(404, ['error' => 'That album is no longer in the gallery.']);
}
reply(200, ['slug' => $slug, 'public' => $public]);
