<?php
/**
 * API - Liste der zuletzt protokollierten KI-Requests (nur für Admins).
 *
 * GET /api/requests.php?limit=300
 *   → { requests: [ { time, provider, model, student_id, quest_id, type,
 *                    context_chars, prompt_tokens, completion_tokens,
 *                    total_tokens, duration_ms, ok, error }, ... ] }
 *
 * Geschützt über die Admin-Session (gesetzt in admin.php).
 */

require __DIR__ . '/../lib/helpers.php';

session_start();

if (empty($_SESSION['admin_logged_in'])) {
    jsonError('Nicht angemeldet.', 401);
}

$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 300;
$limit = max(1, min($limit, 2000));

jsonResponse(['requests' => getAiRequests($limit)]);
