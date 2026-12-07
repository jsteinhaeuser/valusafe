<?php
/**
 * components/sitzung_warnung.php - Warnung vor dem Ende der Anmeldung
 * (WCAG 2.2.1 Zeiteinteilung anpassbar, 4.9.9)
 *
 * Bis 4.9.8 endete die Sitzung nach SESSION_LIFETIME ohne Untaetigkeit-
 * Vorwarnung. Wer lange an einem Formular tippte, verlor die Eingaben:
 * Tippen allein ist kein Seitenaufruf.
 *
 * Jetzt:
 * - Solange auf der Seite getippt oder geklickt wird, verlaengert das Skript
 *   die Sitzung im Hintergrund (hoechstens alle 5 Minuten, sitzung_ping.php).
 * - 5 Minuten vor dem Ende fragt es den Server nach der echten Restzeit
 *   (ein anderer Tab kann verlaengert haben) und zeigt dann einen Dialog
 *   mit "Angemeldet bleiben" und "Abmelden".
 * - Die Hoechstdauer seit der Anmeldung (sitzung_helpers.php) laesst sich
 *   nicht verlaengern; kurz davor nur der Hinweis, jetzt zu speichern.
 * - Ist die Zeit um, bleibt die Seite stehen (Eingaben sichtbar, zum
 *   Kopieren) - "Neu anmelden" fuehrt zur Anmeldung.
 *
 * Eingebunden in footer_next.php, footer_next_page.php und
 * backend/layout/footer_next_page.php, nach components/vs_dialog.php
 * (dessen Aussehen .vs-dialog in css/next.css wird mitbenutzt).
 */
if (defined('VS_SITZUNG_WARNUNG_EINGEBUNDEN')) { return; }
define('VS_SITZUNG_WARNUNG_EINGEBUNDEN', true);
if (!function_exists('isLoggedIn') || !isLoggedIn() || !function_exists('vsSitzungRestzeit') || !defined('SESSION_LIFETIME')) { return; }

// Valu-Basic kennt keine Hoechstdauer seit der Anmeldung: dann praktisch unbegrenzt
$vsSwHoechst = function_exists('vsSitzungHoechstdauer') ? vsSitzungHoechstdauer() : 10 * 365 * 86400;
$vsSwRest = vsSitzungRestzeit($_SESSION, time(), (int)SESSION_LIFETIME, $vsSwHoechst);
// Seiten im Admin-Bereich liegen eine Ebene tiefer
$vsSwBasis = (basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')) === 'backend') ? '../' : '';
$vsSwJson = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
$vsSwKonfig = [
    'rest'          => (int)$vsSwRest['rest'],
    'verlaengerbar' => (bool)$vsSwRest['verlaengerbar'],
    'warnen'        => 300,
    'ping'          => $vsSwBasis . 'sitzung_ping.php',
    'login'         => $vsSwBasis . 'login.php?timeout=1',
    'logout'        => $vsSwBasis . 'logout.php',
    'csrf'          => Security::generateCSRFToken(),
    't' => [
        'titel'      => t('sitzung_titel'),
        'warnung'    => t('sitzung_warnung'),
        'warnung1'   => t('sitzung_warnung_eine'),
        'hoechst'    => t('sitzung_hoechst'),
        'hoechst1'   => t('sitzung_hoechst_eine'),
        'abgelaufen' => t('sitzung_abgelaufen'),
        'bleiben'    => t('sitzung_bleiben'),
        'abmelden'   => t('nav_logout'),
        'neu'        => t('sitzung_neu_anmelden'),
        'verlaengert'=> t('sitzung_verlaengert'),
    ],
];
?>
<div class="vs-dialog-backdrop" id="vsSitzungHg" hidden>
    <div class="vs-dialog" role="alertdialog" aria-modal="true" aria-labelledby="vsSitzungTitel" aria-describedby="vsSitzungText">
        <h2 class="vs-dialog-title" id="vsSitzungTitel"><?php echo htmlspecialchars(t('sitzung_titel'), ENT_QUOTES, 'UTF-8'); ?></h2>
        <p class="vs-dialog-text" id="vsSitzungText"></p>
        <div class="vs-dialog-actions">
            <button type="button" class="vs-dialog-btn vs-dialog-btn-secondary" id="vsSitzungAb"></button>
            <button type="button" class="vs-dialog-btn vs-dialog-btn-primary" id="vsSitzungBleiben"></button>
        </div>
    </div>
</div>
<div class="sr-only" id="vsSitzungStatus" role="status" aria-live="polite"></div>
<script>
(function () {
    'use strict';
    var K = <?php echo json_encode($vsSwKonfig, $vsSwJson); ?>;
    var hg = document.getElementById('vsSitzungHg');
    if (!hg) { return; }
    var text = document.getElementById('vsSitzungText');
    var knopfAb = document.getElementById('vsSitzungAb');
    var knopfBleiben = document.getElementById('vsSitzungBleiben');
    var status = document.getElementById('vsSitzungStatus');
    knopfBleiben.textContent = K.t.bleiben;

    var ende = Date.now() + K.rest * 1000;
    var verlaengerbar = K.verlaengerbar;
    var letzterPing = Date.now();          // der Seitenaufruf selbst hat verlaengert
    var weckerWarnung = null, weckerAnzeige = null;
    var offen = false, abgelaufenZustand = false, vorherFokus = null;

    function planen() {
        clearTimeout(weckerWarnung);
        var bis = ende - Date.now() - K.warnen * 1000;
        weckerWarnung = setTimeout(pruefen, Math.max(1000, bis));
    }

    function uebernehmen(d) {
        if (!d || !d.angemeldet || typeof d.rest !== 'number') { abgelaufen(); return false; }
        ende = Date.now() + d.rest * 1000;
        verlaengerbar = !!d.verlaengerbar;
        return true;
    }

    function json(antwort) { return antwort.json(); }

    function abfragen() {
        return fetch(K.ping + '?nur=1', { credentials: 'same-origin', cache: 'no-store' })
            .then(json).catch(function () { return null; });
    }

    function auffrischen() {
        var f = new FormData();
        f.append('csrf_token', K.csrf);
        letzterPing = Date.now();
        return fetch(K.ping, { method: 'POST', body: f, credentials: 'same-origin', cache: 'no-store' })
            .then(json).catch(function () { return null; });
    }

    function pruefen() {
        abfragen().then(function (d) {
            if (!uebernehmen(d)) { return; }
            if (ende - Date.now() > (K.warnen + 30) * 1000) { planen(); return; }
            zeigen();
        });
    }

    // Tippen und Klicken auf der Seite verlaengern im Hintergrund
    function aktiv() {
        if (offen || abgelaufenZustand || !verlaengerbar) { return; }
        if (Date.now() - letzterPing < 5 * 60 * 1000) { return; }
        auffrischen().then(function (d) { if (uebernehmen(d)) { planen(); } });
    }
    ['keydown', 'pointerdown', 'input'].forEach(function (art) {
        document.addEventListener(art, aktiv, { capture: true, passive: true });
    });

    function minuten() { return Math.max(1, Math.ceil((ende - Date.now()) / 60000)); }

    function anzeigen() {
        if (abgelaufenZustand) { return; }
        if (ende - Date.now() <= 0) { abgelaufen(); return; }
        var m = minuten();
        text.textContent = m === 1 ? (verlaengerbar ? K.t.warnung1 : K.t.hoechst1)
                                   : (verlaengerbar ? K.t.warnung : K.t.hoechst).replace('%d', String(m));
        knopfBleiben.hidden = !verlaengerbar;
        knopfAb.textContent = K.t.abmelden;
    }

    function zeigen() {
        if (!offen) { vorherFokus = document.activeElement; }
        offen = true;
        anzeigen();
        hg.hidden = false;
        (verlaengerbar ? knopfBleiben : knopfAb).focus();
        clearInterval(weckerAnzeige);
        weckerAnzeige = setInterval(anzeigen, 15000);
    }

    function schliessen() {
        offen = false;
        clearInterval(weckerAnzeige);
        hg.hidden = true;
        if (vorherFokus && vorherFokus.focus) { try { vorherFokus.focus(); } catch (e) {} }
    }

    function abgelaufen() {
        abgelaufenZustand = true;
        clearTimeout(weckerWarnung);
        clearInterval(weckerAnzeige);
        if (!offen) { vorherFokus = document.activeElement; }
        offen = true;
        text.textContent = K.t.abgelaufen;
        knopfBleiben.hidden = true;
        knopfAb.textContent = K.t.neu;
        hg.hidden = false;
        knopfAb.focus();
    }

    knopfBleiben.addEventListener('click', function () {
        auffrischen().then(function (d) {
            if (!uebernehmen(d)) { return; }
            schliessen();
            planen();
            status.textContent = '';
            setTimeout(function () { status.textContent = K.t.verlaengert; }, 50);
        });
    });
    knopfAb.addEventListener('click', function () {
        window.location.href = abgelaufenZustand ? K.login : K.logout;
    });

    // Tab bleibt im Dialog; Esc heisst "angemeldet bleiben" (wenn moeglich)
    hg.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            e.preventDefault();
            if (!abgelaufenZustand && verlaengerbar) { knopfBleiben.click(); }
            return;
        }
        if (e.key !== 'Tab') { return; }
        var ziele = [knopfAb, knopfBleiben].filter(function (k) { return !k.hidden; });
        var i = ziele.indexOf(document.activeElement);
        e.preventDefault();
        ziele[(i + (e.shiftKey ? -1 : 1) + ziele.length) % ziele.length].focus();
    });

    // Rechner im Ruhezustand: Wecker laufen dann nicht - beim Zurueckkommen pruefen
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && !abgelaufenZustand && !offen) {
            if (ende - Date.now() <= (K.warnen + 30) * 1000) { pruefen(); }
        }
    });

    planen();
})();
</script>
