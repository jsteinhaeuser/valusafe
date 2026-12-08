<?php
/**
 * schreibweise.php - Zahlen, Betraege und Daten in der Schreibweise der
 * Sprache (4.9.10). Eigene Datei, damit die Tests sie laden koennen, ohne
 * db.php einzubinden (db.php baut beim Einbinden die Datenbankverbindung auf).
 * Eingebunden von db.php; Sprache aus $_SESSION['lang'], sonst $currentLang.
 */

/**
 * Schreibweise von Zahlen, Betraegen und Daten je Sprache (4.9.10).
 * Bis 4.9.9 stand ueberall fest number_format(..., ',', '.') . ' €' und
 * date('d.m.Y') - die englische Oberflaeche zeigte "53.107,00 €" und
 * "22.12.2026". Die Waehrung bleibt Euro, nur die Schreibweise folgt der
 * Sprache. Dieselben Schreibweisen liefert Intl im Browser fuer vsJsLocale().
 * Leerzeichen: geschuetzt (U+00A0), Tausender fr: schmal geschuetzt (U+202F).
 */
function vsSchreibweise(): array {
    static $tabelle = [
        // Sprache => [Dezimal, Tausender, Betrag, Datum, Intl-Locale]
        'de' => [',', '.',        "%s\u{00A0}€", 'd.m.Y', 'de-DE'],
        'en' => ['.', ',',        '€%s',         'd/m/Y', 'en-GB'],
        'fr' => [',', "\u{202F}", "%s\u{00A0}€", 'd/m/Y', 'fr-FR'],
        'es' => [',', '.',        "%s\u{00A0}€", 'd/m/Y', 'es-ES'],
        'it' => [',', '.',        "%s\u{00A0}€", 'd/m/Y', 'it-IT'],
        'nl' => [',', '.',        "€\u{00A0}%s", 'd-m-Y', 'nl-NL'],
        'pl' => [',', "\u{00A0}", "%s\u{00A0}€", 'd.m.Y', 'pl-PL'],
        'pt' => [',', "\u{00A0}", "%s\u{00A0}€", 'd/m/Y', 'pt-PT'],
        'tr' => [',', '.',        '€%s',         'd.m.Y', 'tr-TR'],
        'ga' => ['.', ',',        '€%s',         'd/m/Y', 'ga-IE'],
    ];
    $lang = $_SESSION['lang'] ?? ($GLOBALS['currentLang'] ?? 'de');
    return $tabelle[$lang] ?? $tabelle['de'];
}

/** Zahl in der Schreibweise der Sprache: vsZahl(1234.5, 1) -> "1.234,5" / "1,234.5" */
function vsZahl($zahl, int $stellen = 0): string {
    [$dez, $tsd] = vsSchreibweise();
    return number_format((float)$zahl, $stellen, $dez, $tsd);
}

/** Betrag in Euro: vsBetrag(53107) -> "53.107,00 €" / "€53,107.00"; Minus vor dem Zeichen */
function vsBetrag($betrag, int $stellen = 2): string {
    $betrag = (float)$betrag;
    $text = sprintf(vsSchreibweise()[2], vsZahl(abs($betrag), $stellen));
    return ($betrag < 0 && round(abs($betrag), $stellen) > 0 ? '-' : '') . $text;
}

/** Datum (Text oder Zeitstempel) in der Schreibweise der Sprache, '' bleibt '' */
function vsDatum($datum, bool $mitZeit = false, bool $sekunden = false): string {
    if ($datum === null || $datum === '' || $datum === '0000-00-00' || $datum === '0000-00-00 00:00:00') {
        return '';
    }
    // Zeitstempel kommen auch als Ziffernfolge (JSON, filemtime ueber Arrays)
    $ts = (is_int($datum) || is_float($datum) || (is_string($datum) && ctype_digit($datum)))
        ? (int)$datum : strtotime((string)$datum);
    if ($ts === false) {
        return '';
    }
    return date(vsSchreibweise()[3] . ($mitZeit ? ($sekunden ? ' H:i:s' : ' H:i') : ''), $ts);
}

/** Locale fuer Intl.NumberFormat / toLocaleDateString im Browser */
function vsJsLocale(): string {
    return vsSchreibweise()[4];
}
