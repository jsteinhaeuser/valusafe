<?php
/**
 * sitzung_ping.php - Restzeit der Anmeldung abfragen oder verlaengern
 * (Warnung vor dem Ablauf, WCAG 2.2.1, 4.9.9; components/sitzung_warnung.php)
 *
 *   GET   nur abfragen - die Sitzung wird dabei NICHT verlaengert
 *   POST  mit csrf_token - verlaengert wie jeder andere Seitenaufruf
 *
 * Antwort JSON: {"angemeldet": bool, "rest": Sekunden, "verlaengerbar": bool}.
 * Ist die Sitzung schon abgelaufen, leitet db.php wie ueblich auf login.php
 * um; das Skript wertet eine Antwort ohne JSON als "abgelaufen".
 */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    define('VS_SITZUNG_NUR_PRUEFEN', true);
}
require_once __DIR__ . '/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!isLoggedIn()) {
    echo json_encode(['angemeldet' => false]);
    exit;
}
if (!defined('VS_SITZUNG_NUR_PRUEFEN') && !Security::validateCSRFToken($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['angemeldet' => true, 'fehler' => 'csrf']);
    exit;
}
$hoechst = function_exists('vsSitzungHoechstdauer') ? vsSitzungHoechstdauer() : 10 * 365 * 86400;   // Valu-Basic: keine Hoechstdauer
$r = vsSitzungRestzeit($_SESSION, time(), (int)SESSION_LIFETIME, $hoechst);
echo json_encode(['angemeldet' => true, 'rest' => $r['rest'], 'verlaengerbar' => $r['verlaengerbar']]);
