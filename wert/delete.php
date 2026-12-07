<?php
// delete.php - KORRIGIERTE VERSION
// WICHTIG: Keine Ausgabe vor session_start()!

require_once 'db.php';
require_once 'helpers.php';
require_once __DIR__ . '/helpers_loeschen.php';
requireLogin();
if (!function_exists('canDelete') || !canDelete()) {
    if (function_exists('redirectWithMessage')) {
        redirectWithMessage('index.php', t('del_not_allowed'), 'error');
    }
    header('Location: index.php');
    exit;
}

$id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);

if (!$id) {
    header('Location: index.php');
    exit;
}

// CSRF-Schutz: Bei GET-Requests Bestätigungsseite anzeigen
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    try {
        $item = $db->selectOne("SELECT * FROM wertsachen WHERE id = ?", [$id]);
        
        if (!$item || !darfGegenstand($item)) {
            header('Location: index.php');
            exit;
        }
        
        define('PAGE_TITLE', t('confirm_delete_item') . ' - ' . t('app_title'));
        include 'header_next_page.php';
        ?>
        
        <h2><?php echo t('confirm_delete_item'); ?></h2>
        
        <div class="error-message" role="alert">
            <p><strong><?php echo t('confirm_delete'); ?></strong></p>
            <p><strong><?php echo t('field_name'); ?>:</strong> <?php echo htmlspecialchars($item['name']); ?></p>
        </div>
        
        <?php if ($item['bild'] && file_exists(UPLOAD_DIR . $item['bild'])): ?>
            <div class="current-image" style="margin: 20px 0;">
                <img src="upload/<?php echo htmlspecialchars($item['bild']); ?>" alt="<?php echo htmlspecialchars(t('col_bild')); ?>" style="max-width: 200px; height: auto;">
            </div>
        <?php endif; ?>
        
        <form method="POST" action="" style="margin-top: 20px;">
            <?php echo Security::getCSRFInput(); ?>
            <input type="hidden" name="confirm_delete" value="1">
            <button type="submit" class="btn btn-danger">✓ <?php echo t('btn_confirm'); ?></button>
            <a href="index.php" class="btn">✗ <?php echo t('btn_cancel'); ?></a>
        </form>
        
        <?php
        include 'footer_next.php';
        exit;
    } catch (PDOException $e) {
        Security::logSecurityEvent('item_load_error', [
            'id' => $id,
            'error' => $e->getMessage()
        ]);
        header('Location: index.php');
        exit;
    }
}

// POST-Request: Löschen durchführen
// Direkter CSRF-Check (robuster als validateRequest())
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_post    = $_POST['csrf_token'] ?? '';
    $csrf_session = $_SESSION[CSRF_TOKEN_NAME] ?? '';
    if (empty($csrf_post) || empty($csrf_session) || !hash_equals($csrf_session, $csrf_post)) {
        http_response_code(403);
        die(htmlspecialchars(t('pwreset_csrf')) . ' <a href="index.php">' . htmlspecialchars(t('btn_back')) . '</a>');
    }
}

if (!isset($_POST['confirm_delete'])) {
    header('Location: index.php');
    exit;
}

try {
    $item = $db->selectOne("SELECT * FROM wertsachen WHERE id = ?", [$id]);
    
    if ($item && darfGegenstand($item)) {
        // Loeschen seit 4.6 in helpers_loeschen.php (tests/LoeschenTest.php)
        vsGegenstandLoeschen($db, $item, $id);
    } elseif (!$item) {
        // Item existiert nicht mehr - trotzdem loggen
        logActivity('deleted', 'wertsachen', $id, 'Unbekannter Gegenstand (ID: ' . $id . ')', ['id' => $id], null);
    }
} catch (PDOException $e) {
    Security::logSecurityEvent('item_delete_error', [
        'id' => $id,
        'error' => $e->getMessage()
    ]);
}

header('Location: index.php');
exit;
?>
