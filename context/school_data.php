<?php
/**
 * Strukturierte Schul-Infos für die RAG-Antworten.
 *
 * Diese Daten werden von api/school.php verwendet, um Fragen zu Gebäude,
 * Räumen, Sekretariat, Kontakt usw. EXAKT und zuverlässig zu beantworten –
 * ohne dass die KI die Antwort frei formulieren muss.
 */

return [
    'name' => 'BHAK/BHAS/Pflege FS Schwaz',
    'standort' => 'Tirol, Österreich',
    'direktor' => 'Mag. Fritz Hellmayr',
    'administrator' => 'Mag. Michael Allram',
    'sekretariat' => 'Eslem Ardic & Annalena Kaliwoda',

    'kontakt' => [
        'web'     => 'www.hak-schwaz.at',
        'telefon' => '05242 62798',
        'adresse' => 'Johannes-Messner-Weg 14, 6130 Schwaz',
    ],

    // Räume je Stockwerk (Reihenfolge bleibt erhalten).
    'raeume' => [
        'EG'     => ['Sekretariat', 'Direktor', 'Administrator', 'Konferenzzimmer', 'Aula'],
        'UG'     => ['Medienraum', 'Lager', 'Tischtennistisch', 'Garderobe'],
        '1. OG'  => ['DV4', 'DV5', 'DV6', 'BWZ', 'Präsentationsraum', 'Cool-Raum'],
        '2. OG'  => ['DV1', 'DV2', 'DV7', 'Biologiesaal'],
    ],

    'hinweis' => '„DV" und „DVS" bedeuten dasselbe (Datenverarbeitung bzw. Datenverarbeitungssaal).',
];
