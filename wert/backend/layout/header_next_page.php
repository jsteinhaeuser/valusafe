<?php
/**
 * Next Interface Header für Backend-Seiten (stats.php, gallery.php etc.)
 * Pfade relativ zu /backend/ — CSS: ../css/, Links: ../
 * CSS-Klassen identisch mit root/header_next_page.php
 */

// tn()-Helper (falls noch nicht definiert)
if (!function_exists('tn')) {
    function tn(string $key, string $fallback): string {
        $v = function_exists('t') ? t($key) : $key;
        return ($v === null || $v === false || $v === '' || $v === $key) ? $fallback : $v;
    }
}

// helpers.php laden — __DIR__ = backend/layout/, zwei Ebenen hoch = Root
if (!function_exists('esc') && file_exists(dirname(__DIR__, 2) . '/helpers.php')) {
    require_once dirname(__DIR__, 2) . '/helpers.php';
}
if (!function_exists('esc')) {
    function esc($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}

// Theme ermitteln
$_themeFile = '../css/navy.css';
foreach (['user_theme', 'theme'] as $_tk) {
    if (!empty($_SESSION[$_tk])) {
        $_allowedThemes = ['navy','cloud','sand','forest','ocean','midnight','mint','lavender','emerald','glass','cherry','sunset','dark'];
        if (in_array($_SESSION[$_tk], $_allowedThemes)) {
            $_themeFile = "../css/{$_SESSION[$_tk]}.css";
        }
        break;
    }
}
unset($_tk, $_allowedThemes);

// Theme in Session laden falls nötig
$_username = $_SESSION['username'] ?? '';
if (empty($_SESSION['theme']) && isset($db)) {
    try {
        $_themeRow = $db->selectOne("SELECT theme FROM users WHERE username = ?", [$_username]);
        $_SESSION['theme'] = (!empty($_themeRow['theme'])) ? $_themeRow['theme'] : 'navy';
        $_themeFile = "../css/{$_SESSION['theme']}.css";
    } catch (Exception $e) {
        $_SESSION['theme'] = 'navy';
    }
}
if (empty($_SESSION['theme'])) {
    $_SESSION['theme'] = 'navy';
}

$_appName   = defined('APP_NAME') ? APP_NAME : 'ValuSafe';
$_pageTitle = isset($pageTitle) ? $pageTitle : $_appName;
$_currentPage = basename($_SERVER['PHP_SELF']);
?>
<?php
// Update-Check (Fragment — zeigt Notice falls neue Version verfügbar)
if (file_exists(__DIR__ . '/../update_check.php')) {
    include __DIR__ . '/../update_check.php';
}
?>
<!DOCTYPE html>
<?php // lang = gewaehlte Sprache des Benutzers (WCAG 3.1.1; bis 4.3.33 immer die
      // Installationssprache APP_LANG - Bildschirmleser lasen Englisch mit deutscher Stimme).
      // Seit 4.9.9: Sprachen ohne backend/lang (fr, es ...) bekommen eine durchgehend
      // englische Verwaltung (backend/config.php), dann steht hier "en".
      $_vsSeitenSprache = $vsBackendSprache ?? (preg_match('/^[a-z]{2}$/', $_SESSION['lang'] ?? '') ? $_SESSION['lang'] : (defined('APP_LANG') ? APP_LANG : 'de')); ?>
<html lang="<?php echo htmlspecialchars($_vsSeitenSprache, ENT_QUOTES, 'UTF-8'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($_pageTitle); ?> — <?php echo htmlspecialchars($_appName); ?></title>
    <link rel="stylesheet" href="../css/tabler-icons.min.css">
    <link rel="stylesheet" href="../css/tokens.css">
    <link rel="stylesheet" href="../css/next.css">
    <link rel="stylesheet" href="<?php echo $_themeFile; ?>">
    <link rel="stylesheet" href="../css/wcag_global.css">
    <link rel="stylesheet" href="../css/backend.css">
    <link rel="icon" type="image/png" href="../favicon.png">
    
    <?php include __DIR__ . '/../../components/js_texte.php'; // JS-Texte in Benutzersprache (4.3.34) ?>
</head>
<body class="vs-next">
<?php // Sprunglink + Hauptbereich (WCAG 2.4.1, 1.3.1; 4.4). Seiten mit eigenem <main>
      // setzen vor dem Einbinden $vsEigenesMain - dann traegt der Inhaltsbereich
      // nur die Sprungmarke, keine zweite main-Rolle. ?>
<a class="vs-skip" href="#hauptinhalt"><?php echo htmlspecialchars(tn('nav_skip_content', 'Zum Inhalt springen'), ENT_QUOTES, 'UTF-8'); ?></a>

<!-- Icon Rail -->
<aside class="vs-rail" aria-label="<?php echo tn('nav_aria_main', 'Hauptnavigation'); ?>">
    <a href="../index.php" class="vs-rail-logo" aria-label="<?php echo tn('page_overview', 'Übersicht'); ?>" style="text-decoration:none">
        <i class="ti ti-shield-check" aria-hidden="true"></i>
    </a>
    <nav class="vs-rail-nav" aria-label="<?php echo tn('nav_aria_menu', 'Hauptmenü'); ?>">
        <a class="vs-rail-btn "
           href="../index.php" title="<?php echo tn('page_overview', 'Übersicht'); ?>">
            <i class="ti ti-layout-cards" aria-hidden="true"></i>
        </a>
        <a class="vs-rail-btn "
           href="../dashboard.php" title="<?php echo tn('nav_dashboard', 'Dashboard'); ?>">
            <i class="ti ti-chart-pie" aria-hidden="true"></i>
        </a>
        <a class="vs-rail-btn "
           href="../insurance.php" title="<?php echo tn('nav_insurance', 'Versicherungen'); ?>">
            <i class="ti ti-shield" aria-hidden="true"></i>
        </a>
        <?php if (function_exists('hasPermission') && hasPermission('claims_view') && function_exists('vsMigration014Da') && vsMigration014Da()): ?>
        <a class="vs-rail-btn" href="../schadenfall.php" title="<?php echo htmlspecialchars(tn('claims_title', 'Schadensfall'), ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars(tn('claims_title', 'Schadensfall'), ENT_QUOTES, 'UTF-8'); ?>">
            <i class="ti ti-alert-triangle" aria-hidden="true"></i>
        </a>
        <?php endif; ?>
        <a class="vs-rail-btn <?php echo $_currentPage === 'stats.php' ? 'vs-rail-on' : ''; ?>"<?php echo $_currentPage === 'stats.php' ? ' aria-current="page"' : ''; ?>
           href="stats.php" title="<?php echo tn('nav_stats', 'Statistiken'); ?>">
            <i class="ti ti-chart-bar" aria-hidden="true"></i>
        </a>
        <a class="vs-rail-btn <?php echo $_currentPage === 'gallery.php' ? 'vs-rail-on' : ''; ?>"<?php echo $_currentPage === 'gallery.php' ? ' aria-current="page"' : ''; ?>
           href="gallery.php" title="<?php echo tn('nav_gallery', 'Galerie'); ?>">
            <i class="ti ti-photo" aria-hidden="true"></i>
        </a>
    </nav>
    <div class="vs-rail-spacer"></div>
    <div class="vs-rail-foot">
        <?php if (function_exists('isSuperAdmin') && isSuperAdmin()): ?>
        <a class="vs-rail-btn <?php echo $_currentPage === 'superadmin.php' ? 'vs-rail-on' : ''; ?>"<?php echo $_currentPage === 'superadmin.php' ? ' aria-current="page"' : ''; ?>
           href="superadmin.php" title="SuperAdmin">
            <i class="ti ti-crown" aria-hidden="true"></i>
        </a>
        <?php endif; ?>
        <a class="vs-rail-btn <?php echo in_array($_currentPage, ['index.php','users.php','categories.php','locations.php','backup.php','restore.php','datenuebernahme.php','logs.php','system.php','permissions.php','update.php']) ? 'vs-rail-on' : ''; ?>"<?php echo in_array($_currentPage, ['index.php','users.php','categories.php','locations.php','backup.php','restore.php','datenuebernahme.php','logs.php','system.php','permissions.php','update.php']) ? ' aria-current="page"' : ''; ?>
           href="index.php" title="<?php echo tn('nav_admin', 'Admin'); ?>">
            <i class="ti ti-settings-2" aria-hidden="true"></i>
        </a>
        <a class="vs-rail-btn" href="#" onclick="openServiceModal();return false;"
           title="<?php echo htmlspecialchars(tn('nav_help', 'Hilfe & Informationen'), ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars(tn('nav_help', 'Hilfe & Informationen'), ENT_QUOTES, 'UTF-8'); ?>">
            <i class="ti ti-info-circle" aria-hidden="true"></i>
        </a>
        <a class="vs-rail-btn <?php echo $_currentPage === 'settings.php' ? 'vs-rail-on' : ''; ?>"<?php echo $_currentPage === 'settings.php' ? ' aria-current="page"' : ''; ?>
           href="../settings.php" title="<?php echo tn('nav_settings', 'Einstellungen'); ?>">
            <i class="ti ti-settings" aria-hidden="true"></i>
        </a>
        <a class="vs-rail-btn" href="../logout.php" title="<?php echo tn('nav_logout', 'Abmelden'); ?> (<?php echo htmlspecialchars($_username); ?>)">
            <i class="ti ti-logout" aria-hidden="true"></i>
        </a>
    </div>
</aside>

<!-- Haupt-Bereich -->
<div class="vs-main">
    <!-- Top Strip -->
    <div class="vs-topstrip">
        <a href="../index.php" class="vs-topstrip-back" aria-label="<?php echo htmlspecialchars(tn('btn_back', 'Zurück'), ENT_QUOTES, 'UTF-8'); ?>" style="color:var(--vs-muted,#64748b);text-decoration:none;display:flex;align-items:center;gap:6px;font-size:13px;">
            <i class="ti ti-arrow-left" aria-hidden="true"></i>
        </a>
        <?php // Seitentitel als h1 (WCAG 1.3.1/2.4.6, Schritt 3): jede Verwaltungsseite
              // hat damit genau eine Hauptueberschrift. Seiten mit eigener h1 setzen
              // vor dem Einbinden $vsSeiteHatH1 = true - dann bleibt es ein span. ?>
        <?php if (empty($vsSeiteHatH1)): ?>
        <h1 class="vs-context vs-context-h1"><?php echo htmlspecialchars($_pageTitle); ?></h1>
        <?php else: ?>
        <span class="vs-context"><?php echo htmlspecialchars($_pageTitle); ?></span>
        <?php endif; ?>
        <div class="vs-strip-right">
            <?php if (function_exists('canEdit') && canEdit()): ?>
            <a href="../add.php" class="vs-add-btn">
                <i class="ti ti-plus" aria-hidden="true"></i>
                <?php echo tn('nav_add', 'Hinzufügen'); ?>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Workspace -->
    <div class="vs-workspace">
        <?php // Die meisten Verwaltungsseiten haben ein eigenes <main class="backend-main">;
              // Seiten ohne setzen $vsEigenesMain = false vor dem Einbinden. ?>
        <?php // Seiten nur fuer den Betreiber (SuperAdmin, Health-Check) bleiben deutsch:
              // $vsInhaltSprache = 'de' (WCAG 3.1.2, 4.9.9). $_vsSeitenSprache steht oben am html.
              $_vsTextSprache = $vsInhaltSprache ?? $_vsSeitenSprache;
              $_vsInhaltLang = ($_vsTextSprache !== $_vsSeitenSprache) ? ' lang="' . htmlspecialchars($_vsTextSprache, ENT_QUOTES, 'UTF-8') . '"' : ''; ?>
        <div class="vs-page-content" id="hauptinhalt" tabindex="-1"<?php echo $_vsInhaltLang; ?><?php echo (isset($vsEigenesMain) && !$vsEigenesMain) ? ' role="main"' : ''; ?>>
        <?php
        // Hinweis auf eine neue ValuSafe-Version (4.7, backend/update.php). Liest
        // nur den Zwischenspeicher der letzten Abfrage - gefragt wird auf der
        // Verwaltungsuebersicht und der Update-Seite, nicht bei jedem Aufruf.
        if ($_currentPage !== 'update.php' && function_exists('darfSuperAdminAktionen') && darfSuperAdminAktionen()
            && defined('BACKUP_DIR') && is_file(dirname(__DIR__, 2) . '/update_helpers.php')) {
            require_once dirname(__DIR__, 2) . '/update_helpers.php';
            $_updStand = vsUpdStand(rtrim((string)BACKUP_DIR, '/') . '/update/', false, true);
            $_updInst  = vsUpdInstalliert(dirname(__DIR__, 2));
            if (vsUpdNeuer($_updStand, $_updInst)): ?>
        <div class="vs-update-hinweis" role="status" style="display:flex; align-items:center; gap:12px; flex-wrap:wrap; margin:0 0 16px; padding:12px 16px; border-radius:12px; background:var(--vs-accent-light, var(--vs-surface)); border:1px solid var(--vs-accent); font-size:14px;">
            <i class="ti ti-sparkles" aria-hidden="true"></i>
            <span><?php echo htmlspecialchars(sprintf(t('upd_banner'), $_updInst, $_updStand['info']['version']), ENT_QUOTES, 'UTF-8'); ?></span>
            <a href="update.php" class="vs-btn vs-btn-primary vs-btn-sm"><?php echo htmlspecialchars(t('upd_banner_link'), ENT_QUOTES, 'UTF-8'); ?></a>
        </div>
        <?php endif;
            unset($_updStand, $_updInst);
        } ?>
