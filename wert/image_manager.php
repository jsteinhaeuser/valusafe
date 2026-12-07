<?php
/**
 * image_manager.php - AJAX Handler für Multi-Image Management
 * Aktionen: upload, delete, set_primary, reorder, get_images, replace (4.4.1)
 */
require_once 'db.php';
require_once 'helpers.php';
require_once 'helpers_images.php';
requireLogin();

// UPLOAD_URL berechnen wenn nicht definiert
if (!defined('UPLOAD_URL')) {
    define('UPLOAD_URL', 'upload/');
}

header('Content-Type: application/json');
// Kein Caching für AJAX-Antworten — wichtig für Firefox
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Anfrage groesser als post_max_size: PHP hat $_POST und $_FILES verworfen,
// es fehlt also auch das CSRF-Token. Klare Meldung statt CSRF-Fehler (4.9.3, aus Valu-Basic 2.9.2).
if (vbPostZuGross()) {
    http_response_code(413);
    echo json_encode(['success' => false, 'error' => vbPostZuGrossMeldung(), 'errors' => [vbPostZuGrossMeldung()]]);
    exit;
}

// CSRF für AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!Security::validateCSRFToken($token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => t('error_csrf_invalid')]);
        exit;
    }
}

$action = $_REQUEST['action'] ?? '';
$itemId = filter_var($_REQUEST['item_id'] ?? 0, FILTER_VALIDATE_INT);

if (!$itemId) {
    echo json_encode(['success' => false, 'error' => t('error_invalid_id')]);
    exit;
}

// Prüfe ob Item existiert und User Zugriff hat
$item = $db->selectOne("SELECT id, name, erstellt_von FROM wertsachen WHERE id = ?", [$itemId]);
// Fremder Gegenstand bei "nur eigene": wie nicht vorhanden.
if (!$item || !darfGegenstand($item)) {
    echo json_encode(['success' => false, 'error' => vsUebersetzt('error_item_not_found', 'Eintrag nicht gefunden')]);
    exit;
}

// Rechte je Aktion (bis 4.3.32 nur requireLogin: ein Leser konnte per
// Anfrage Bilder hochladen und loeschen).
$rechtJeAktion = [
    'get_images'  => 'media_view',
    'upload'      => 'media_upload',
    'delete'      => 'media_delete',
    'set_primary' => 'items_edit',
    'reorder'     => 'items_edit',
    // Zuschneiden ersetzt die Datei: braucht Hochladen UND Loeschen
    'replace'     => 'media_upload',
];
if ((isset($rechtJeAktion[$action]) && !hasPermission($rechtJeAktion[$action]))
    || ($action === 'replace' && !hasPermission('media_delete'))) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => t('user_no_permission')]);
    exit;
}

// Ein Fangnetz fuer den ganzen Verteiler: seit 4.3.18 werfen $db->execute()
// und $db->insert() weiter. Ohne dieses catch antwortete die Endstelle im
// Fehlerfall mit einer PHP-Fehlerseite statt mit JSON, und das JavaScript
// bekaeme unlesbaren Text. Die drei Stellen, an denen hier wertsachen.bild
// nachgezogen wird, sind der eigentliche Anlass: sie liefen bis 4.3.17 ins
// Leere, ohne dass es jemand erfuhr.
try {
switch ($action) {
    
    // =============================================
    // GET: Alle Bilder eines Items
    // =============================================
    case 'get_images':
        $images = getItemImages($itemId);
        $result = [];
        
        foreach ($images as $img) {
            $url = UPLOAD_URL . $img['filename'];
            $exists = file_exists(UPLOAD_DIR . $img['filename']);
            $result[] = [
                'id'         => $img['id'],
                'filename'   => $img['filename'],
                'url'        => $exists ? $url : '',
                'is_primary' => (bool)$img['is_primary'],
                'sort_order' => $img['sort_order'],
            ];
        }
        
        echo json_encode(['success' => true, 'images' => $result]);
        break;
    
    // =============================================
    // POST: Neue Bilder hochladen
    // =============================================
    case 'upload':
        if (empty($_FILES['images'])) {
            echo json_encode(['success' => false, 'error' => vsUebersetzt('img_err_no_file', 'Keine Datei ausgewählt')]);
            exit;
        }
        
        $maxImages = 10;
        $currentCount = countItemImages($itemId);
        
        if ($currentCount >= $maxImages) {
            echo json_encode([
                'success' => false,
                'error' => vsUebersetzt('img_err_max', 'Maximum von %d Bildern erreicht', (int)$maxImages)
            ]);
            exit;
        }
        
        $files = $_FILES['images'];
        $uploaded = [];
        $errors = [];
        
        // Normalisiere Files Array (single oder multiple). Bis 4.9.2 wurden
        // Dateien mit Fehlercode stillschweigend uebergangen (Ergebnis: success
        // false ohne Meldung), jetzt gibt es je Datei eine Fehlermeldung.
        $roh = [];
        if (is_array($files['tmp_name'])) {
            for ($i = 0; $i < count($files['tmp_name']); $i++) {
                $roh[] = [
                    'tmp_name' => $files['tmp_name'][$i],
                    'name'     => $files['name'][$i],
                    'size'     => $files['size'][$i],
                    'error'    => $files['error'][$i],
                ];
            }
        } else {
            $roh[] = $files;
        }
        $fileList = [];
        foreach ($roh as $file) {
            $code = (int)$file['error'];
            if ($code === UPLOAD_ERR_OK) {
                $fileList[] = $file;
            } elseif ($code !== UPLOAD_ERR_NO_FILE) {
                $errors[] = vbUploadFehlerText($code, (string)$file['name']);
            }
        }
        
        foreach ($fileList as $file) {
            // Limit prüfen
            if (($currentCount + count($uploaded)) >= $maxImages) {
                $errors[] = "Maximum von $maxImages Bildern erreicht";
                break;
            }
            
            $result = uploadSingleImage($file['tmp_name'], $file['name'], $file['size']);
            
            if ($result['success']) {
                $imageId = addItemImage($itemId, $result['filename']);
                
                if ($imageId) {
                    $uploaded[] = [
                        'id'         => $imageId,
                        'filename'   => $result['filename'],
                        'url'        => UPLOAD_URL . $result['filename'],
                        'is_primary' => ($currentCount + count($uploaded) === 0),
                        'sort_order' => $currentCount + count($uploaded),
                    ];
                    
                    // Sync: Wenn erstes Bild, auch wertsachen.bild updaten
                    if ($currentCount === 0 && count($uploaded) === 1) {
                        $db->execute(
                            "UPDATE wertsachen SET bild = ? WHERE id = ?",
                            [$result['filename'], $itemId]
                        );
                    }
                } else {
                    $errors[] = vsUebersetzt('img_err_save', 'Fehler beim Speichern: %s', basename((string)$file['name']));
                    unlink(UPLOAD_DIR . $result['filename']);
                }
            } else {
                $errors[] = $result['error'];
            }
        }
        
        if (!$uploaded && !$errors) {
            $errors[] = t('upload_err_unknown');
        }

        echo json_encode([
            'success'  => count($uploaded) > 0,
            'uploaded' => $uploaded,
            'errors'   => $errors,
            'total'    => $currentCount + count($uploaded),
        ]);
        break;
    
    // =============================================
    // POST: Bild ersetzen (Zuschnitt aus js/bild_zuschnitt.js, 4.4.1)
    // Gleiche Pruefung wie beim Hochladen (uploadSingleImage: Groesse, MIME,
    // Neuaufbau als JPG). Der Eintrag behaelt id, Reihenfolge und Hauptbild-
    // Markierung, nur der Dateiname wechselt; die alte Datei wird erst nach
    // erfolgreichem Umschreiben geloescht.
    // =============================================
    case 'replace':
        $imageId = filter_var($_POST['image_id'] ?? 0, FILTER_VALIDATE_INT);
        if (!$imageId) {
            echo json_encode(['success' => false, 'error' => t('error_invalid_id')]);
            exit;
        }
        $image = $db->selectOne(
            "SELECT * FROM item_images WHERE id = ? AND item_id = ?",
            [$imageId, $itemId]
        );
        if (!$image) {
            echo json_encode(['success' => false, 'error' => vsUebersetzt('img_err_not_found', 'Bild nicht gefunden')]);
            exit;
        }
        $file = $_FILES['image'] ?? null;
        if ($file && !is_array($file['tmp_name'])
            && !in_array((int)$file['error'], [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], true)) {
            // z. B. Zuschnitt groesser als upload_max_filesize (4.9.3)
            echo json_encode(['success' => false, 'error' => vbUploadFehlerText((int)$file['error'], (string)$file['name'])]);
            exit;
        }
        if (!$file || is_array($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'error' => vsUebersetzt('img_err_no_file', 'Keine Datei ausgewählt')]);
            exit;
        }

        $result = uploadSingleImage($file['tmp_name'], 'zuschnitt.jpg', $file['size']);
        if (!$result['success']) {
            echo json_encode(['success' => false, 'error' => $result['error']]);
            exit;
        }

        try {
            $db->execute(
                "UPDATE item_images SET filename = ? WHERE id = ? AND item_id = ?",
                [$result['filename'], $imageId, $itemId]
            );
            if (!empty($image['is_primary'])) {
                $db->execute(
                    "UPDATE wertsachen SET bild = ? WHERE id = ?",
                    [$result['filename'], $itemId]
                );
            }
        } catch (Throwable $e) {
            // Neue Datei wieder weg, die alte bleibt gueltig
            @unlink(UPLOAD_DIR . $result['filename']);
            throw $e;
        }

        $alt = UPLOAD_DIR . basename($image['filename']);
        if ($image['filename'] !== '' && is_file($alt)) {
            @unlink($alt);
        }

        $imageList = [];
        foreach (getItemImages($itemId) as $img) {
            $exists = file_exists(UPLOAD_DIR . $img['filename']);
            $imageList[] = [
                'id'         => $img['id'],
                'filename'   => $img['filename'],
                'url'        => $exists ? UPLOAD_URL . $img['filename'] : '',
                'is_primary' => (bool)$img['is_primary'],
                'sort_order' => $img['sort_order'],
            ];
        }
        echo json_encode(['success' => true, 'images' => $imageList]);
        break;

    // =============================================
    // POST: Bild löschen
    // =============================================
    case 'delete':
        $imageId = filter_var($_POST['image_id'] ?? 0, FILTER_VALIDATE_INT);
        
        if (!$imageId) {
            echo json_encode(['success' => false, 'error' => t('error_invalid_id')]);
            exit;
        }
        
        // Prüfe ob Bild zu diesem Item gehört
        $image = $db->selectOne(
            "SELECT * FROM item_images WHERE id = ? AND item_id = ?",
            [$imageId, $itemId]
        );
        
        if (!$image) {
            echo json_encode(['success' => false, 'error' => vsUebersetzt('img_err_not_found', 'Bild nicht gefunden')]);
            exit;
        }
        
        $wasPrimary = $image['is_primary'];
        $success = deleteItemImage($imageId);
        
        if ($success) {
            // Sync: wertsachen.bild updaten
            $newPrimary = getPrimaryImage($itemId);
            $db->execute(
                "UPDATE wertsachen SET bild = ? WHERE id = ?",
                [$newPrimary ? $newPrimary['filename'] : null, $itemId]
            );

            // Aktualisierte Bildliste direkt zurückgeben
            // → JS braucht keinen zweiten Request, kein Cache-Problem
            $updatedImages = getItemImages($itemId);
            $imageList = [];
            foreach ($updatedImages as $img) {
                $url    = UPLOAD_URL . $img['filename'];
                $exists = file_exists(UPLOAD_DIR . $img['filename']);
                $imageList[] = [
                    'id'         => $img['id'],
                    'filename'   => $img['filename'],
                    'url'        => $exists ? $url : '',
                    'is_primary' => (bool)$img['is_primary'],
                    'sort_order' => $img['sort_order'],
                ];
            }

            echo json_encode([
                'success'     => true,
                'new_primary' => $newPrimary ? $newPrimary['id'] : null,
                'images'      => $imageList,
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => t('error_delete_failed')]);
        }
        break;
    
    // =============================================
    // POST: Primärbild setzen
    // =============================================
    case 'set_primary':
        $imageId = filter_var($_POST['image_id'] ?? 0, FILTER_VALIDATE_INT);
        
        if (!$imageId) {
            echo json_encode(['success' => false, 'error' => t('error_invalid_id')]);
            exit;
        }
        
        // Prüfe ob Bild zu diesem Item gehört
        $image = $db->selectOne(
            "SELECT * FROM item_images WHERE id = ? AND item_id = ?",
            [$imageId, $itemId]
        );
        
        if (!$image) {
            echo json_encode(['success' => false, 'error' => vsUebersetzt('img_err_not_found', 'Bild nicht gefunden')]);
            exit;
        }
        
        $success = setPrimaryImage($imageId);
        
        if ($success) {
            // Sync: wertsachen.bild updaten
            $db->execute(
                "UPDATE wertsachen SET bild = ? WHERE id = ?",
                [$image['filename'], $itemId]
            );
            
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => vsUebersetzt('img_err_set_primary', 'Hauptbild konnte nicht gesetzt werden')]);
        }
        break;
    
    // =============================================
    // POST: Reihenfolge ändern
    // =============================================
    case 'reorder':
        $imageIds = $_POST['image_ids'] ?? [];
        
        if (empty($imageIds) || !is_array($imageIds)) {
            echo json_encode(['success' => false, 'error' => t('error_no_ids')]);
            exit;
        }
        
        $imageIds = array_map('intval', $imageIds);
        $success = reorderItemImages($itemId, $imageIds);
        
        echo json_encode(['success' => $success]);
        break;
    
    default:
        echo json_encode(['success' => false, 'error' => 'Unbekannte Aktion']);
}
} catch (PDOException $e) {
    error_log('image_manager (' . $action . '): ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => t('error_generic')]);
}
