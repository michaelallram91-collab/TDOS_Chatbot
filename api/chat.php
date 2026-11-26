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

// Hinweis-Anfrage? (Frontend schickt quest_id + hint=true, wenn der Schüler
// einen Hinweis anfordert. Alternativ erkennen wir typische Hinweis-Wörter.)
$questId = isset($data['quest_id']) ? (int)$data['quest_id'] : 0;
$wantsHint = !empty($data['hint']);
if (!$wantsHint && $message !== '') {
    $m = mb_strtolower($message, 'UTF-8');
    $hintWords = ['hinweis', 'tipp', 'hilfe', 'helfen', 'weiter', 'komm nicht weiter', 'stecke fest', 'keine ahnung'];
    foreach ($hintWords as $w) {
        if (strpos($m, $w) !== false) {
            $wantsHint = true;
            break;
        }
    }
}

// Offene Aufgabe ermitteln, falls keine quest_id übergeben wurde.
if ($wantsHint && $questId <= 0 && $studentId !== '') {
    $done = getCompletedQuests($studentId);
    foreach (loadQuests() as $q) {
        if (!in_array((int)$q['id'], $done, true)) {
            $questId = (int)$q['id'];
            break;
        }
    }
}

$hintIndex = 0;
if ($wantsHint && $questId > 0 && $studentId !== '') {
    // Nächsten Hinweis freischalten (der Server zählt mit – nicht die KI).
    $hintIndex = bumpHintsShown($studentId, $questId);
}

$systemContext = buildContext($message, $wantsHint ? $questId : 0, $hintIndex);

// Nachrichten für die API aufbauen
$apiMessages = [];
$apiMessages[] = ['role' => 'system', 'content' => $systemContext];

// Bei einer HINWEIS-Anfrage die Chat-Historie WEGLASSEN. Sonst zieht das
// kleine Modell alte Gespräche über andere Aufgaben mit herein und antwortet
// zur falschen Aufgabe. Für den Hinweis genügt der fokussierte Kontext.
if (!$wantsHint) {
    foreach ($history as $msg) {
        $role = ($msg['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
        $content = (string)($msg['content'] ?? '');
        if ($content !== '') {
            $apiMessages[] = ['role' => $role, 'content' => $content];
        }
    }
}

// Bei einer Hinweis-Anfrage eine klare Anweisung als User-Nachricht senden
// (statt des sichtbaren "💡 Hinweis"-Textes), damit das Modell den Auftrag hat.
if ($wantsHint && $hintIndex > 0) {
    $apiMessages[] = ['role' => 'user', 'content' => 'Bitte gib mir jetzt den aktuellen Hinweis zu dieser Aufgabe – kurz und freundlich.'];
} else {
    $apiMessages[] = ['role' => 'user', 'content' => $message];
}

$client = new AiClient();
$result = $client->chat($apiMessages);

if (isset($result['error'])) {
    jsonError($result['error'], 502);
}

jsonResponse(['content' => $result['content']]);
