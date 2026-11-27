<?php
/**
 * Gemeinsame Hilfsfunktionen
 */

function loadConfig(): array
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/../config.php';
        if (!is_dir($config['upload_dir'])) {
            mkdir($config['upload_dir'], 0775, true);
        }
    }
    return $config;
}

function jsonResponse($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function jsonError(string $message, int $status = 400): void
{
    jsonResponse(['error' => $message], $status);
}

function readJsonBody(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function getContextInstructions(): string
{
    $config = loadConfig();
    $path = $config['context_file'];
    if (is_file($path)) {
        return file_get_contents($path);
    }
    return '';
}

/**
 * Liefert die Zusatz-Infos zur Schule (RAG-Quelle).
 * Diese Infos werden NICHT standardmäßig mitgeliefert, sondern nur bei Bedarf
 * (wenn der Schüler z. B. nach Räumen, Kontakt oder der Schule fragt).
 */
function getSchoolInfo(): string
{
    $path = __DIR__ . '/../context/school_info.txt';
    if (is_file($path)) {
        return file_get_contents($path);
    }
    return '';
}

/**
 * Liefert die strukturierten Schul-Daten (für die exakte, KI-freie Beantwortung
 * in api/school.php).
 */
function loadSchoolData(): array
{
    static $data = null;
    if ($data === null) {
        $data = require __DIR__ . '/../context/school_data.php';
        if (!is_array($data)) {
            $data = [];
        }
    }
    return $data;
}

/**
 * Versucht, eine Frage zur Schule EXAKT zu beantworten (ohne KI).
 * Gibt den Antworttext zurück oder null, wenn keine passende Antwort gefunden wurde.
 */
function matchSchoolAnswer(string $question): ?string
{
    $q = mb_strtolower($question, 'UTF-8');
    $school = loadSchoolData();
    if (empty($school)) {
        return null;
    }

    $answer = null;

    /* ---------- Sekretariat (Personen) ---------- */
    if (strpos($q, 'sekretariat') !== false && (strpos($q, 'wer') !== false || strpos($q, 'person') !== false)) {
        $answer = "Im Sekretariat arbeiten {$school['sekretariat']}.";
    } elseif (strpos($q, 'sekretariat') !== false) {
        $answer = "Das Sekretariat ist im Erdgeschoss (EG). Dort arbeiten {$school['sekretariat']}.";
    }

    /* ---------- Direktor ---------- */
    if ($answer === null && strpos($q, 'direktor') !== false) {
        $answer = "Der Direktor der Schule ist {$school['direktor']}.";
    }

    /* ---------- Administrator ---------- */
    if ($answer === null && strpos($q, 'administrator') !== false) {
        $answer = "Der Administrator der Schule ist {$school['administrator']}.";
    }

    /* ---------- Kontakt ---------- */
    if ($answer === null && (strpos($q, 'telefon') !== false || strpos($q, 'anruf') !== false || strpos($q, 'nummer') !== false)) {
        $answer = "Die Telefonnummer der Schule ist {$school['kontakt']['telefon']}.";
    }
    if ($answer === null && (strpos($q, 'adresse') !== false || strpos($q, 'anschrift') !== false || strpos($q, 'wo ist die schule') !== false)) {
        $answer = "Die Adresse der Schule ist: {$school['kontakt']['adresse']}.";
    }
    if ($answer === null && (strpos($q, 'web') !== false || strpos($q, 'homepage') !== false || strpos($q, 'internet') !== false || strpos($q, 'www') !== false)) {
        $answer = "Die Webseite der Schule ist {$school['kontakt']['web']}.";
    }

    /* ---------- Räume / Stockwerke ---------- */
    if ($answer === null) {
        $raeume = $school['raeume'];
        $flat = [];
        foreach ($raeume as $stock => $liste) {
            foreach ($liste as $raum) {
                $flat[normalizeText($raum)] = $stock;
            }
        }

        // "wo ist / wo liegt / wo finde ich X"
        $found = null;
        if (preg_match('/(?:wo ist|wo liegt|wo finde|wo befindet|wo ist der|wo ist das|wo ist die)\s+(.+)/u', $q, $m)) {
            $such = normalizeText(trim($m[1]));
            foreach ($flat as $raumNorm => $stock) {
                if ($such !== '' && ($such === $raumNorm || strpos($raumNorm, $such) !== false)) {
                    $found = "{$m[1]} ist im {$stock}.";
                    break;
                }
            }
        }

        if ($found === null) {
            // Frage nach einem bestimmten Stockwerk ("was ist im 2. stock?")
            if (preg_match('/(1\. og|2\. og|eg|ug)/', $q, $m)) {
                $stock = strtolower($m[1]);
                $map = ['eg' => 'EG', 'ug' => 'UG', '1. og' => '1. OG', '2. og' => '2. OG'];
                $key = $map[$stock] ?? null;
                if ($key && isset($raeume[$key])) {
                    $answer = "Im {$key} befinden sich: " . implode(', ', $raeume[$key]) . '.';
                }
            }
        }

        if ($found === null && $answer === null && (strpos($q, 'raum') !== false || strpos($q, 'räume') !== false || strpos($q, 'räum') !== false || strpos($q, 'stock') !== false || strpos($q, 'og') !== false || preg_match('/wo ist|wo liegt|wo finde/ui', $q))) {
            $lines = [];
            foreach ($raeume as $stock => $liste) {
                $lines[] = "{$stock}: " . implode(', ', $liste);
            }
            $answer = "Hier sind die Räume der Schule:\n" . implode("\n", $lines);
        }

        if ($found !== null) {
            $answer = $found;
        }
    }

    /* ---------- Allgemeine Schul-Info ---------- */
    if ($answer === null && (strpos($q, 'schule') !== false || strpos($q, 'schulgeb') !== false || strpos($q, 'gebäude') !== false)) {
        $answer = "Das ist die {$school['name']} ({$school['standort']}).";
    }

    if ($answer === null) {
        return null;
    }

    // DV/DVS-Hinweis anhängen.
    if (strpos($q, 'dv') !== false || strpos($q, 'dvs') !== false) {
        $answer .= "\nHinweis: {$school['hinweis']}";
    }

    return $answer;
}

/**
 * Prüft, ob eine Schülernachricht Infos zur Schule benötigt (einfache RAG-Schlüsselwörter).
 * Nur bei Treffer werden die Schul-Infos zusätzlich in den Kontext aufgenommen.
 */
function needsSchoolInfo(string $message): bool
{
    $m = mb_strtolower($message, 'UTF-8');
    $keywords = [
        'raum', 'räume', 'räum', 'stock', 'klasse', 'wo ist', 'wo finde',
        'direktor', 'sekretariat', 'administrator', 'lehrer', 'lehrperson',
        'kontakt', 'telefon', 'adresse', 'website', 'homepage', 'www',
        'schule', 'schulgebäude', 'gebäude', 'dv1', 'dv2', 'dv3', 'dv4', 'dv5',
        'dv6', 'dv7', 'dvs', 'aula', 'biologie', 'medienraum', 'garderobe',
        'conferenz', 'konferenz', 'bibliothek', 'mensa', 'edv', 'pc-raum',
    ];
    foreach ($keywords as $k) {
        if (strpos($m, $k) !== false) {
            return true;
        }
    }
    return false;
}

/**
 * Lädt die dynamischen Quest-Definitionen.
 */
function loadQuests(): array
{
    static $quests = null;
    if ($quests === null) {
        $quests = require __DIR__ . '/../quests.php';
        if (!is_array($quests)) {
            $quests = [];
        }
    }
    return $quests;
}

/**
 * Lädt die TAN-Liste (Zeile => Code).
 */
function loadTans(): array
{
    static $tans = null;
    if ($tans === null) {
        $tans = require __DIR__ . '/../tans.php';
        if (!is_array($tans)) {
            $tans = [];
        }
    }
    return $tans;
}

/**
 * Wählt ZUFÄLLIG eine TAN-Zeile aus (bei jeder Anfrage neu).
 * So bekommt jeder Schüler – auch bei gleicher Antwort/Quest – eine
 * andere Zeile abgefragt.
 */
function randomTanRow(): int
{
    $tans = loadTans();
    $keys = array_keys($tans);
    if (count($keys) === 0) {
        return 1;
    }
    $idx = random_int(0, count($keys) - 1);
    return (int)$keys[$idx];
}

/**
 * Ermittelt deterministisch eine TAN-Zeile für (studentId + questId).
 * (Fallback, falls keine zufällige Auswahl gewünscht ist.)
 */
function tanRowFor(string $studentId, int $questId): int
{
    $tans = loadTans();
    $count = count($tans);
    if ($count === 0) {
        return 1;
    }
    $seed = abs(crc32($studentId . ':' . $questId)) % $count;
    $keys = array_keys($tans);
    return (int)$keys[$seed];
}

function normalizeText(string $s): string
{
    $s = mb_strtolower($s, 'UTF-8');
    $s = str_replace(['ä', 'ö', 'ü', 'ß'], ['a', 'o', 'u', 'ss'], $s);
    $s = preg_replace('/\s+/u', ' ', $s);
    return trim($s);
}

/**
 * Verkleinert und konvertiert ein hochgeladenes Bild auf eine handhabbare
 * Größe und ein einheitliches Format (JPEG), damit große Kamera-Fotos
 * (z. B. direkt am Smartphone aufgenommen) zuverlässig von der Vision-KI
 * ausgewertet werden können.
 *
 * Gibt den neuen MIME-Typ zurück (oder den Original-Typ, wenn GD fehlt
 * oder das Bild nicht verarbeitet werden konnte). Das Bild wird nur
 * dann verkleinert, wenn es größer als die Ziel-Maße ist.
 *
 * @param string $path      Dateipfad des gespeicherten Bildes (wird überschrieben)
 * @param string $mime      Aktueller MIME-Typ
 * @param int    $maxDim    Maximale Kantenlänge (Default 1600px)
 * @return string           Verwendeter MIME-Typ nach der Verarbeitung
 */
function normalizeUploadedImage(string $path, string $mime, int $maxDim = 1600): string
{
    if (!function_exists('imagecreatefromstring')) {
        // GD nicht verfügbar → Bild unverändert lassen.
        return $mime;
    }

    $raw = @file_get_contents($path);
    if ($raw === false) {
        return $mime;
    }

    $img = @imagecreatefromstring($raw);
    if ($img === false) {
        return $mime;
    }

    $width  = imagesx($img);
    $height = imagesy($img);

    $newWidth  = $width;
    $newHeight = $height;
    if ($width > $maxDim || $height > $maxDim) {
        $scale = min($maxDim / $width, $maxDim / $height);
        $newWidth  = (int)round($width * $scale);
        $newHeight = (int)round($height * $scale);
    }

    // Wenn nichts verkleinert werden muss UND bereits JPEG, Original lassen.
    if ($newWidth === $width && $newHeight === $height && $mime === 'image/jpeg') {
        imagedestroy($img);
        return $mime;
    }

    $dst = imagecreatetruecolor($newWidth, $newHeight);
    if ($dst === false) {
        imagedestroy($img);
        return $mime;
    }

    // Transparente Hintergründe mit Weiß füllen (wichtig bei PNG/GIF/WebP),
    // da JPEG keine Transparenz unterstützt.
    $white = imagecolorallocate($dst, 255, 255, 255);
    imagefill($dst, 0, 0, $white);

    if (!imagecopyresampled($dst, $img, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height)) {
        imagedestroy($img);
        imagedestroy($dst);
        return $mime;
    }

    imagedestroy($img);

    $quality = 88;
    $ok = imagejpeg($dst, $path, $quality);
    imagedestroy($dst);

    if ($ok) {
        return 'image/jpeg';
    }

    return $mime;
}

/**
 * Unterordner eines Schülers im uploads-Verzeichnis.
 *
 * Der Ordner wird anhand der **User-ID** benannt (z. B. uploads/TD-4K7Q), damit
 * die Dateien eindeutig einer Person zugeordnet sind UND nachträgliche
 * File-Uploads (z. B. manuell durch einen Betreuer) direkt in den passenden
 * Ordner abgelegt werden können.
 *
 * Da die User-ID erst beim ersten Zugriff feststeht, wird das Konto bei Bedarf
 * hier angelegt (idempotent: gleiche student_id → gleiche User-ID).
 */
function studentUploadDir(string $studentId): string
{
    $config = loadConfig();
    // User-ID ermitteln (erzeugt das Konto, falls noch nicht vorhanden).
    $account = getOrCreateAccount($studentId);
    $folder = $account['user_id'];
    return rtrim($config['upload_dir'], '/\\') . '/' . $folder;
}

/**
 * Manifest-Datei für die Schüler->Bilder-Zuordnung.
 */
function imageManifestPath(): string
{
    return __DIR__ . '/../uploads/_manifest.json';
}

/**
 * Ordnet ein hochgeladenes Bild einem Schüler zu.
 * Die Datei liegt bereits im Schüler-Unterordner uploads/{studentId}/.
 */
function registerImageForStudent(string $studentId, string $filename): void
{
    $path = imageManifestPath();
    $manifest = [];
    if (is_file($path)) {
        $raw = file_get_contents($path);
        $manifest = json_decode($raw, true);
        if (!is_array($manifest)) {
            $manifest = [];
        }
    }

    if (!isset($manifest[$studentId])) {
        $manifest[$studentId] = [];
    }
    $manifest[$studentId][] = [
        'file' => $filename,
        'time' => time(),
    ];

    file_put_contents($path, json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
}

/**
 * Liefert die Bilder eines bestimmten Schülers (oder aller, wenn $studentId leer).
 */
function getStudentImages(string $studentId = ''): array
{
    $config = loadConfig();
    $baseDir = rtrim($config['upload_dir'], '/\\');
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    $images = [];

    if ($studentId !== '') {
        // Eindeutige Zuordnung: nur der (anhand der User-ID benannte) Ordner wird gelesen.
        $dir = studentUploadDir($studentId);
        $folderName = basename($dir); // entspricht der User-ID
        if (is_dir($dir)) {
            foreach (scandir($dir) as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }
                $full = $dir . '/' . $file;
                if (!is_file($full)) {
                    continue;
                }
                $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                if (!in_array($ext, $allowed, true)) {
                    continue;
                }
                $images[] = [
                    'file' => $file,
                    'url'  => 'uploads/' . $folderName . '/' . $file,
                    'time' => filemtime($full),
                ];
            }
        }
        usort($images, fn($a, $b) => $a['time'] <=> $b['time']);
        return $images;
    }

    // Alle Bilder (Fallback: alle Schüler-Unterordner scannen)
    if (is_dir($baseDir)) {
        foreach (scandir($baseDir) as $sid) {
            if ($sid === '.' || $sid === '..' || $sid === '_manifest.json' || $sid === '_accounts.json' || $sid === '_completed.json') {
                continue;
            }
            $dir = $baseDir . '/' . $sid;
            if (!is_dir($dir)) {
                continue;
            }
            foreach (scandir($dir) as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }
                $full = $dir . '/' . $file;
                if (!is_file($full)) {
                    continue;
                }
                $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                if (!in_array($ext, $allowed, true)) {
                    continue;
                }
                $images[] = [
                    'file' => $file,
                    'url'  => 'uploads/' . $sid . '/' . $file,
                    'time' => filemtime($full),
                ];
            }
        }
    }

    usort($images, fn($a, $b) => $b['time'] <=> $a['time']);
    return $images;
}

/**
 * Datei, in der Ausdruck-Konten (User-ID + PIN) gespeichert werden.
 */
function accountsPath(): string
{
    return __DIR__ . '/../uploads/_accounts.json';
}

/**
 * Lädt alle Ausdruck-Konten als [userId => ['pin'=>..., 'student_id'=>..., ...]].
 */
function loadAccounts(): array
{
    $path = accountsPath();
    if (is_file($path)) {
        $raw = file_get_contents($path);
        $data = json_decode($raw, true);
        if (is_array($data)) {
            return $data;
        }
    }
    return [];
}

/**
 * Liefert (oder erzeugt) das Ausdruck-Konto eines Schülers.
 *
 * Jedes Konto hat eine kurze, für Menschen lesbare User-ID sowie einen
 * 4-stelligen PIN. Beides wird dem Schüler am Ende angezeigt; der Mitarbeiter
 * an der Ausdruck-Station loggt sich damit ein.
 */
function getOrCreateAccount(string $studentId): array
{
    $accounts = loadAccounts();

    // Bestehendes Konto anhand der student_id finden.
    foreach ($accounts as $userId => $acc) {
        if (($acc['student_id'] ?? '') === $studentId) {
            // PIN sicher als String zurückgeben (führende Nullen erhalten).
            return [
                'user_id'    => $userId,
                'pin'        => str_pad((string)$acc['pin'], 4, '0', STR_PAD_LEFT),
                'student_id' => $studentId,
            ];
        }
    }

    // Neues Konto anlegen.
    $userId = generateUserId();
    while (isset($accounts[$userId])) {
        $userId = generateUserId();
    }

    $pin = random_int(0, 9999);
    $accounts[$userId] = [
        'student_id' => $studentId,
        'pin'        => $pin,
        'created'    => time(),
    ];

    file_put_contents(accountsPath(), json_encode($accounts, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);

    return [
        'user_id'    => $userId,
        'pin'        => str_pad((string)$pin, 4, '0', STR_PAD_LEFT),
        'student_id' => $studentId,
    ];
}

/**
 * Erzeugt eine kurze, gut ablesbare User-ID (z. B. "TD-4K7Q").
 */
function generateUserId(): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // ohne verwechselbare Zeichen
    $code = '';
    for ($i = 0; $i < 4; $i++) {
        $code .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return 'TD-' . $code;
}

/**
 * Prüft, ob eine User-ID + PIN-Kombination gültig ist.
 * Liefert bei Erfolg das Konto (inkl. student_id), sonst null.
 */
function verifyAccount(string $userId, string $pin): ?array
{
    $accounts = loadAccounts();
    $key = strtoupper(trim($userId));
    if (!isset($accounts[$key])) {
        return null;
    }
    $acc = $accounts[$key];
    $expected = str_pad((string)($acc['pin'] ?? ''), 4, '0', STR_PAD_LEFT);
    $given = str_pad(trim($pin), 4, '0', STR_PAD_LEFT);
    if (hash_equals($expected, $given)) {
        return [
            'user_id'    => $key,
            'pin'        => $expected,
            'student_id' => (string)($acc['student_id'] ?? ''),
        ];
    }
    return null;
}

/**
 * Zeichnet die Erfüllung einer Quest SERVERSEITIG für einen Schüler auf.
 * Wird erst nach einer erfolgreichen TAN-Prüfung aufgerufen und ist damit die
 * einzige verlässliche Quelle dafür, dass ein Quest "erfüllt" ist.
 * Liefert true, wenn die Quest tatsächlich als neu-gelöst markiert wurde
 * (false, wenn sie bereits gelöst war).
 */
function recordQuestCompletion(string $studentId, int $questId): bool
{
    $path = __DIR__ . '/../uploads/_completed.json';
    $data = [];
    if (is_file($path)) {
        $raw = file_get_contents($path);
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $data = $decoded;
        }
    }

    if (!isset($data[$studentId])) {
        $data[$studentId] = [];
    }
    $list = &$data[$studentId];
    $questId = (int)$questId;

    if (in_array($questId, $list, true)) {
        return false;
    }

    $list[] = $questId;
    $list = array_values(array_unique(array_map('intval', $list)));
    sort($list);

    file_put_contents($path, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    return true;
}

/**
 * Liefert die serverseitig erledigten Quest-IDs eines Schülers.
 */
function getCompletedQuests(string $studentId): array
{
    $path = __DIR__ . '/../uploads/_completed.json';
    if (!is_file($path)) {
        return [];
    }
    $data = json_decode(file_get_contents($path), true);
    if (!is_array($data) || !isset($data[$studentId]) || !is_array($data[$studentId])) {
        return [];
    }
    return array_values(array_map('intval', $data[$studentId]));
}

/**
 * TAN-Fehlversuche pro Schüler speichern (Begrenzung gegen Raten/Brute-Force).
 */
function tanFailuresPath(): string
{
    return __DIR__ . '/../uploads/_tan_failures.json';
}

/**
 * Gibt die Anzahl der bisherigen TAN-Fehlversuche eines Schülers innerhalb des
 * Zeitfensters zurück (und hält die Liste sauber).
 */
function getTanFailures(string $studentId): int
{
    $path = tanFailuresPath();
    if ($studentId === '' || !is_file($path)) {
        return 0;
    }
    $data = json_decode(file_get_contents($path), true);
    if (!is_array($data)) {
        return 0;
    }

    $window = 300; // 5 Minuten
    $now = time();
    $entries = $data[$studentId] ?? [];
    if (!is_array($entries)) {
        $entries = [];
    }
    // Nur Fehlversuche im Zeitfenster zählen.
    $entries = array_values(array_filter(array_map('intval', $entries), fn($t) => $t > ($now - $window)));
    return count($entries);
}

/**
 * Registriert einen TAN-Fehlversuch für einen Schüler.
 */
function recordTanFailure(string $studentId): void
{
    if ($studentId === '') {
        return;
    }
    $path = tanFailuresPath();
    $data = [];
    if (is_file($path)) {
        $data = json_decode(file_get_contents($path), true);
        if (!is_array($data)) {
            $data = [];
        }
    }
    if (!isset($data[$studentId])) {
        $data[$studentId] = [];
    }
    $data[$studentId][] = time();
    file_put_contents($path, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
}

/**
 * Setzt die TAN-Fehlversuche eines Schülers zurück (nach einem richtigen TAN).
 */
function resetTanFailures(string $studentId): void
{
    if ($studentId === '') {
        return;
    }
    $path = tanFailuresPath();
    if (!is_file($path)) {
        return;
    }
    $data = json_decode(file_get_contents($path), true);
    if (!is_array($data) || !isset($data[$studentId])) {
        return;
    }
    unset($data[$studentId]);
    file_put_contents($path, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
}

/**
 * Setzt den SERVERSEITIGEN Fortschritt eines Schülers vollständig zurück.
 * Wird beim "Neustart" aufgerufen, damit nach einem Reload nicht sofort wieder
 * die alten, bereits gelösten Quests angezeigt werden.
 *
 * Entfernt:
 *  - Eintrag aus _completed.json (erledigte Quests)
 *  - Konto aus _accounts.json (User-ID + PIN)
 *  - Eintrag aus _manifest.json (Bilder-Zuordnung)
 *  - den Bilder-Ordner des Schülers
 */
function resetStudentData(string $studentId): void
{
    // 1) User-ID des Schülers VOR dem Entfernen auflösen, damit wir den
    //    (anhand der User-ID benannten) Bilder-Ordner noch finden können.
    $folderName = null;
    foreach (loadAccounts() as $userId => $acc) {
        if (($acc['student_id'] ?? '') === $studentId) {
            $folderName = $userId;
            break;
        }
    }

    // 2) _completed.json
    $completedPath = __DIR__ . '/../uploads/_completed.json';
    if (is_file($completedPath)) {
        $data = json_decode(file_get_contents($completedPath), true) ?: [];
        if (is_array($data) && isset($data[$studentId])) {
            unset($data[$studentId]);
            file_put_contents($completedPath, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        }
    }

    // 3) _accounts.json – Konto des Schülers entfernen (User-ID + PIN)
    $accounts = loadAccounts();
    $changed = false;
    foreach ($accounts as $userId => $acc) {
        if (($acc['student_id'] ?? '') === $studentId) {
            unset($accounts[$userId]);
            $changed = true;
        }
    }
    if ($changed) {
        file_put_contents(accountsPath(), json_encode($accounts, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    }

    // 4) _manifest.json – Eintrag des Schülers entfernen
    $manifestPath = imageManifestPath();
    if (is_file($manifestPath)) {
        $manifest = json_decode(file_get_contents($manifestPath), true) ?: [];
        if (is_array($manifest) && isset($manifest[$studentId])) {
            unset($manifest[$studentId]);
            file_put_contents($manifestPath, json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        }
    }

    // 4b) _hints.json – Hinweis-Fortschritt des Schülers entfernen
    $hintsPath = hintProgressPath();
    if (is_file($hintsPath)) {
        $hints = json_decode(file_get_contents($hintsPath), true) ?: [];
        if (is_array($hints) && isset($hints[$studentId])) {
            unset($hints[$studentId]);
            file_put_contents($hintsPath, json_encode($hints, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        }
    }

    // 5) Bilder-Ordner löschen (anhand der User-ID benannt).
    $config = loadConfig();
    $baseDir = rtrim($config['upload_dir'], '/\\');
    if ($folderName !== null) {
        deleteDirectoryRecursive($baseDir . '/' . $folderName);
    }
    // Fallback: alter student_id-Ordner (aus früheren Versionen)
    deleteDirectoryRecursive($baseDir . '/' . $studentId);
}

/**
 * Hilfsfunktion: löscht einen Ordner rekursiv.
 */
function deleteDirectoryRecursive(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $full = $dir . '/' . $item;
        if (is_dir($full)) {
            deleteDirectoryRecursive($full);
        } else {
            @unlink($full);
        }
    }
    @rmdir($dir);
}

/**
 * Wandelt die Quest-Definitionen in einen Textblock für den KI-Kontext um.
 */
function buildQuestsContext(): string
{
    $quests = loadQuests();
    $lines = [];

    foreach ($quests as $q) {
        $id = $q['id'] ?? '?';
        $question = $q['question'] ?? $q['title'] ?? '';
        $lines[] = "Aufgabe {$id}: {$question}";

        if (!empty($q['imageBased'])) {
            // Bewusst OHNE imageRequirements: Die erlaubten Bildinhalte sollen
            // der KI (im Kontext) NICHT beschrieben werden. Die konkrete
            // Auswertung erfolgt serverseitig in api/upload.php.
            $lines[] = '  (Foto-Aufgabe: ein passendes Foto)';
        }

        if (!empty($q['imageUrl'])) {
            $lines[] = "  (Hinweis: Zu dieser Aufgabe gehört ein Rätsel-Bild mit dieser URL: {$q['imageUrl']} – beschreibe es bei Bedarf, ohne die Lösung zu verraten)";
        }

        // WICHTIG: Lösungen und ALLE Hinweise werden der KI bewusst NICHT
        // mitgeteilt. Hinweise liefert der Server deterministisch über
        // api/hint.php – ohne Beteiligung der KI.

        $lines[] = '';
    }

    return implode("\n", $lines);
}

/**
 * Datei, in der der Hinweis-Fortschritt je Schüler + Aufgabe gespeichert wird.
 */
function hintProgressPath(): string
{
    return __DIR__ . '/../uploads/_hints.json';
}

/**
 * Liefert, wie viele Hinweise ein Schüler für eine Aufgabe bereits erhalten hat.
 */
function getHintsShown(string $studentId, int $questId): int
{
    $path = hintProgressPath();
    if ($studentId === '' || !is_file($path)) {
        return 0;
    }
    $data = json_decode(file_get_contents($path), true);
    if (!is_array($data)) {
        return 0;
    }
    return (int)($data[$studentId][$questId] ?? 0);
}

/**
 * Erhöht den Hinweis-Zähler eines Schülers für eine Aufgabe (max. Anzahl Hinweise).
 * Gibt die Anzahl der bereits gezeigten Hinweise NACH der Erhöhung zurück.
 */
function bumpHintsShown(string $studentId, int $questId): int
{
    $path = hintProgressPath();
    $data = [];
    if (is_file($path)) {
        $data = json_decode(file_get_contents($path), true);
        if (!is_array($data)) {
            $data = [];
        }
    }

    // Maximale Hinweisanzahl dieser Aufgabe ermitteln.
    $maxHints = 0;
    foreach (loadQuests() as $q) {
        if ((int)($q['id'] ?? 0) === $questId) {
            $maxHints = count($q['hints'] ?? []);
            break;
        }
    }

    $current = (int)($data[$studentId][$questId] ?? 0);
    if ($current < $maxHints) {
        $current++;
    }
    $data[$studentId][$questId] = $current;

    file_put_contents($path, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    return $current;
}

/**
 * Setzt den Hinweis-Zähler einer Aufgabe zurück (z. B. nach dem Lösen).
 */
function resetHintProgress(string $studentId, int $questId): void
{
    $path = hintProgressPath();
    if (!is_file($path)) {
        return;
    }
    $data = json_decode(file_get_contents($path), true);
    if (!is_array($data) || !isset($data[$studentId][$questId])) {
        return;
    }
    unset($data[$studentId][$questId]);
    file_put_contents($path, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
}

/**
 * Liefert den vollständigen Kontext (statische Instruktionen + dynamische Quests).
 * Die Chat-Historie wird pro Anfrage übergeben.
 *
 * @param string $userMessage   Optional: aktuelle Schülernachricht. Wird genutzt,
 *                              um Schul-Infos (RAG) nur bei Bedarf einzublenden.
 * @param int    $activeQuestId Optional: die vom Schüler aktuell gewählte Aufgabe.
 *                              Wird als Fokus übergeben, damit die KI nicht über
 *                              andere Quests plaudert.
 */
function buildContext(string $userMessage = '', int $activeQuestId = 0): string
{
    $static = getContextInstructions();
    $quests = buildQuestsContext();
    $dynamic = "AKTUELLE AUFGABEN (verbindlich, können sich ändern – nutze immer diese Liste):\n" . $quests;

    $context = $static . "\n\n" . $dynamic;

    // Aktive Aufgabe als Fokus mitteilen (falls bekannt).
    if ($activeQuestId > 0) {
        $context .= "\n\n" . buildActiveQuestFocus($activeQuestId);
    }

    // Hinweis: Schul-Infos (Räume, Kontakt, Sekretariat, ...) werden der KI
    // bewusst NICHT übergeben. Sie werden serverseitig exakt über
    // matchSchoolAnswer() (genutzt in api/chat.php / api/school.php) beantwortet.

    return $context;
}

/**
 * Baut einen Fokus-Hinweis für die KI: So weiß das Modell, an welcher Aufgabe
 * der Schüler gerade arbeitet, und redet nicht über andere Quests.
 */
function buildActiveQuestFocus(int $questId): string
{
    foreach (loadQuests() as $q) {
        if ((int)($q['id'] ?? 0) !== $questId) {
            continue;
        }
        $title    = $q['title'] ?? '';
        $question = $q['question'] ?? $title;
        return "FOKUS-AUFGABE (der Schüler arbeitet gerade an dieser Aufgabe):\n"
            . "- ID: {$questId}\n"
            . "- Titel: {$title}\n"
            . "- Aufgabe: {$question}\n"
            . "WICHTIG: Antworte ausschließlich zu DIESER Aufgabe. Erwähne keine anderen Quests, keine anderen Aufgaben und keine anderen Lösungen. Wenn der Schüler über eine andere Aufgabe spricht, bleib freundlich bei der aktuellen Aufgabe.";
    }
    return '';
}

/**
 * Erkennt, ob der Schüler in seiner Nachricht explizit zu einer anderen Aufgabe
 * wechseln möchte (z. B. "Ich möchte mit Aufgabe 4 beginnen", "frage 3",
 * "Aufgabe 2 weitermachen"). Liefert die Quest-ID oder null.
 */
function detectQuestSwitch(string $message): ?int
{
    $q = mb_strtolower(trim($message), 'UTF-8');
    if ($q === '') {
        return null;
    }

    $validIds = [];
    foreach (loadQuests() as $quest) {
        $validIds[(int)($quest['id'] ?? 0)] = true;
    }
    if (empty($validIds)) {
        return null;
    }

    $num = null;

    // 0) Isolierte Nennung: "Aufgabe 4", "quest 3", "frage 4" (ganze Nachricht).
    if (preg_match('/^\s*(?:aufgabe|quest|frage|task)\s*(?:nr\.?\s*|nummer\s*)?\s*(\d{1,2})\s*[.!?]?\s*$/u', $q, $m)) {
        $num = (int)$m[1];
    }

    // 1) "mit/zur/bei/auf/für Aufgabe 4", "zu Aufgabe 4", "mit Quest 3" ...
    if ($num === null && preg_match('/(?:mit|zu|zur|bei|auf|für|fuer)\s+(?:aufgabe|quest|frage|task)\s*(?:nr\.?\s*|nummer\s*)?\s*(\d{1,2})\b/u', $q, $m)) {
        $num = (int)$m[1];
    }

    // 2) "Aufgabe 4 beginnen/weitermachen/..." (Verb nach der Nummer)
    if ($num === null && preg_match('/(?:aufgabe|quest|frage|task)\s*(?:nr\.?\s*|nummer\s*)?\s*(\d{1,2})\s+(?:beginn|anfang|start|weiter|mach|wechsel|konzentrier)/u', $q, $m)) {
        $num = (int)$m[1];
    }

    // 3) Wort-Zahlen: "Aufgabe vier", "mit Aufgabe vier" ...
    if ($num === null) {
        $wordMap = [
            'eins' => 1, 'zwei' => 2, 'drei' => 3, 'vier' => 4,
            'fünf' => 5, 'fuenf' => 5, 'sechs' => 6, 'sieben' => 7,
            'acht' => 8, 'neun' => 9, 'zehn' => 10,
        ];
        foreach ($wordMap as $word => $n) {
            if (preg_match('/(?:aufgabe|quest|frage|task)\s*(?:nr\.?\s*|nummer\s*)?\s*' . preg_quote($word, '/') . '\b/u', $q)) {
                $num = $n;
                break;
            }
        }
    }

    if ($num !== null && isset($validIds[$num])) {
        return $num;
    }
    return null;
}

/**
 * Liefert alle erledigten Quests als [studentId => [questId, ...]].
 */
function getAllCompleted(): array
{
    $path = __DIR__ . '/../uploads/_completed.json';
    if (!is_file($path)) {
        return [];
    }
    $data = json_decode(file_get_contents($path), true);
    if (!is_array($data)) {
        return [];
    }
    $result = [];
    foreach ($data as $studentId => $list) {
        if (is_array($list)) {
            $result[(string)$studentId] = array_values(array_unique(array_map('intval', $list)));
        }
    }
    return $result;
}

/**
 * Liefert alle Ausdruck-Konten (User-ID => Konto inkl. student_id + pin).
 */
function getAllAccounts(): array
{
    return loadAccounts();
}

/**
 * Liefert die Anzahl der hochgeladenen Bilder je student_id.
 */
function getImageCounts(): array
{
    $path = __DIR__ . '/../uploads/_manifest.json';
    if (!is_file($path)) {
        return [];
    }
    $manifest = json_decode(file_get_contents($path), true);
    if (!is_array($manifest)) {
        return [];
    }
    $counts = [];
    foreach ($manifest as $studentId => $entries) {
        $counts[(string)$studentId] = is_array($entries) ? count($entries) : 0;
    }
    return $counts;
}

/**
 * Liefert alle Foto-Ordner (ein Ordner pro Schüler-Konto) inklusive Bilder.
 *
 * Struktur der Rückgabe (für admin.php / api/admin_images.php):
 * [
 *   [
 *     'folder'      => 'TD-4K7Q',   // Ordnername = User-ID
 *     'student_id'  => 's_abc123',  // interne Schüler-ID
 *     'images'      => [
 *        ['file' => 'img_...jpg', 'url' => 'uploads/TD-4K7Q/img_...jpg',
 *         'time' => 1790331975, 'size' => 123456],
 *        ...
 *     ],
 *     'latest'      => 1790331975,  // Zeitstempel des neuesten Bildes
 *   ],
 *   ...
 * ]
 *
 * Ordner ohne Bilder werden ebenfalls geliefert (damit sie ersichtlich sind).
 */
function getImageFolders(): array
{
    $config  = loadConfig();
    $baseDir = rtrim($config['upload_dir'], '/\\');
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    // Zuordnung Ordnername (User-ID) => student_id aus den Konten.
    $studentIdByFolder = [];
    foreach (loadAccounts() as $userId => $acc) {
        $sid = (string)($acc['student_id'] ?? '');
        if ($sid !== '') {
            $studentIdByFolder[(string)$userId] = $sid;
        }
    }

    $folders = [];
    if (!is_dir($baseDir)) {
        return $folders;
    }

    foreach (scandir($baseDir) as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $dir = $baseDir . '/' . $entry;
        if (!is_dir($dir)) {
            continue; // _manifest.json, _accounts.json, ... überspringen
        }

        $images = [];
        foreach (scandir($dir) as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            $full = $dir . '/' . $file;
            if (!is_file($full)) {
                continue;
            }
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed, true)) {
                continue;
            }
            $images[] = [
                'file' => $file,
                'url'  => 'uploads/' . $entry . '/' . $file,
                'time' => (int)filemtime($full),
                'size' => (int)filesize($full),
            ];
        }

        // Neueste Bilder zuerst.
        usort($images, fn($a, $b) => $b['time'] <=> $a['time']);

        $folders[] = [
            'folder'     => $entry,
            'student_id' => $studentIdByFolder[$entry] ?? null,
            'images'     => $images,
            'latest'     => $images ? $images[0]['time'] : 0,
        ];
    }

    // Ordner mit den meisten/neuesten Bildern zuerst.
    usort($folders, function ($a, $b) {
        if (count($a['images']) !== count($b['images'])) {
            return count($b['images']) <=> count($a['images']);
        }
        return $b['latest'] <=> $a['latest'];
    });

    return $folders;
}

/**
 * Löscht EIN hochgeladenes Bild aus einem Schüler-Ordner und entfernt den
 * Eintrag aus _manifest.json.
 *
 * @param string $folder   Ordnername (User-ID), z. B. "TD-4K7Q"
 * @param string $filename Dateiname, z. B. "img_20260925_122615_7b944566.jpg"
 * @return bool true, wenn die Datei gelöscht wurde
 */
function deleteStudentImage(string $folder, string $filename): bool
{
    // Sicherheitsprüfung: keine Pfad-Tricks (../) und nur erlaubte Zeichen.
    if ($folder === '' || $filename === '') {
        return false;
    }
    if (strpbrk($folder, "/\\") !== false || strpbrk($filename, "/\\") !== false) {
        return false;
    }
    if ($filename === '.' || $filename === '..' || $folder === '.' || $folder === '..') {
        return false;
    }

    $config  = loadConfig();
    $baseDir = rtrim($config['upload_dir'], '/\\');
    $path    = $baseDir . '/' . $folder . '/' . $filename;

    // Nur Dateien innerhalb des Upload-Verzeichnisses erlauben.
    $real = realpath($path);
    $realBase = realpath($baseDir);
    if ($real === false || $realBase === false || strpos($real, $realBase) !== 0) {
        return false;
    }
    if (!is_file($real)) {
        return false;
    }

    $deleted = @unlink($real);
    if (!$deleted) {
        return false;
    }

    // Manifest aktualisieren: alle Einträge mit diesem Dateinamen entfernen.
    $manifestPath = imageManifestPath();
    if (is_file($manifestPath)) {
        $manifest = json_decode(file_get_contents($manifestPath), true);
        if (is_array($manifest)) {
            $changed = false;
            foreach ($manifest as $sid => $entries) {
                if (!is_array($entries)) {
                    continue;
                }
                $filtered = array_values(array_filter(
                    $entries,
                    fn($e) => ($e['file'] ?? '') !== $filename
                ));
                if (count($filtered) !== count($entries)) {
                    $changed = true;
                    if ($filtered) {
                        $manifest[$sid] = $filtered;
                    } else {
                        unset($manifest[$sid]);
                    }
                }
            }
            if ($changed) {
                file_put_contents(
                    $manifestPath,
                    json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
                    LOCK_EX
                );
            }
        }
    }

    return true;
}

/**
 * Bündelt alle Schüler-Daten für das Dashboard:
 *  - user_id (aus dem Ausdruck-Konto, falls vorhanden)
 *  - student_id
 *  - completed  : Anzahl erledigter Quests
 *  - total      : Gesamtzahl der Quests
 *  - done       : bool (alles erledigt)
 *  - images     : Anzahl hochgeladener Bilder
 *  - created    : Zeitstempel des Kontos
 *
 * Liefert zusätzlich eine Liste ALLER bekannter student_ids (aus Konten,
 * Abschlussliste und Bild-Manifest – vereinigt).
 */
function getDashboardData(): array
{
    $accounts    = getAllAccounts();
    $completed   = getAllCompleted();
    $imageCounts = getImageCounts();
    $totalQuests = count(loadQuests());

    // Alle bekannten student_ids vereinigen.
    $studentIds = [];

    // Konten: userId => student_id UND umgekehrt student_id => userId
    $userIdByStudent = [];
    foreach ($accounts as $userId => $acc) {
        $sid = (string)($acc['student_id'] ?? '');
        if ($sid === '') {
            continue;
        }
        $studentIds[$sid] = true;
        $userIdByStudent[$sid] = $userId;
    }
    foreach ($completed as $sid => $list) {
        $studentIds[$sid] = true;
    }
    foreach ($imageCounts as $sid => $count) {
        $studentIds[$sid] = true;
    }

    $students = [];
    foreach (array_keys($studentIds) as $sid) {
        $doneIds = $completed[$sid] ?? [];
        $students[] = [
            'user_id'    => $userIdByStudent[$sid] ?? null,
            'student_id' => $sid,
            'completed'  => count($doneIds),
            'total'      => $totalQuests,
            'done'       => $totalQuests > 0 && count($doneIds) >= $totalQuests,
            'images'     => $imageCounts[$sid] ?? 0,
            'created'    => null,
        ];
    }

    // created-Zeitstempel aus den Konten ergänzen.
    $createdByStudent = [];
    foreach ($accounts as $userId => $acc) {
        $sid = (string)($acc['student_id'] ?? '');
        if ($sid !== '') {
            $createdByStudent[$sid] = (int)($acc['created'] ?? 0);
        }
    }
    foreach ($students as &$s) {
        $s['created'] = $createdByStudent[$s['student_id']] ?? null;
    }
    unset($s);

    // Sortieren: erst die noch nicht fertigen, dann nach Zeitstempel absteigend.
    usort($students, function ($a, $b) {
        if ($a['done'] !== $b['done']) {
            return $a['done'] ? 1 : -1; // offene zuerst
        }
        return ($b['created'] ?? 0) <=> ($a['created'] ?? 0);
    });

    // Pro Quest zählen, wie viele User sie erledigt haben.
    $perQuest = [];
    foreach (loadQuests() as $q) {
        $perQuest[(int)$q['id']] = 0;
    }
    foreach ($completed as $sid => $list) {
        foreach ($list as $questId) {
            $perQuest[(int)$questId] = ($perQuest[(int)$questId] ?? 0) + 1;
        }
    }

    return [
        'students'    => $students,
        'total_quests'=> $totalQuests,
        'per_quest'   => $perQuest,
    ];
}

/* ============================================================
 * KI-Request-Logging (für das Admin-Dashboard)
 * ============================================================ */

function requestLogPath(): string
{
    return __DIR__ . '/../uploads/_requests.jsonl';
}

function logAiRequest(array $entry): void
{
    $entry['time'] = time();
    $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    file_put_contents(requestLogPath(), $line . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * Liefert die zuletzt protokollierten KI-Requests (neueste zuerst).
 */
function getAiRequests(int $limit = 300): array
{
    $path = requestLogPath();
    if (!is_file($path)) {
        return [];
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return [];
    }
    $lines = array_slice($lines, -$limit);
    $rows = [];
    foreach ($lines as $line) {
        $row = json_decode($line, true);
        if (is_array($row)) {
            $rows[] = $row;
        }
    }
    return array_reverse($rows);
}

/**
 * Grobe Token-Schätzung für Provider, die keine usage liefern.
 * Für deutschen/englischen Mischtext: ~4 Zeichen pro Token.
 */
function estimateTokens(string $text): int
{
    $text = trim((string)$text);
    if ($text === '') {
        return 0;
    }
    return max(1, (int)ceil(mb_strlen($text, 'UTF-8') / 4));
}

/**
 * Extrahiert den reinen Text aus den API-Messages (für Token-/Zeichen-Schätzung).
 */
function computePromptText(array $messages): string
{
    $out = '';
    foreach ($messages as $m) {
        $c = $m['content'] ?? '';
        if (is_array($c)) {
            foreach ($c as $part) {
                if (is_string($part)) {
                    $out .= $part . ' ';
                } elseif (is_array($part) && isset($part['text'])) {
                    $out .= $part['text'] . ' ';
                }
            }
        } else {
            $out .= (string)$c . ' ';
        }
    }
    return $out;
}

/**
 * Liefert die Größe des Prompts in Zeichen (nur Text, ohne Bild-Base64).
 */
function computePromptChars(array $messages): int
{
    return mb_strlen(computePromptText($messages), 'UTF-8');
}

/**
 * Protokolliert einen KI-Request inkl. Token, Kontextgröße, Dauer und Status.
 */
function logChatRequest(array $result, array $apiMessages, string $studentId, int $questId, string $type = 'text'): void
{
    $config = loadConfig();
    $provider = $result['provider'] ?? ($config['provider'] ?? '');

    $usage = is_array($result['usage'] ?? null) ? $result['usage'] : [];
    $promptTokens = (int)($usage['prompt_tokens'] ?? 0);
    $completionTokens = (int)($usage['completion_tokens'] ?? 0);
    $totalTokens = (int)($usage['total_tokens'] ?? ($promptTokens + $completionTokens));

    if ($promptTokens <= 0) {
        $promptTokens = estimateTokens(computePromptText($apiMessages));
    }
    if ($completionTokens <= 0) {
        $completionTokens = estimateTokens((string)($result['content'] ?? ''));
    }
    if ($totalTokens <= 0) {
        $totalTokens = $promptTokens + $completionTokens;
    }

    logAiRequest([
        'provider'          => $provider,
        'model'             => (string)($result['model'] ?? ''),
        'student_id'        => $studentId,
        'quest_id'          => $questId > 0 ? $questId : null,
        'type'              => $type,
        'context_chars'     => computePromptChars($apiMessages),
        'prompt_tokens'     => $promptTokens,
        'completion_tokens' => $completionTokens,
        'total_tokens'      => $totalTokens,
        'duration_ms'       => (int)($result['duration_ms'] ?? 0),
        'ok'                => !isset($result['error']),
        'error'             => isset($result['error']) ? (string)$result['error'] : null,
    ]);
}
