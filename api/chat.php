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

// Aufgabenwechsel aus der Nachricht erkennen (z. B. "Ich möchte mit Aufgabe 4
// beginnen"). Falls der Schüler explizit eine andere Aufgabe nennt, wird diese
// als Fokus verwendet. Bereits erledigte Aufgaben werden dabei ignoriert.
$detectedQuestId = detectQuestSwitch($message);
if ($detectedQuestId !== null && $studentId !== '' && in_array($detectedQuestId, getCompletedQuests($studentId), true)) {
    $detectedQuestId = null;
}
$focusQuestId = ($detectedQuestId !== null) ? $detectedQuestId : $activeQuestId;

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

$systemContext = buildContext($message, $focusQuestId);

// Wenn der Schüler explizit zu einer anderen Aufgabe gewechselt ist, der KI
// eine kurze Bestätigungs-Anweisung mitgeben.
if ($detectedQuestId !== null && $detectedQuestId !== $activeQuestId) {
    $systemContext .= "\n\nHINWEIS ZUM AUFGABENWECHSEL: Der Schüler möchte jetzt mit Aufgabe {$detectedQuestId} weitermachen. Bestätige den Wechsel kurz und freundlich und führe in diese Aufgabe ein. Erwähne dabei NICHT den Hinweis-Button.";
}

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
} elseif (preg_match('/^\D{0,3}\d[\d\s.,-]*\D{0,3}$/u', $message)) {
    // Reine Zahlen-Eingabe (z. B. "123", "4826"): könnte ein TAN-Versuch sein.
    // Die KI darf NIEMALS einen TAN bestätigen – daher deterministisch antworten,
    // ohne das Modell zu befragen.
    jsonResponse([
        'content'  => 'Ich kann TAN-Codes nicht prüfen. Den TAN-Code für die Aufgabe bestätigt ausschließlich das System – frag bitte einen Buddy oder eine Lehrperson.',
        'quest_id' => $focusQuestId > 0 ? $focusQuestId : null,
    ]);
} else {
    $apiMessages[] = ['role' => 'user', 'content' => $message];
}

$client = new AiClient();
$result = $client->chat($apiMessages);

logChatRequest($result, $apiMessages, $studentId, $focusQuestId, 'text');

if (isset($result['error'])) {
    jsonError($result['error'], 502);
}

jsonResponse([
    'content'  => $result['content'],
    'quest_id' => $focusQuestId > 0 ? $focusQuestId : null,
]);
