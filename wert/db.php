<?php
// db.php - FIXED nach DB-Migration
require_once 'config.php';
require_once __DIR__ . '/fehlerziel.php';   // Ziel fuer Fehlermeldungen, muss vor allem anderen stehen

// Update laeuft (backend/update.php, ab 4.7): ausser der Update-Seite selbst
// wartet jede Seite, bis die Dateien getauscht und migriert sind. Schalter
// aelter als 15 Minuten gilt nicht mehr (VS_UPD_WARTUNG_MAX, update_helpers.php).
if (PHP_SAPI !== 'cli' && defined('BACKUP_DIR')
    && is_file($_vsWartung = rtrim((string)BACKUP_DIR, '/') . '/update/wartung.json')
    && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) !== realpath(__DIR__ . '/backend/update.php')) {
    $_vsWartungSeit = json_decode((string)@file_get_contents($_vsWartung), true)['seit'] ?? 0;
    if (is_int($_vsWartungSeit) && time() - $_vsWartungSeit < 900) {
        http_response_code(503);
        header('Retry-After: 30');
        header('Content-Type: text/html; charset=utf-8');
        exit('<!DOCTYPE html><meta charset="utf-8"><meta http-equiv="refresh" content="30">'
           . '<title>ValuSafe</title><p style="font-family:sans-serif;margin:40px">'
           . 'ValuSafe wird gerade aktualisiert. Bitte in einer Minute erneut laden. / '
           . '<span lang="en">ValuSafe is being updated. Please reload in a minute.</span></p>');
    }
    unset($_vsWartungSeit);
}
unset($_vsWartung);
require_once 'security.php';
require_once 'SecurityHeaders.php';

// Security Headers setzen (bevor irgendwas ausgegeben wird)
if (!headers_sent()) {
    SecurityHeaders::setHeaders();
}

// Session nur starten wenn Headers noch nicht gesendet - mit HttpOnly,
// Secure (bei HTTPS) und SameSite (OWASP-A02-001, sitzung_helpers.php)
require_once __DIR__ . '/sitzung_helpers.php';
vsSitzungStarten();

// Session-Timeout prüfen
if (isset($_SESSION['user_id'])) {
    if (!Security::checkSessionTimeout()) {
        if (!headers_sent()) {
            header('Location: /login.php?timeout=1');
            exit;
        }
    }
}

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    
} catch(PDOException $e) {
    Security::logSecurityEvent('database_error', ['message' => $e->getMessage()]);
    die("Datenbankverbindung fehlgeschlagen.");
}

// Sitzung bei jeder Anfrage gegen users abgleichen (OWASP-A07-003, 4.6):
// geloeschtes Konto, geaendertes Passwort oder Hoechstdauer -> abmelden;
// Rolle und Benutzername kommen aus der Datenbank. Siehe sitzung_helpers.php.
if (isset($_SESSION['user_id'])) {
    try {
        $stmt = $pdo->prepare("SELECT username, role, password FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $zeile = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        $sitzungStand = vsSitzungPruefen($_SESSION, $zeile, time(), vsSitzungHoechstdauer());
    } catch (PDOException $e) {
        // Lieber abmelden als mit ungeprueften Rechten weiterarbeiten.
        error_log('Sitzungsabgleich: ' . $e->getMessage());
        $sitzungStand = 'fehler';
    }
    if ($sitzungStand !== 'ok') {
        Security::logSecurityEvent('session_ended', [
            'grund'    => $sitzungStand,
            'user_id'  => (int)$_SESSION['user_id'],
            'username' => $_SESSION['username'] ?? '',
        ]);
        session_unset();
        session_destroy();
        if (!headers_sent()) {
            header('Location: /login.php?timeout=1');
        }
        exit;
    }
    unset($stmt, $zeile, $sitzungStand);
}

// Hier stand bis 4.3.3 eine zweite, per mysqli aufgebaute Datenbankverbindung
// ("fuer mysqli-Kompatibilitaet"). Sie wurde von keiner einzigen Stelle der
// Anwendung genutzt, oeffnete aber bei JEDEM Seitenaufruf eine zusaetzliche
// Verbindung — auf allen Instanzen. Im Fehlerfall gab sie zudem die rohe
// Verbindungsmeldung per die() an den Browser aus.
// Die Docker-Installationsanleitung 3.22 fuehrte sie als ersten von vier
// kritischen Eingriffen: im Container stoerte sie den Anmeldevorgang.

if (!isset($_SESSION['theme'])) {
    $_SESSION['theme'] = 'cloud';
}

function isLoggedIn() {
    if (!isset($_SESSION['user_id']) ||
        !isset($_SESSION['username']) ||
        !isset($_SESSION['login_time'])) {
        return false;
    }
    // Session-Fingerprint prüfen (Session Hijacking-Schutz)
    if (!Security::validateSessionFingerprint()) {
        session_unset();
        session_destroy();
        if (!headers_sent()) {
            header('Location: /login.php?error=session');
        }
        exit;
    }
    return true;
}

function syncUserTheme() {
    global $pdo;
    if (isLoggedIn()) {
        try {
            $stmt = $pdo->prepare("SELECT theme FROM users WHERE username = ?");
            $stmt->execute([$_SESSION['username']]);
            $user = $stmt->fetch();
            
            if ($user && !empty($user['theme'])) {
                $_SESSION['theme'] = $user['theme'];
            }
        } catch (PDOException $e) {
            // Fehler ignorieren
        }
    }
}

function requireLogin() {
    if (!isLoggedIn()) {
        if (!headers_sent()) {
            header('Location: /login.php');
            exit;
        } else {
            // Wenn Headers schon gesendet (z.B. AJAX), JSON-Error
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) || 
                (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'json') !== false)) {
                echo json_encode(['success' => false, 'error' => 'Not logged in']);
                exit;
            }
            exit('Not logged in');
        }
    }
    
    // Role aus DB nachladen falls nicht in Session (PDO)
    if (!isset($_SESSION['role']) && isset($_SESSION['user_id'])) {
        global $pdo;
        try {
            $stmt = $pdo->prepare("SELECT role, username FROM users WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $_SESSION['role'] = $row['role'];
                if (!isset($_SESSION['username'])) {
                    $_SESSION['username'] = $row['username'];
                }
            }
        } catch (Exception $e) {
            // Fehler still loggen, kein Output
            error_log("requireLogin role lookup failed: " . $e->getMessage());
        }
    }
}

// isAdmin(), isRealAdmin(), hasPermission() und die uebrigen Rechte-
// funktionen stehen seit 4.6 in rechte_helpers.php (ohne Seiteneffekte,
// damit die Tests sie einbinden koennen). Verhalten unveraendert.
require_once __DIR__ . '/rechte_helpers.php';

// isSuperAdmin(), hatSuperAdmin() und darfSuperAdminAktionen() stehen seit
// 4.9.2 ebenfalls in rechte_helpers.php (Tests ohne Datenbank).

/**
 * Prüft ob eine SuperAdmin-Einstellung aktiv ist.
 * Fallback: true (erlaubt) wenn Einstellung nicht gesetzt.
 */
function getSuperAdminSetting(string $key, bool $default = true): bool {
    global $db;
    try {
        $row = $db->selectOne(
            "SELECT setting_value FROM app_settings WHERE setting_key = ?",
            [$key]
        );
        if (!$row) return $default;
        return $row['setting_value'] === '1';
    } catch (Exception $e) {
        return $default;
    }
}

/**
 * Fordert Admin-Berechtigung
 */
function requireAdmin() {
    requireLogin();
    // isRealAdmin(): waehrend eines Rollenwechsels muss der Admin
    // switch_role.php weiterhin erreichen, um zurueckzuwechseln.
    if (!isRealAdmin()) {
        die('Zugriff verweigert. Admin-Berechtigung erforderlich.');
    }
}

/**
 * Wie requireAdmin(), nur eine Stufe hoeher. Fuer Vorgaenge, die sich nicht
 * rueckgaengig machen lassen und den Nachweis betreffen, wer was getan hat.
 *
 * Auf Instanzen ohne eingerichteten SuperAdmin faellt die Pruefung auf Admin
 * zurueck. Der Sinn der hoeheren Stufe ist, dass eine NIEDRIGERE Rolle nicht
 * kann, was die hoehere schuetzt. Gibt es die hoehere gar nicht, ist der
 * Admin die oberste Instanz — dann waere die Pruefung keine Absicherung,
 * sondern wuerde die Funktion nur fuer alle sperren.
 */
function requireSuperAdmin() {
    requireLogin();
    if (isSuperAdmin()) return;
    if (!hatSuperAdmin() && isRealAdmin()) return;
    die('Zugriff verweigert. SuperAdmin-Berechtigung erforderlich.');
}

/**
 * Alias für Rückwärtskompatibilität — entspricht canEdit()-Prüfung
 */
function requireEditPermission() {
    requireLogin();
    if (!function_exists('canEdit') || !canEdit()) {
        header('Location: index.php');
        exit;
    }
}

/**
 * PHP-Groessenangabe aus der php.ini ("4M", "512K", "1G", "8388608") in Bytes.
 * 0 oder leer bedeutet bei post_max_size: keine Grenze. (4.9.3, aus Valu-Basic 2.9.2)
 */
function vbIniBytes($wert) {
    $wert = trim((string)$wert);
    if ($wert === '') {
        return 0;
    }
    $zahl = (int)$wert;
    switch (strtoupper(substr($wert, -1))) {
        case 'G': $zahl *= 1024;
        // weiter
        case 'M': $zahl *= 1024;
        // weiter
        case 'K': $zahl *= 1024;
    }
    return max(0, $zahl);
}

/**
 * Groesste Datei, die der Server je Anfrage wirklich annimmt: kleinster Wert aus
 * upload_max_filesize, post_max_size (abzueglich Platz fuer die uebrigen Felder)
 * und MAX_FILE_SIZE. Bis 4.9.2 kannte das JavaScript nur MAX_FILE_SIZE (16 MB),
 * beim Hoster gelten aber z. B. 4 MB. (4.9.3, aus Valu-Basic 2.9.2)
 */
function vbUploadGrenzeBytes() {
    $grenzen = [];
    if (defined('MAX_FILE_SIZE')) {
        $grenzen[] = (int)MAX_FILE_SIZE;
    }
    $upload = vbIniBytes(ini_get('upload_max_filesize'));
    if ($upload > 0) {
        $grenzen[] = $upload;
    }
    $post = vbIniBytes(ini_get('post_max_size'));
    if ($post > 0) {
        $grenzen[] = max(1, $post - 64 * 1024);
    }
    return $grenzen ? min($grenzen) : 16 * 1024 * 1024;
}

/** Bytes als MB-Zahl fuer Meldungen: 4194304 -> "4", 1572864 -> "1,5" (Englisch "1.5") */
function vbMbText($bytes) {
    $s = number_format($bytes / 1048576, 1, '.', '');
    if (substr($s, -2) === '.0') {
        return substr($s, 0, -2);
    }
    $lang = $_SESSION['lang'] ?? ($GLOBALS['currentLang'] ?? 'de');
    return $lang === 'en' ? $s : str_replace('.', ',', $s);
}

/**
 * true, wenn PHP den POST-Inhalt verworfen hat, weil er post_max_size
 * ueberschritt: Content-Length > 0, aber $_POST und $_FILES leer. Dann fehlt
 * auch das CSRF-Token, und ohne diese Pruefung sah der Nutzer nur
 * "Ungueltiges Sicherheits-Token". (4.9.3, aus Valu-Basic 2.9.2)
 */
function vbPostZuGross() {
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
        && empty($_POST) && empty($_FILES);
}

/** Meldung zu vbPostZuGross() in der Sprache des Benutzers */
function vbPostZuGrossMeldung() {
    $text = function_exists('t') ? t('upload_err_post_size') : 'upload_err_post_size';
    if ($text === 'upload_err_post_size') {
        $text = 'Die Anfrage war mit %s MB zu groß. Der Server nimmt höchstens %s MB auf einmal an. Bitte weniger oder kleinere Dateien auf einmal hochladen.';
    }
    return sprintf($text,
        vbMbText((int)($_SERVER['CONTENT_LENGTH'] ?? 0)),
        vbMbText(vbIniBytes(ini_get('post_max_size'))));
}

function validateRequest() {
    if (vbPostZuGross()) {
        http_response_code(413);
        die(htmlspecialchars(vbPostZuGrossMeldung(), ENT_QUOTES, 'UTF-8'));
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!Security::validateCSRFToken($token)) {
            die('Ungültiges Sicherheits-Token.');
        }
    }
}

if (file_exists(__DIR__ . '/lang/language.php')) {
    require_once __DIR__ . '/lang/language.php';
}

// Die zehn Sprachen der Anwendung (wert/lang/*.php; ga = Irisch seit 4.5)
const VS_SPRACHEN = ['de', 'en', 'fr', 'es', 'it', 'nl', 'pl', 'pt', 'tr', 'ga'];

/** Sprache ohne Sitzung: Cookie user_language, dann Accept-Language, dann 'de'. */
function vsErkannteSprache(): string {
    $cookie = $_COOKIE['user_language'] ?? '';
    if (in_array($cookie, VS_SPRACHEN, true)) return $cookie;
    // "en-GB,en;q=0.9,de;q=0.8" - Reihenfolge der Angaben genuegt, die
    // Browser schreiben sie ohnehin nach Gewichtung absteigend.
    foreach (explode(',', $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '') as $teil) {
        $code = strtolower(substr(trim($teil), 0, 2));
        if (in_array($code, VS_SPRACHEN, true)) return $code;
    }
    return 'de';
}

if (!function_exists('loadLanguage')) {
    function loadLanguage() {
        global $translations;
        
        if (!isset($_SESSION['lang'])) {
            // Noch keine Sitzungssprache (z. B. Anmeldeseite): bis 4.3.32 immer
            // 'de' - englische Besucher der Demo sahen zuerst Deutsch. Jetzt:
            // gemerktes Cookie, sonst Browsersprache, sonst Deutsch. Nach der
            // Anmeldung gilt die im Konto gespeicherte Sprache (login.php).
            $_SESSION['lang'] = vsErkannteSprache();
        }
        
        $currentLang = $_SESSION['lang'];
        $langFile = __DIR__ . '/lang/' . $currentLang . '.php';
        
        if (file_exists($langFile)) {
            $translations = require $langFile;
        }
        
        return $currentLang;
    }
}

if (!function_exists('t')) {
    function t($key) {
        global $translations;
        return $translations[$key] ?? $key;
    }
}

$currentLang = loadLanguage();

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

function getLanguageFlags() {
    return ['de' => '🇩🇪', 'en' => '🇬🇧'];
}

function getLanguageNames() {
    return ['de' => 'Deutsch', 'en' => 'English'];
}

// FIXED: Verwende 'role' statt 'berechtigung'

function getUserRole() {
    return $_SESSION['role'] ?? 'read';
}

function getRoleBadge($role) {
    $badges = [
        'admin' => '<span class="role-badge role-admin">🔥 Admin</span>',
        'edit' => '<span class="role-badge role-editor">✏️ Editor</span>',
        'read' => '<span class="role-badge role-readonly">👁️ Viewer</span>'
    ];
    return $badges[$role] ?? '';
}

// Klasse Database steht seit 4.6 in Database.php (siehe dort).
require_once __DIR__ . '/Database.php';

// WICHTIG: $db initialisieren!
$db = new Database($pdo);

// Activity-Tracking ("Wer ist online", user_activity.php) am 27.10.2026 ausgebaut:
// war seit dem Wechsel auf header_next*.php ohne Einbindung und damit tot.
?>
