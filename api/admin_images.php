<?php
/**
 * API - Fotos im Admin-Panel (nur für angemeldete Admins).
 *
 * GET  /api/admin_images.php
 *   → { folders: [ { folder, student_id, images: [...], latest }, ... ] }
 *
 * POST /api/admin_images.php
 *   { folder: "TD-4K7Q", file: "img_....jpg" }
 *   → { ok: true, deleted: "img_....jpg" }
 *
 * Geschützt über die Admin-Session (gesetzt in admin.php).
 */

require __DIR__ . '/../lib/helpers.php';

session_start();

if (empty($_SESSION['admin_logged_in'])) {
    jsonError('Nicht angemeldet.', 401);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/* ---------- Löschen ---------- */
if ($method === 'POST') {
    $data = readJsonBody();
    $action = (string)($data['action'] ?? 'delete');

    if ($action !== 'delete') {
        jsonError('Unbekannte Aktion.', 400);
    }

    $folder = trim((string)($data['folder'] ?? ''));
    $file   = trim((string)($data['file'] ?? ''));

    if ($folder === '' || $file === '') {
        jsonError('Ordner und Datei müssen angegeben werden.', 400);
    }

    // Nur erlaubte Zeichen – zusätzlich prüft deleteStudentImage() den Pfad.
    $folder = preg_replace('/[^a-zA-Z0-9_-]/', '', $folder);
    $file   = preg_replace('/[^a-zA-Z0-9._-]/', '', $file);

    if (!deleteStudentImage($folder, $file)) {
        jsonError('Datei konnte nicht gelöscht werden.', 404);
    }

    jsonResponse([
        'ok'      => true,
        'deleted' => $file,
        'folder'  => $folder,
    ]);
}

/* ---------- Liste ---------- */
jsonResponse(['folders' => getImageFolders()]);
