<?php
/**
 * API - Liefert den nächsten Hinweis zu einer Aufgabe (serverseitig, ohne KI).
 *
 * Warum ohne KI? Kleine Modelle (7b/12b) formulieren Hinweise unzuverlässig
 * oder beantworten die falsche Aufgabe. Hier wird der exakte Hinweis-Text
 * direkt aus der Quest-Definition geliefert – 100% deterministisch.
 *
 * POST { quest_id, student_id }
 * → { hint, hintIndex, hintTotal, exhausted }
 */

require __DIR__ . '/../lib/helpers.php';

$data = readJsonBody();

$questId   = isset($data['quest_id']) ? (int)$data['quest_id'] : 0;
$studentId = trim((string)($data['student_id'] ?? ''));
$studentId = preg_replace('/[^a-zA-Z0-9_-]/', '', $studentId);

if ($questId <= 0) {
    jsonError('Keine Aufgabe angegeben.', 400);
}

// Aufgabe suchen.
$quest = null;
foreach (loadQuests() as $q) {
    if ((int)($q['id'] ?? 0) === $questId) {
        $quest = $q;
        break;
    }
}

if ($quest === null) {
    jsonError('Aufgabe nicht gefunden.', 404);
}

$hints = $quest['hints'] ?? [];
$total = count($hints);

if ($total === 0) {
    jsonResponse([
        'hint'       => 'Zu dieser Aufgabe gibt es keinen Hinweis. Frag am besten einen Buddy oder eine Lehrperson. 🙂',
        'hintIndex'  => 0,
        'hintTotal'  => 0,
        'exhausted'  => true,
    ]);
}

$hintIndex = 0;
if ($studentId !== '') {
    // Nächsten Hinweis freischalten (server-seitig gezählt).
    $hintIndex = bumpHintsShown($studentId, $questId);
} else {
    $hintIndex = 1;
}

// Auf gültigen Bereich begrenzen.
$hintIndex = max(1, min($hintIndex, $total));
$hintText  = (string)$hints[$hintIndex - 1];
$exhausted = $hintIndex >= $total;

jsonResponse([
    'hint'       => $hintText,
    'hintIndex'  => $hintIndex,
    'hintTotal'  => $total,
    'exhausted'  => $exhausted,
]);
