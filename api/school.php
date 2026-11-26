<?php
/**
 * API - Beantwortet Fragen zur Schule (Gebäude, Räume, Sekretariat, Kontakt)
 * EXAKT und deterministisch – ohne die KI frei formulieren zu lassen.
 *
 * POST { question }
 * → { answer, matched }
 */

require __DIR__ . '/../lib/helpers.php';

$data = readJsonBody();
$question = trim((string)($data['question'] ?? ''));

$answer = $question !== '' ? matchSchoolAnswer($question) : null;

if ($answer === null) {
    jsonResponse(['matched' => false, 'answer' => null]);
}

jsonResponse(['matched' => true, 'answer' => $answer]);
