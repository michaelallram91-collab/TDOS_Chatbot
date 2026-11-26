<?php
/**
 * API - Chat mit der KI.
 * POST { message, history }
 * history: Array von {role, content}
 * Die statische Kontextdatei wird dem Verlauf vorangestellt.
 */

require __DIR__ . '/../lib/helpers.php';
require __DIR__ . '/../lib/AiClient.php';

$data = readJsonBody();
$message = trim((string)($data['message'] ?? ''));
$history = $data['history'] ?? [];
if (!is_array($history)) {
    $history = [];
}

$studentId = trim((string)($data['student_id'] ?? ''));
$studentId = preg_replace('/[^a-zA-Z0-9_-]/', '', $studentId);

// Aktive Aufgabe (vom Frontend gewählt). Wird als Fokus an die KI übergeben,
// damit sie nicht über andere Quests plaudert.
$activeQuestId = isset($data['quest_id']) ? (int)$data['quest_id'] : 0;

// Hinweis per Text ("Hinweis", "Tipp", ...) erkennen → auf den Button verweisen.
// Der eigentliche Hinweis kommt deterministisch über api/hint.php (ohne KI).
$wantsHint = false;
if ($message !== '') {
    $m = mb_strtolower($message, 'UTF-8');
    $hintWords = ['hinweis', 'tipp', 'hilfe', 'helfen', 'komm nicht weiter', 'stecke fest', 'keine ahnung'];
    foreach ($hintWords as $w) {
        if (strpos($m, $w) !== false) {
            $wantsHint = true;
            break;
        }
    }
}

// Fragen zur Schule (Gebäude, Räume, Sekretariat, Kontakt) werden EXAKT und
// ohne KI beantwortet – kleine Modelle geben sonst schwammige/falsche Antworten.
if ($wantsHint) {
    $schoolAnswer = null;
} else {
    $schoolAnswer = matchSchoolAnswer($message);
}

if ($schoolAnswer !== null) {
    jsonResponse(['content' => $schoolAnswer]);
}

$systemContext = buildContext($message, $activeQuestId);

// Nachrichten für die API aufbauen
$apiMessages = [];
$apiMessages[] = ['role' => 'system', 'content' => $systemContext];

foreach ($history as $msg) {
    $role = ($msg['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
    $content = (string)($msg['content'] ?? '');
    if ($content !== '') {
        $apiMessages[] = ['role' => $role, 'content' => $content];
    }
}

// Bei Hinweis-Wunsch (getippt): die KI nur den Button nennen lassen.
if ($wantsHint) {
    $apiMessages[] = ['role' => 'user', 'content' => 'Der Schüler möchte einen Hinweis. Verweise ihn freundlich auf den „💡 Hinweis"-Button unten im Chat und nenne selbst keinen Hinweis und keine Lösung.'];
} else {
    $apiMessages[] = ['role' => 'user', 'content' => $message];
}

$client = new AiClient();
$result = $client->chat($apiMessages);

if (isset($result['error'])) {
    jsonError($result['error'], 502);
}

jsonResponse(['content' => $result['content']]);
