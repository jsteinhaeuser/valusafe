// axe_pruefen.mjs - Barrierefreiheit im Docker-Workflow (seit 4.9.9)
//
// Meldet sich am laufenden Container an, oeffnet die Seiten und laesst
// axe-core mit den Regeln fuer WCAG 2.0/2.1/2.2 A und AA laufen. Bei 320 px
// zusaetzlich: Die Seite darf nicht waagerecht scrollen (1.4.10).
// Liest nur; abgeschickt wird allein das Anmeldeformular.
//
// Aufruf (vom Workflow, einmal je Theme/Sprache):
//   node axe_pruefen.mjs --theme navy --sprache de --seiten alle --breiten 1280,320
// Umgebung: VS_URL (Standard http://localhost:8080), VS_USER, VS_PASS,
//           VS_ERGEBNIS (JSON-Datei, an die jeder Lauf anhaengt).
// Rueckgabe: 0 ohne Befund, 1 bei Befunden oder Ladefehlern.
//
// Das Theme stellt der Workflow vorher in der Datenbank um; der Verwaltungs-
// bereich liest es beim Anmelden in die Sitzung, deshalb meldet sich jeder
// Lauf neu an.

import { chromium } from 'playwright';
import { createRequire } from 'node:module';
import fs from 'node:fs';

const require = createRequire(import.meta.url);
const AXE = fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');

const arg = (name, standard) => {
  const i = process.argv.indexOf('--' + name);
  return i > -1 ? process.argv[i + 1] : standard;
};
const THEME   = arg('theme', 'navy');
const SPRACHE = arg('sprache', 'de');
const AUSWAHL = arg('seiten', 'kern');
const BREITEN = arg('breiten', '1280').split(',').map(Number);
const BASIS   = (process.env.VS_URL || 'http://localhost:8080').replace(/\/$/, '');
const USER    = process.env.VS_USER || 'admin';
const PASS    = process.env.VS_PASS || '';
const ERGEBNIS = process.env.VS_ERGEBNIS || 'axe-ergebnis.json';

const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

// Ohne Anmeldung
const OEFFENTLICH = ['/login.php', '/forgot_password.php'];

// Kern: in allen Themes und Sprachen
const KERN = [
  '/index.php', '/dashboard.php', '/add.php', '/edit.php?id=1', '/settings.php',
  '/insurance.php', '/schadenfall.php', '/qr_generator.php', '/activity_log.php',
  '/backend/index.php', '/backend/stats.php', '/backend/backup.php', '/backend/permissions.php',
];

// Alle: einmal in Navy (Desktop und 320 px)
const ALLE = [
  ...KERN,
  '/quick_add.php', '/2fa_setup.php', '/manage_documents.php?id=1',
  '/impressum.php', '/datenschutz.php', '/changelog_public.php',
  '/backend/users.php', '/backend/locations.php', '/backend/categories.php',
  '/backend/insurance.php', '/backend/system.php', '/backend/gallery.php',
  '/backend/logs.php', '/backend/logs_extended.php', '/backend/public_settings.php',
  '/backend/update.php', '/backend/login_security.php', '/backend/restore.php',
  '/backend/activity_log.php', '/backend/health_check.php',
];

const SEITEN = AUSWAHL === 'alle' ? ALLE : KERN;

// --zusammenfassung: Markdown-Tabelle der Befunde aus VS_ERGEBNIS ausgeben
// (fuer $GITHUB_STEP_SUMMARY), ohne Browser.
if (process.argv.includes('--zusammenfassung')) {
  const daten = fs.existsSync(ERGEBNIS) ? JSON.parse(fs.readFileSync(ERGEBNIS, 'utf8')) : [];
  const mit = daten.filter((z) => z.befunde.length);
  console.log(`### Barrierefreiheit (axe-core, WCAG 2.2 AA)\n\n${daten.length} Seitenaufrufe, ${mit.length} mit Befund.\n`);
  if (mit.length) {
    console.log('| Theme | Sprache | Breite | Seite | Befund |\n|---|---|---|---|---|');
    for (const z of mit) {
      // Erst Backslash, dann | maskieren - sonst wird aus \| im Befund ein
      // Spaltenende (CodeQL js/incomplete-sanitization, 08.12.2026)
      const b = z.befunde.map((x) => `${x.regel} (${x.stellen}): ${x.beispiel}`.replace(/\\/g, '\\\\').replace(/\|/g, '\\|')).join('<br>');
      console.log(`| ${z.theme} | ${z.sprache} | ${z.breite} | ${z.seite} | ${b} |`);
    }
  }
  process.exit(0);
}

async function pruefeSeite(page, pfad, breite) {
  const befunde = [];
  const antwort = await page.goto(BASIS + pfad, { waitUntil: 'networkidle' });
  const status = antwort ? antwort.status() : 0;
  if (status !== 200) {
    befunde.push({ regel: 'http-status', stellen: 1, beispiel: `Status ${status}` });
    return befunde;
  }
  // Abgemeldet? Dann waere jede weitere Seite die Anmeldeseite.
  if (!pfad.startsWith('/login') && !pfad.startsWith('/forgot') && new URL(page.url()).pathname === '/login.php') {
    befunde.push({ regel: 'abgemeldet', stellen: 1, beispiel: 'Weiterleitung zur Anmeldung' });
    return befunde;
  }
  await page.addScriptTag({ content: AXE });
  const ergebnis = await page.evaluate(
    (tags) => window.axe.run(document, { runOnly: { type: 'tag', values: tags } }),
    TAGS,
  );
  for (const v of ergebnis.violations) {
    const k = v.nodes[0];
    const d = k.any[0] && k.any[0].data;
    befunde.push({
      regel: v.id,
      stellen: v.nodes.length,
      beispiel: k.target.join(' ').slice(0, 80)
        + (d && d.contrastRatio ? ` (${d.fgColor} auf ${d.bgColor}, ${d.contrastRatio}:1)` : ''),
    });
  }
  if (breite <= 320) {
    const sw = await page.evaluate(() => document.documentElement.scrollWidth);
    if (sw > breite + 1) befunde.push({ regel: 'reflow-1.4.10', stellen: 1, beispiel: `Seite ${sw} px breit` });
  }
  return befunde;
}

const browser = await chromium.launch();
// bypassCSP: axe wird als Skript in die Seite gelegt, die CSP erlaubt nur
// eigene Skripte. Fester User-Agent fuer alle Breiten: ValuSafe bindet die
// Sitzung daran.
const context = await browser.newContext({ bypassCSP: true, viewport: { width: BREITEN[0], height: 800 } });
const page = await context.newPage();

const zeilen = [];
let fehler = 0;
const merke = (pfad, breite, befunde) => {
  zeilen.push({ theme: THEME, sprache: SPRACHE, breite, seite: pfad, befunde });
  if (befunde.length) fehler++;
  const text = befunde.length ? befunde.map((b) => `${b.regel} ${b.stellen}x ${b.beispiel}`).join(' | ') : 'ok';
  console.log(`${THEME}/${SPRACHE}/${breite}px ${pfad}: ${text}`);
};

try {
  // Seiten ohne Anmeldung: nur im grossen Lauf, das Theme gilt dort nicht
  if (AUSWAHL === 'alle') {
    for (const breite of BREITEN) {
      await page.setViewportSize({ width: breite, height: breite <= 320 ? 700 : 800 });
      for (const pfad of OEFFENTLICH) merke(pfad, breite, await pruefeSeite(page, pfad, breite));
    }
    await page.setViewportSize({ width: BREITEN[0], height: 800 });
  }

  await page.goto(BASIS + '/login.php');
  await page.fill('#username', USER);
  await page.fill('#password', PASS);
  await Promise.all([page.waitForNavigation(), page.click('button.btn-login')]);
  if (new URL(page.url()).pathname === '/login.php') throw new Error('Anmeldung fehlgeschlagen');
  if (SPRACHE !== 'de') await page.goto(`${BASIS}/change_language.php?lang=${SPRACHE}`);
  // Uebersicht einmal oeffnen: liest das Theme frisch aus der Datenbank
  await page.goto(BASIS + '/index.php');

  for (const breite of BREITEN) {
    await page.setViewportSize({ width: breite, height: breite <= 320 ? 700 : 800 });
    for (const pfad of SEITEN) merke(pfad, breite, await pruefeSeite(page, pfad, breite));
  }
} catch (e) {
  console.error('Abbruch: ' + e.message);
  fehler++;
  zeilen.push({ theme: THEME, sprache: SPRACHE, breite: 0, seite: '-', befunde: [{ regel: 'abbruch', stellen: 1, beispiel: e.message }] });
} finally {
  await browser.close();
}

const alt = fs.existsSync(ERGEBNIS) ? JSON.parse(fs.readFileSync(ERGEBNIS, 'utf8')) : [];
fs.writeFileSync(ERGEBNIS, JSON.stringify([...alt, ...zeilen], null, 2));
console.log(`${zeilen.length} Seitenaufrufe, ${fehler} mit Befund`);
process.exit(fehler ? 1 : 0);
