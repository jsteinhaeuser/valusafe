<?php
// helpers.php

// Zeitwert-Regel (vsZeitwert, vsZeitwertSql) seit 4.6 in eigener Datei,
// damit auch backend/ sie einbinden kann.
require_once __DIR__ . '/helpers_werte.php';

/**
 * NULL-safe htmlspecialchars für PHP 8.4+
 * Verhindert Deprecated Warnings wenn NULL übergeben wird
 */
if (!function_exists('esc')) {
    function esc($value, $default = '') {
        if ($value === null || $value === '') {
            return htmlspecialchars($default, ENT_QUOTES, 'UTF-8');
        }
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Bringt Text in Unicode-Form NFC (seit 4.9 / Valu-Basic 2.7).
 * Buecher-APIs und das iPhone liefern Umlaute teils zerlegt (NFD:
 * "u" + Trema U+0308); gespeichert sah das wie "fu r" aus und Suche/Sortierung
 * fanden "fuer" nicht. Arrays werden rekursiv behandelt, andere Typen
 * bleiben unveraendert. Ohne intl-Erweiterung (Valu-Basic-Stick unter
 * Windows) setzt eine Tabelle die lateinischen Buchstaben mit Akzent
 * (U+00C0 bis U+017F) zusammen.
 */
if (!function_exists('vsNfc')) {
    function vsNfc($wert) {
        if (is_array($wert)) {
            return array_map('vsNfc', $wert);
        }
        if (!is_string($wert) || $wert === '' || preg_match('/[\x{0300}-\x{036F}]/u', $wert) !== 1) {
            return $wert;   // kein kombinierendes Zeichen (oder kein gueltiges UTF-8): nichts zu tun
        }
        if (class_exists('Normalizer')) {
            $nfc = Normalizer::normalize($wert, Normalizer::FORM_C);
            return $nfc === false ? $wert : $nfc;
        }
        static $tabelle = null;
        if ($tabelle === null) {
            $tabelle = [];
            $gruppen = [
                0x0300 => ['AEIOUaeiou', 'ÀÈÌÒÙàèìòù'],
                0x0301 => ['AEIOUYaeiouyCcLlNnRrSsZz', 'ÁÉÍÓÚÝáéíóúýĆćĹĺŃńŔŕŚśŹź'],
                0x0302 => ['AEIOUaeiouCcGgHhJjSsWwYy', 'ÂÊÎÔÛâêîôûĈĉĜĝĤĥĴĵŜŝŴŵŶŷ'],
                0x0303 => ['ANOanoIiUu', 'ÃÑÕãñõĨĩŨũ'],
                0x0304 => ['AaEeIiOoUu', 'ĀāĒēĪīŌōŪū'],
                0x0306 => ['AaEeGgIiOoUu', 'ĂăĔĕĞğĬĭŎŏŬŭ'],
                0x0307 => ['CcEeGgIZz', 'ĊċĖėĠġİŻż'],
                0x0308 => ['AEIOUaeiouyY', 'ÄËÏÖÜäëïöüÿŸ'],
                0x030A => ['AaUu', 'ÅåŮů'],
                0x030B => ['OoUu', 'ŐőŰű'],
                0x030C => ['CcDdEeLlNnRrSsTtZz', 'ČčĎďĚěĽľŇňŘřŠšŤťŽž'],
                0x0327 => ['CcGgKkLlNnRrSsTt', 'ÇçĢģĶķĻļŅņŖŗŞşŢţ'],
                0x0328 => ['AaEeIiUu', 'ĄąĘęĮįŲų'],
            ];
            foreach ($gruppen as $zeichen => [$basis, $fertig]) {
                $akzent = mb_chr($zeichen, 'UTF-8');
                $fertig = mb_str_split($fertig, 1, 'UTF-8');
                foreach (str_split($basis) as $i => $b) {
                    $tabelle[$b . $akzent] = $fertig[$i];
                }
            }
        }
        return strtr($wert, $tabelle);
    }
}

/**
 * Validiert Theme-Namen (XSS & Path Traversal Prevention)
 */
if (!function_exists('sanitizeTheme')) {
    function sanitizeTheme($theme) {
        // Whitelist erlaubter Themes
        $allowedThemes = ['cloud', 'ocean', 'forest', 'sunset', 'midnight', 'cherry', 'lavender', 'mint', 'sand', 'glass', 'navy', 'emerald'];
    
        // Default wenn nicht in Whitelist oder leer
        if (empty($theme) || !in_array($theme, $allowedThemes, true)) {
            return 'cloud';
        }
    
        return $theme;
    }
}

/**
 * Zeigt Erfolgsmeldung an
 */
if (!function_exists('showSuccessMessage')) {
    function showSuccessMessage($message) {
        return '<div class="success-message" role="status">' . htmlspecialchars($message) . '</div>';
    }
}

/**
 * Zeigt Fehlermeldung an
 */
if (!function_exists('showErrorMessage')) {
    function showErrorMessage($message) {
        return '<div class="error-message" role="alert">' . htmlspecialchars($message) . '</div>';
    }
}

/**
 * Zeigt mehrere Fehlermeldungen an
 */
if (!function_exists('showErrorMessages')) {
    function showErrorMessages($errors) {
        if (empty($errors)) return '';
    
        // Angesagt (role="alert") und mit Fokus, damit Tastatur- und
        // Screenreader-Nutzer die Meldung nicht ueberspringen; das Namensfeld
        // verweist per aria-describedby auf id="vsFormFehler" (WCAG 3.3.1, 4.9.8).
        $titel = function_exists('t') ? t('form_errors_title') : 'Bitte prüfen:';
        if ($titel === 'form_errors_title') { $titel = 'Bitte prüfen:'; }
        $html = '<div class="error-message" id="vsFormFehler" role="alert" tabindex="-1">'
              . '<p class="error-message-titel"><strong>' . htmlspecialchars($titel, ENT_QUOTES, 'UTF-8') . '</strong></p><ul>';
        foreach ($errors as $feld => $error) {
            // Fehler zu einem Feld: Link dorthin (4.9.9)
            if (is_string($feld) && preg_match('/^[a-z_]+$/', $feld)) {
                $html .= '<li><a href="#' . $feld . '">' . htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') . '</a></li>';
            } else {
                $html .= '<li>' . htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') . '</li>';
            }
        }
        $html .= '</ul></div>'
              . '<script>document.addEventListener("DOMContentLoaded",function(){setTimeout(function(){'
              . 'var f=document.getElementById("vsFormFehler");if(f){f.focus();}},0);});</script>';
        return $html;
    }
}

/**
 * Formatiert Preis für Anzeige
 */
if (!function_exists('formatPrice')) {
    function formatPrice($price) {
        return vsBetrag($price);   // Schreibweise je Sprache (db.php, 4.9.10)
    }
}

/**
 * Formatiert Datum für Anzeige
 */
if (!function_exists('formatDate')) {
    function formatDate($date, $format = null) {
        if (empty($date)) return '-';
        return $format === null ? (vsDatum($date) ?: '-') : date($format, strtotime($date));
    }
}

/**
 * Formatiert Datum und Zeit für Anzeige
 */
if (!function_exists('formatDateTime')) {
    function formatDateTime($datetime, $format = null) {
        if (empty($datetime)) return '-';
        return $format === null ? (vsDatum($datetime, true) ?: '-') : date($format, strtotime($datetime));
    }
}

/**
 * Kürzt Text auf bestimmte Länge
 */
if (!function_exists('truncateText')) {
    function truncateText($text, $length = 50) {
        $text = htmlspecialchars($text);
        return mb_strlen($text) > $length ? mb_substr($text, 0, $length) . '...' : $text;
    }
}

/**
 * Redirect mit Nachricht
 */
if (!function_exists('redirectWithMessage')) {
    function redirectWithMessage($url, $message, $type = 'success') {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
        header('Location: ' . $url);
        exit;
    }
}

/**
 * Zeigt Flash-Nachricht an und löscht sie
 */
if (!function_exists('showFlashMessage')) {
    function showFlashMessage() {
        if (isset($_SESSION['flash_message'])) {
            $message = $_SESSION['flash_message'];
            $type = $_SESSION['flash_type'] ?? 'success';
        
            unset($_SESSION['flash_message']);
            unset($_SESSION['flash_type']);
        
            if ($type === 'success') {
                return showSuccessMessage($message);
            } else {
                return showErrorMessage($message);
            }
        }
        return '';
    }
}

/**
 * Generiert Select-Options für Dropdown
 */
if (!function_exists('generateSelectOptions')) {
    function generateSelectOptions($items, $selectedId = null, $emptyOption = '-- Bitte wählen --') {
        $html = '<option value="">' . htmlspecialchars($emptyOption) . '</option>';
        foreach ($items as $item) {
            $selected = ($selectedId == $item['id']) ? 'selected' : '';
            $html .= '<option value="' . $item['id'] . '" ' . $selected . '>';
            $html .= htmlspecialchars($item['name']);
            $html .= '</option>';
        }
        return $html;
    }
}

/**
 * Validiert Wertsachen-Daten
 */
if (!function_exists('validateWertsachenData')) {
    // Schluessel = Feld-ID im Formular, damit die Meldung am Feld steht
    // (WCAG 3.3.1, 3.3.3; 4.9.9). Bis 4.9.8 eine Liste fester deutscher Texte.
    // Weitere Fehler (Upload, Datenbank) kommen mit Zahlen-Schluessel dazu.
    function validateWertsachenData($data) {
        $errors = [];
        $tx = function (string $k, string $rueck): string {
            $v = function_exists('t') ? t($k) : $k;
            return ($v === $k || $v === '' || $v === null) ? $rueck : $v;
        };
    
        if (empty($data['name'])) {
            $errors['name'] = $tx('val_name_required', 'Bitte einen Namen eingeben.');
        } elseif (mb_strlen((string)$data['name']) > 255) {
            $errors['name'] = $tx('val_name_too_long', 'Der Name darf höchstens 255 Zeichen lang sein.');
        }
    
        if ($data['preis'] < 0) {
            $errors['preis'] = $tx('val_price_negative', 'Der Preis darf nicht negativ sein.');
        }
    
        if (!empty($data['kaufdatum'])) {
            $date = DateTime::createFromFormat('Y-m-d', $data['kaufdatum']);
            if (!$date || $date->format('Y-m-d') !== $data['kaufdatum']) {
                $errors['kaufdatum'] = $tx('val_date_invalid', 'Bitte ein gültiges Kaufdatum eingeben, z. B. 15.03.2024.');
            }
        }
    
        return $errors;
    }
}

/**
 * Attribute fuer ein Formularfeld mit Fehler (4.9.9): aria-invalid und
 * Verweis auf die Meldung direkt unter dem Feld (vsFeldFehlerText).
 */
if (!function_exists('vsFeldFehlerAttr')) {
    function vsFeldFehlerAttr(array $errors, string $feld, string $weitere = ''): string {
        if (!isset($errors[$feld])) {
            return $weitere !== '' ? ' aria-describedby="' . htmlspecialchars($weitere, ENT_QUOTES, 'UTF-8') . '"' : '';
        }
        $ids = trim('fehler-' . $feld . ' ' . $weitere);
        return ' aria-invalid="true" aria-describedby="' . htmlspecialchars($ids, ENT_QUOTES, 'UTF-8') . '"';
    }
}

if (!function_exists('vsFeldFehlerText')) {
    function vsFeldFehlerText(array $errors, string $feld): string {
        if (!isset($errors[$feld])) { return ''; }
        return '<p class="vs-feld-fehler" id="fehler-' . htmlspecialchars($feld, ENT_QUOTES, 'UTF-8') . '">'
             . htmlspecialchars((string)$errors[$feld], ENT_QUOTES, 'UTF-8') . '</p>';
    }
}

/**
 * Handelt Datei-Upload für Bilder MIT OPTIMIERUNG
 */
if (!function_exists('handleFileUpload')) {
    function handleFileUpload($file, $oldFilename = null) {
        if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return ['filename' => $oldFilename];
        }
    
        $errors = [];
    
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = vsUebersetzt('upl_err_failed', 'Fehler beim Hochladen der Datei');
            return ['errors' => $errors];
        }
    
        if ($file['size'] > MAX_FILE_SIZE) {
            $errors[] = vsUebersetzt('upl_err_size', 'Datei ist zu groß (max. %s MB)', (string)(MAX_FILE_SIZE / 1024 / 1024));
            return ['errors' => $errors];
        }
    
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        unset($finfo);   // statt finfo_close(): seit PHP 8.0 wirkungslos, ab 8.5 veraltet
    
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
        // HEIC/HEIF werden manchmal als application/octet-stream erkannt
        // → Prüfe Dateiendung als Backup
        if (in_array($extension, ['heic', 'heif'])) {
            $mimeType = 'image/heic'; // Korrigiere MIME-Type
        }
    
        if (!in_array($mimeType, ALLOWED_IMAGE_TYPES)) {
            $errors[] = vsUebersetzt('upl_err_mime', 'Ungültiger Dateityp (erkannt: %s)', (string)$mimeType);
            return ['errors' => $errors];
        }
    
        if (!in_array($extension, ALLOWED_EXTENSIONS)) {
            $errors[] = vsUebersetzt('upl_err_ext', 'Ungültige Dateiendung (erkannt: %s)', (string)$extension);
            return ['errors' => $errors];
        }
    
        // NEUE BILDOPTIMIERUNG
        $filename = md5(uniqid() . $file['name']) . '_' . time() . '.jpg';
        $destination = UPLOAD_DIR . $filename;
    
        // Bild optimieren und speichern
        if (!optimizeAndSaveImage($file['tmp_name'], $destination, $mimeType)) {
            $errors[] = vsUebersetzt('upl_err_optimize', 'Fehler beim Optimieren des Bildes');
            return ['errors' => $errors];
        }
    
        // Altes Bild löschen
        if ($oldFilename && file_exists(UPLOAD_DIR . $oldFilename)) {
            unlink(UPLOAD_DIR . $oldFilename);
        }
    
        return ['filename' => $filename];
    }
}

/**
 * Optimiert Bild: EXIF-Korrektur, Skalierung, Kompression
 * 
 * @param string $sourcePath Pfad zur Quell-Datei
 * @param string $destPath Pfad zur Ziel-Datei
 * @param string $mimeType MIME-Type des Bildes
 * @return bool Erfolg
 */
if (!function_exists('optimizeAndSaveImage')) {
    function optimizeAndSaveImage($sourcePath, $destPath, $mimeType) {
        // HEIC/HEIF → JPEG Konvertierung
        if ($mimeType === 'image/heic' || $mimeType === 'image/heif') {
            return convertHeicToJpeg($sourcePath, $destPath);
        }
    
        // Bild laden basierend auf Typ
        switch ($mimeType) {
            case 'image/jpeg':
                $source = @imagecreatefromjpeg($sourcePath);
                break;
            case 'image/png':
                $source = @imagecreatefrompng($sourcePath);
                break;
            case 'image/gif':
                $source = @imagecreatefromgif($sourcePath);
                break;
            case 'image/webp':
                $source = @imagecreatefromwebp($sourcePath);
                break;
            default:
                return false;
        }
    
        if (!$source) {
            return false;
        }
    
        // EXIF-Orientierung korrigieren
        $source = correctImageOrientation($source, $sourcePath);
    
        // Originalgröße
        $originalWidth = imagesx($source);
        $originalHeight = imagesy($source);
    
        // Zielgröße berechnen (max 1920px Breite)
        $maxWidth = 1920;
        $maxHeight = 1920;
    
        if ($originalWidth <= $maxWidth && $originalHeight <= $maxHeight) {
            // Bild ist klein genug, nur komprimieren
            $newWidth = $originalWidth;
            $newHeight = $originalHeight;
        } else {
            // Bild skalieren (Seitenverhältnis beibehalten)
            $ratio = min($maxWidth / $originalWidth, $maxHeight / $originalHeight);
            $newWidth = round($originalWidth * $ratio);
            $newHeight = round($originalHeight * $ratio);
        }
    
        // Neues Bild erstellen
        $destination = imagecreatetruecolor($newWidth, $newHeight);
    
        // Transparenz für PNG/GIF erhalten
        if ($mimeType === 'image/png' || $mimeType === 'image/gif') {
            imagealphablending($destination, false);
            imagesavealpha($destination, true);
            $transparent = imagecolorallocatealpha($destination, 255, 255, 255, 127);
            imagefilledrectangle($destination, 0, 0, $newWidth, $newHeight, $transparent);
        }
    
        // Bild skalieren mit bester Qualität
        imagecopyresampled(
            $destination, $source,
            0, 0, 0, 0,
            $newWidth, $newHeight,
            $originalWidth, $originalHeight
        );
    
        // Als JPEG mit 85% Qualität speichern
        $success = imagejpeg($destination, $destPath, 85);
    
        // Speicher freigeben
        unset($source, $destination);   // statt imagedestroy(): seit PHP 8.0 wirkungslos, ab 8.5 veraltet
    
        return $success;
    }
}

/**
 * Korrigiert Bild-Orientierung basierend auf EXIF-Daten
 * 
 * @param resource $image GD-Image-Resource
 * @param string $filepath Pfad zur Original-Datei
 * @return resource Korrigiertes Image
 */
if (!function_exists('correctImageOrientation')) {
    function correctImageOrientation($image, $filepath) {
        // Prüfe ob EXIF verfügbar ist
        if (!function_exists('exif_read_data')) {
            return $image;
        }
    
        // EXIF-Daten lesen
        $exif = @exif_read_data($filepath);
    
        if (!$exif || !isset($exif['Orientation'])) {
            return $image;
        }
    
        // Bild basierend auf Orientierung drehen
        switch ($exif['Orientation']) {
            case 3:
                $image = imagerotate($image, 180, 0);
                break;
            case 6:
                $image = imagerotate($image, -90, 0);
                break;
            case 8:
                $image = imagerotate($image, 90, 0);
                break;
        }
    
        return $image;
    }
}

/**
 * Lädt Wertsachen-Daten mit Joins
 */
if (!function_exists('loadWertsachenWithDetails')) {
    function loadWertsachenWithDetails($db, $id = null) {
        $sql = "SELECT w.*, o.name as ort_name, k.name as kategorie_name 
                FROM wertsachen w 
                LEFT JOIN raeume o ON w.raum_id = o.id 
                LEFT JOIN kategorien k ON w.kategorie_id = k.id";
    
        if ($id) {
            $sql .= " WHERE w.id = ?";
            return $db->selectOne($sql, [$id]);
        } else {
            $sql .= " ORDER BY w.name";
            return $db->select($sql);
        }
    }
}

/**
 * Bereinigt und validiert POST-Daten für Wertsachen
 */
if (!function_exists('sanitizeWertsachenInput')) {
    function sanitizeWertsachenInput($post) {
        // Preis: Komma durch Punkt ersetzen für FILTER_VALIDATE_FLOAT
        $preis = str_replace(',', '.', trim($post['preis'] ?? '0'));
        $preis = filter_var($preis, FILTER_VALIDATE_FLOAT);
        if ($preis === false) {
            $preis = 0;
        }
    
        return [
            'name' => trim($post['name'] ?? ''),
            'raum_id' => filter_var($post['raum_id'] ?? null, FILTER_VALIDATE_INT) ?: null,
            'kategorie_id' => filter_var($post['kategorie_id'] ?? null, FILTER_VALIDATE_INT) ?: null,
            'kaufdatum' => trim($post['kaufdatum'] ?? '') ?: null,
            'preis' => $preis,
            'notizen' => trim($post['notizen'] ?? '')
        ];
    }
}

/**
 * Loggt Fehler und zeigt Benutzer-freundliche Nachricht
 */
if (!function_exists('handleDatabaseError')) {
    function handleDatabaseError($e, $context = '') {
        Security::logSecurityEvent('database_error', [
            'context' => $context,
            'error' => $e->getMessage()
        ]);
        return vsUebersetzt('error_generic', 'Ein Fehler ist aufgetreten. Bitte versuchen Sie es später erneut.');
    }
}

/**
 * Prüft ob Datei existiert (für Bilder)
 */
if (!function_exists('imageExists')) {
    function imageExists($filename) {
        return !empty($filename) && file_exists(UPLOAD_DIR . $filename);
    }
}

/**
 * Kategorie-Name -> Tabler-Icon-Klasse (ti-xxx).
 * Zentrale Zuordnung, wird von allen 4 Bild-Fallback-Stellen genutzt
 * (Masonry, Detail-Pane, Tabellenansicht, Raumansicht).
 */
if (!function_exists('getCategoryIcon')) {
    function getCategoryIcon($kategorieName) {
        static $catIcons = [
            'elektronik' => 'ti-device-laptop',
            'schmuck'    => 'ti-diamond',
            'möbel'      => 'ti-armchair',
            'kleidung'   => 'ti-shirt',
            'sport'      => 'ti-run',
            'fahrrad'    => 'ti-bike',
            'auto'       => 'ti-car',
            'buch'       => 'ti-book',
            'kunst'      => 'ti-palette',
            'uhren'      => 'ti-clock',
            'musik'      => 'ti-music',
            'kamera'     => 'ti-camera',
            'werkzeug'   => 'ti-tool',
            'garten'     => 'ti-plant',
            'küche'      => 'ti-tools-kitchen-2',
            'sammlung'   => 'ti-stack',
        ];
        $catKey = strtolower($kategorieName ?? '');
        foreach ($catIcons as $k => $v) {
            if (str_contains($catKey, $k)) return $v;
        }
        return 'ti-package';
    }
}

/**
 * Farbiger Icon-Platzhalter (Kreis in Akzentfarbe + Kategorie-Icon),
 * ersetzt fehlende/urheberrechtlich unklare Fotos konsistent an allen
 * Anzeigeorten.
 */
if (!function_exists('renderCategoryPlaceholder')) {
    function renderCategoryPlaceholder($kategorieName, $extraClass = '') {
        $icon = getCategoryIcon($kategorieName);
        return '<div class="vs-cat-placeholder ' . htmlspecialchars($extraClass) . '">'
             . '<i class="ti ' . $icon . '" aria-hidden="true"></i>'
             . '</div>';
    }
}

/**
 * Generiert Image-Tag oder kategoriebezogenen Icon-Platzhalter
 */
if (!function_exists('renderThumbnail')) {
    function renderThumbnail($filename, $alt = 'Bild', $class = 'thumbnail', $kategorieName = null) {
        if (imageExists($filename)) {
            // Mit Lightbox: Bild ist klickbar und öffnet Vergrößerung
            return '<img src="upload/' . htmlspecialchars($filename) . '"
                         alt="' . htmlspecialchars($alt) . '"
                         title="' . htmlspecialchars(vsUebersetzt('idx_click_enlarge', '%s - zum Vergrößern klicken', $alt)) . '"
                         class="' . $class . ' lightbox-trigger"
                         data-full="upload/' . htmlspecialchars($filename) . '"
                         loading="lazy">';
        } else {
            return renderCategoryPlaceholder($kategorieName, 'vs-cat-placeholder-sm');
        }
    }
}

/* ============================================
 * AKTIVITÄTS-LOG FUNKTIONEN
 * ============================================ */

/**
 * Loggt eine Aktivität im System
 * 
 * @param string $action Art der Aktion (created, updated, deleted, etc.)
 * @param string $table Tabellenname (wertsachen, kategorien, etc.)
 * @param int|null $recordId ID des betroffenen Eintrags
 * @param string|null $recordName Name für bessere Lesbarkeit
 * @param array|null $oldValues Alte Werte (bei UPDATE)
 * @param array|null $newValues Neue Werte (bei CREATE/UPDATE)
 */
if (!function_exists('logActivity')) {
    function logActivity($action, $table, $recordId = null, $recordName = null, $oldValues = null, $newValues = null) {
        global $db;
    
        // Nur loggen wenn User eingeloggt ist
        if (!isset($_SESSION['user_id'])) {
            return;
        }
    
        try {
            // FIXED: Deutsche Spaltennamen verwenden (aktion, tabelle, datensatz_id, bezeichnung, alt_wert, neu_wert, ip_adresse)
            $db->execute(
                "INSERT INTO activity_log 
                 (user_id, aktion, tabelle, datensatz_id, bezeichnung, alt_wert, neu_wert, ip_adresse) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $_SESSION['user_id'],
                    $action,
                    $table,
                    $recordId,
                    $recordName,
                    $oldValues ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
                    $newValues ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
                    $_SERVER['REMOTE_ADDR'] ?? null
                ]
            );
        } catch (PDOException $e) {
            // Log-Fehler sollen den normalen Ablauf nicht stören
            error_log("Activity Log Error: " . $e->getMessage());
        }
    }
}

/**
 * Gibt Icon für Aktion zurück
 */
if (!function_exists('getActionIcon')) {
    function getActionIcon($action) {
        $icons = [
            'created' => '➕',
            'updated' => '✏️',
            'deleted' => '🗑️',
            'uploaded' => '📤',
            'downloaded' => '📥',
            'exported' => '📄',
            'login' => '🔓',
            'logout' => '🔒'
        ];
        return $icons[$action] ?? '📝';
    }
}

/**
 * Gibt CSS-Klasse für Aktion zurück
 */
if (!function_exists('getActionClass')) {
    function getActionClass($action) {
        $classes = [
            'created' => 'action-created',
            'updated' => 'action-updated',
            'deleted' => 'action-deleted',
            'uploaded' => 'action-uploaded',
            'exported' => 'action-exported'
        ];
        return $classes[$action] ?? 'action-default';
    }
}

/**
 * Gibt deutschen Text für Aktion zurück
 */
if (!function_exists('getActionText')) {
    function getActionText($action) {
        $keyMap = [
            'created'    => 'action_created',
            'updated'    => 'action_updated',
            'deleted'    => 'action_deleted',
            'uploaded'   => 'action_uploaded',
            'downloaded' => 'action_downloaded',
            'exported'   => 'action_exported',
            'login'      => 'action_login',
            'logout'     => 'action_logout',
        ];
        if (isset($keyMap[$action]) && function_exists('t')) {
            return t($keyMap[$action]);
        }
        return ucfirst($action);
    }
}

/**
 * Formatiert Änderungen als HTML
 */
if (!function_exists('formatChanges')) {
    function formatChanges($oldValuesJson) {
        if (empty($oldValuesJson)) return '';
    
        $data = json_decode($oldValuesJson, true);
        if (!$data) return '';
    
        // Feld-Namen zu lesbaren Labels
        $fieldLabels = [
            'name'         => function_exists('t') ? t('field_name')        : 'Name',
            'raum_id'       => function_exists('t') ? t('field_location')    : 'Ort',
            'kategorie_id' => function_exists('t') ? t('field_category')    : 'Kategorie',
            'preis'        => function_exists('t') ? t('field_price')       : 'Preis',
            'kaufdatum'    => function_exists('t') ? t('field_purchase_date')        : 'Kaufdatum',
            'notizen'      => function_exists('t') ? t('field_notes')       : 'Notizen',
            'beschreibung' => function_exists('t') ? t('field_description') : 'Beschreibung',
            'bild'         => function_exists('t') ? t('field_image')       : 'Bild',
            'hidden'       => function_exists('t') ? t('field_hidden')      : 'Verborgen',
        ];
        $emptyLabel = function_exists('t') ? t('label_empty') : '–';
    
        // Einfache Anzeige wenn nur Werte
        if (!isset($data['changes'])) {
            $html = '<div class="activity-details"><ul>';
            foreach ($data as $key => $value) {
                if ($key === 'changes') continue;
                $label = $fieldLabels[$key] ?? ucfirst($key);
                // null (z. B. kein Kaufdatum) bis 4.6 direkt an htmlspecialchars():
                // "Deprecated" im Fehlerprotokoll und eine leere Stelle
                $anzeige = $value === null ? $emptyLabel
                    : (is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string)$value);
                $html .= '<li><strong>' . htmlspecialchars($label) . ':</strong> ' . htmlspecialchars($anzeige) . '</li>';
            }
            $html .= '</ul></div>';
            return $html;
        }
    
        // Detaillierte Änderungen
        $html = '<div class="activity-details"><ul class="changes-list">';
        foreach ($data['changes'] as $field => $values) {
            $label = $fieldLabels[$field] ?? ucfirst($field);
            $html .= '<li>';
            $html .= '<strong>' . htmlspecialchars($label) . ':</strong> ';
            $html .= '<span class="old-value">' . htmlspecialchars($values['old'] ?? $emptyLabel) . '</span>';
            $html .= ' → ';
            $html .= '<span class="new-value">' . htmlspecialchars($values['new'] ?? $emptyLabel) . '</span>';
            $html .= '</li>';
        }
        $html .= '</ul></div>';
        return $html;
    }
}

/**
 * Erstellt Diff zwischen alten und neuen Werten
 */
if (!function_exists('createValueDiff')) {
    function createValueDiff($oldData, $newData) {
        $changes = [];
    
        $fieldsToCompare = ['name', 'raum_id', 'kategorie_id', 'preis', 'kaufdatum', 'notizen'];
    
        foreach ($fieldsToCompare as $field) {
            $oldValue = $oldData[$field] ?? null;
            $newValue = $newData[$field] ?? null;
        
            // Normalisiere Werte für Vergleich
            if ($oldValue != $newValue) {
                $changes[$field] = [
                    'old' => $oldValue,
                    'new' => $newValue
                ];
            }
        }
    
        return $changes;
    }
}

/**
 * Löscht alte Activity Logs (Cleanup)
 * 
 * @param int $days Tage, die behalten werden sollen
 * @return int Anzahl gelöschter Einträge
 */
if (!function_exists('cleanupOldActivityLogs')) {
    /**
     * Loescht Eintraege aus dem Aktivitaetsprotokoll.
     *
     * $days = 0 loescht alles, sonst alles aelter als $days Tage.
     *
     * Dies ist die einzige Stelle, die aus activity_log loescht. Vorher gab es
     * dieselbe Anweisung noch einmal in backend/activity_log.php — mit einer
     * anderen Rechtestufe davor. Aufrufer pruefen die Rechte selbst, der
     * Helfer setzt sie voraus.
     */
    function cleanupOldActivityLogs($days = 365) {
        global $db;

        $days = (int)$days;

        try {
            if ($days <= 0) {
                return $db->execute("DELETE FROM activity_log");
            }

            $cutoffDate = date('Y-m-d H:i:s', strtotime("-$days days"));

            return $db->execute(
                "DELETE FROM activity_log WHERE zeitstempel < ?",
                [$cutoffDate]
            );
        } catch (PDOException $e) {
            error_log("Activity Log Cleanup Error: " . $e->getMessage());
            return 0;
        }
    }
}

// ============================================================================
// SPALTEN-AUSWAHL FUNKTIONEN
// ============================================================================

/**
 * Gibt vordefinierte Spalten-Presets zurück
 */
if (!function_exists('getSpaltenPresets')) {
    function getSpaltenPresets() {
        return [
            'minimal' => [
                'name' => 'Minimal',
                'icon' => '📋',
                'spalten' => [
                    'bild' => true,
                    'kategorie' => false,
                    'ort' => false,
                    'preis' => true,
                    'kaufdatum' => false,
                    'ersteller' => false,
                    'dokumente' => false
                ]
            ],
            'standard' => [
                'name' => 'Standard',
                'icon' => '📊',
                'spalten' => [
                    'bild' => true,
                    'kategorie' => true,
                    'ort' => true,
                    'preis' => true,
                    'kaufdatum' => true,
                    'ersteller' => false,
                    'dokumente' => true
                ]
            ],
            'vollstaendig' => [
                'name' => function_exists('t') ? t('columns_preset_complete') : 'Vollständig',
                'icon' => '📈',
                'spalten' => [
                    'bild' => true,
                    'kategorie' => true,
                    'ort' => true,
                    'preis' => true,
                    'kaufdatum' => true,
                    'ersteller' => true,
                    'dokumente' => true
                ]
            ],
            'inventur' => [
                'name' => 'Inventur',
                'icon' => '🔢',
                'spalten' => [
                    'bild' => false,
                    'kategorie' => true,
                    'ort' => true,
                    'preis' => true,
                    'kaufdatum' => false,
                    'ersteller' => false,
                    'dokumente' => false
                ]
            ]
        ];
    }
}

/**
 * Lädt Spalten-Auswahl des aktuellen Benutzers
 * 
 * @return array Assoziatives Array mit Spalten und true/false
 */

/**
 * ============================================
 * SPALTEN-SYSTEM FUNKTIONEN (KORRIGIERT!)
 * ============================================
 */

/**
 * Lädt Spalten-Auswahl des aktuellen Users
 */
if (!function_exists('getUserSpaltenAuswahl')) {
    function getUserSpaltenAuswahl() {
        global $pdo;
    
        if (isset($_SESSION['spalten_auswahl']) && is_array($_SESSION['spalten_auswahl'])) {
            return $_SESSION['spalten_auswahl'];
        }
    
        try {
            $stmt = $pdo->prepare("SELECT spalten_auswahl FROM users WHERE username = ?");
            $stmt->execute([$_SESSION['username']]);
            $user = $stmt->fetch();
        
            if ($user && !empty($user['spalten_auswahl'])) {
                $data = json_decode($user['spalten_auswahl'], true);
            
                if (is_array($data)) {
                    // NEUE STRUKTUR (Phase 1): {"order": [...], "labels": {...}, "visibility": {...}}
                    if (isset($data['visibility'])) {
                        $_SESSION['spalten_auswahl'] = $data['visibility'];
                        $_SESSION['spalten_order'] = $data['order'] ?? [];
                        $_SESSION['spalten_labels'] = $data['labels'] ?? [];
                        return $data['visibility'];
                    }
                
                    // ALTE STRUKTUR (Abwärtskompatibel): {"bild": true, "kategorie": false, ...}
                    $_SESSION['spalten_auswahl'] = $data;
                    return $data;
                }
            }
        } catch (PDOException $e) {
            error_log("Fehler beim Laden der User-Spalten: " . $e->getMessage());
        }
    
        // Default
        return ['bild' => true, 'kategorie' => true, 'ort' => true, 'preis' => true];
    }
}

/**
 * Speichert Spalten-Auswahl in DB
 */
if (!function_exists('saveSpaltenAuswahl')) {
    function saveSpaltenAuswahl($spalten) {
        global $pdo;
    
        try {
            $spaltenJson = json_encode($spalten);
        
            $stmt = $pdo->prepare("UPDATE users SET spalten_auswahl = ? WHERE username = ?");
            $stmt->execute([$spaltenJson, $_SESSION['username']]);
        
            $_SESSION['spalten_auswahl'] = $spalten;
        
            return true;
        } catch (PDOException $e) {
            error_log("Fehler beim Speichern der Spalten: " . $e->getMessage());
            return false;
        }
    }
}

/**
 * Prüft ob Spalte angezeigt werden soll
 */
if (!function_exists('showSpalte')) {
    function showSpalte($spaltenName) {
        static $spalten = null;
    
        if ($spalten === null) {
            $spalten = getUserSpaltenAuswahl();
        }
    
        return isset($spalten[$spaltenName]) && $spalten[$spaltenName] === true;
    }
}

/**
 * Gibt das Label einer Spalte zurück (mit Custom-Namen falls vorhanden)
 */
if (!function_exists('getSpaltenLabel')) {
    function getSpaltenLabel($spaltenId) {
        static $labels = null;

        if ($labels === null) {
            $labels = $_SESSION['spalten_labels'] ?? [];
        }

        // Eigener Name aus dem Spalten-Manager, sonst der uebersetzte
        // Standardname (bis 4.3.32 hier teils fest deutsch, teils tab_*)
        $eigen = trim((string)($labels[$spaltenId] ?? ''));
        return $eigen !== '' ? $eigen : vsSpaltenStandardName((string)$spaltenId);
    }
}

/**
 * Gibt die Spalten-Reihenfolge zurück
 */
if (!function_exists('getSpaltenOrder')) {
    function getSpaltenOrder() {
        static $order = null;
    
        if ($order === null) {
            // Aus Session holen oder Default
            $order = $_SESSION['spalten_order'] ?? ['bild', 'kategorie', 'ort', 'preis', 'kaufdatum', 'ersteller', 'dokumente'];
            
            // Neue Spalten die noch nicht in der gespeicherten Reihenfolge sind, anhängen
            $allSpalten = array_keys(getAvailableSpalten());
            foreach ($allSpalten as $spalteId) {
                if (!in_array($spalteId, $order)) {
                    $order[] = $spalteId;
                }
            }
        }
    
        return $order;
    }
}

/**
 * Rendert eine Tabellenzelle für eine Spalte
 */
/**
 * Macht URLs in Text klickbar (öffnen in neuem Tab/Fenster)
 */
if (!function_exists('makeLinksClickable')) {
    function makeLinksClickable($text) {
        if (empty($text)) return '';
    
        // URL Pattern (http, https, www)
        $pattern = '/(https?:\/\/[^\s<>"]+|www\.[^\s<>"]+)/i';
    
        return preg_replace_callback($pattern, function($matches) {
            $url = $matches[0];
        
            // Wenn URL nicht mit http beginnt, http:// hinzufügen
            $href = (strpos($url, 'http') === 0) ? $url : 'http://' . $url;
        
            // Kürze die Anzeige-URL falls zu lang
            $display = (strlen($url) > 40) ? substr($url, 0, 37) . '...' : $url;
        
            // Link mit target="_blank" für neues Fenster/Tab
            return '<a href="' . htmlspecialchars($href) . '" 
                       target="_blank" 
                       rel="noopener noreferrer"
                       style="color: #3498db; text-decoration: underline;"
                       onclick="event.stopPropagation();"
                       title="' . htmlspecialchars($url) . '">
                       🔗 ' . htmlspecialchars($display) . '
                    </a>';
        }, htmlspecialchars($text));
    }
}

if (!function_exists('renderTableCell')) {
    function renderTableCell($spaltenId, $item, $dokumente_aktiv = false, $editReturnParam = '') {
        switch ($spaltenId) {
            case 'bild':
                return '<td class="td-image">' . renderThumbnail($item['bild'], htmlspecialchars($item['name'] ?? ''), 'thumbnail', $item['kategorie_name'] ?? null) . '</td>';
            
            case 'kategorie':
                return '<td>' . esc($item['kategorie_name'], '-') . '</td>';
            
            case 'ort':
                return '<td>' . esc($item['raum_name'], '-') . '</td>';
            
            case 'preis':
                return '<td>' . formatPriceLocalized($item['preis']) . '</td>';
            
            case 'kaufdatum':
                return '<td>' . formatDateLocalized($item['kaufdatum']) . '</td>';
            
            case 'ersteller':
                return '<td>' . htmlspecialchars($item['erstellt_von'] ?? '-') . '</td>';
            
            case 'dokumente':
                if (!$dokumente_aktiv) return '';
            
                $html = '<td class="text-center" style="line-height: 1.8;">';
            
                // Dokumente Icon
                if (isset($item['dokumente_anzahl']) && $item['dokumente_anzahl'] > 0) {
                    $html .= '<a href="manage_documents.php?id=' . $item['id'] . '" 
                                 title="' . $item['dokumente_anzahl'] . ' ' . t('tab_documents') . '"
                                 style="text-decoration: none; font-weight: bold; display: block;">
                                📄 ' . $item['dokumente_anzahl'] . '
                              </a>';
                } else {
                    $html .= '<a href="manage_documents.php?id=' . $item['id'] . '" 
                                 title="' . t('add_documents') . '"
                                 style="text-decoration: none; opacity: 0.3; display: block;">
                                📄
                              </a>';
                }
            
                // Bilder Icon (nur wenn > 1, da 1 Bild der Normalfall ist)
                $bilderAnzahl = $item['bilder_anzahl'] ?? 0;
                if ($bilderAnzahl > 1) {
                    $html .= '<a href="edit.php?id=' . $item['id'] . $editReturnParam . '#bilder" 
                                 title="' . htmlspecialchars(sprintf(t('card_photo_count'), $bilderAnzahl), ENT_QUOTES, 'UTF-8') . '"
                                 style="text-decoration: none; font-weight: bold; display: block; color: #667eea;">
                                🖼️ ' . $bilderAnzahl . '
                              </a>';
                }
            
                $html .= '</td>';
                return $html;
            
            case 'notizen':
                $notizen = $item['notizen'] ?? '';
                // Kürze Text auf 100 Zeichen (mehr Platz für Links)
                $shortText = mb_substr($notizen, 0, 100);
                if (mb_strlen($notizen) > 100) {
                    $shortText .= '...';
                }
                // Mache URLs klickbar
                $withLinks = makeLinksClickable($shortText);
                return '<td style="max-width: 300px; word-wrap: break-word; overflow-wrap: break-word; word-break: break-word;">' . $withLinks . '</td>';
            
            case 'aktueller_wert':
                $val = $item['aktueller_wert'] ?? null;
                return '<td>' . ($val !== null ? formatPriceLocalized($val) : '<span style="color:#ccc">–</span>') . '</td>';
            
            case 'wert_differenz':
                $kauf = floatval($item['preis'] ?? 0);
                $akt  = isset($item['aktueller_wert']) && $item['aktueller_wert'] !== null ? floatval($item['aktueller_wert']) : null;
                if ($akt === null || $kauf == 0) return '<td><span style="color:#ccc">–</span></td>';
                $diff = $akt - $kauf;
                $color = $diff > 0 ? '#27ae60' : ($diff < 0 ? '#e74c3c' : '#666');
                $sign  = $diff > 0 ? '+' : '';
                return '<td style="color:' . $color . '; font-weight:600;">' . $sign . formatPriceLocalized($diff) . '</td>';
            
            case 'wert_prozent':
                $kauf = floatval($item['preis'] ?? 0);
                $akt  = isset($item['aktueller_wert']) && $item['aktueller_wert'] !== null ? floatval($item['aktueller_wert']) : null;
                if ($akt === null || $kauf == 0) return '<td><span style="color:#ccc">–</span></td>';
                $pct = (($akt - $kauf) / $kauf) * 100;
                $color = $pct > 0 ? '#27ae60' : ($pct < 0 ? '#e74c3c' : '#666');
                $sign  = $pct > 0 ? '+' : '';
                return '<td style="color:' . $color . '; font-weight:600;">' . $sign . vsZahl($pct, 1) . ' %</td>';
            
            case 'bewertungsdatum':
                return '<td>' . formatDateLocalized($item['aktueller_wert_datum'] ?? null) . '</td>';
            
            case 'hersteller_modell':
                $val = vsHerstellerModell($item);
                return '<td>' . ($val !== '' ? htmlspecialchars($val) : '<span style="color:#ccc">–</span>') . '</td>';

            case 'erhaltungszustand':
                $val = vsErhaltungszustandText($item['erhaltungszustand'] ?? null);
                return '<td>' . ($val !== '' ? htmlspecialchars($val) : '<span style="color:#ccc">–</span>') . '</td>';

            case 'garantie_bis':
                $bis = $item['garantie_bis'] ?? null;
                if (!$bis) return '<td><span style="color:#ccc">–</span></td>';
                $farbe = ['abgelaufen' => '#595959', 'bald' => '#b45309'][vsGarantieStatus($bis)] ?? 'inherit';
                return '<td style="color:' . $farbe . '">' . htmlspecialchars(vsGarantieText($bis)) . '</td>';

            case 'custom1':
                $val = $item['custom1_wert'] ?? null;
                if ($val === null || $val === '') return '<td><span style="color:#ccc">–</span></td>';
                if (($item['custom1_typ'] ?? 'text') === 'zahl') {
                    return '<td>' . formatPriceLocalized($val) . '</td>';
                }
                return '<td>' . htmlspecialchars($val) . '</td>';
            
            case 'custom2':
                $val = $item['custom2_wert'] ?? null;
                if ($val === null || $val === '') return '<td><span style="color:#ccc">–</span></td>';
                if (($item['custom2_typ'] ?? 'text') === 'zahl') {
                    return '<td>' . formatPriceLocalized($val) . '</td>';
                }
                return '<td>' . htmlspecialchars($val) . '</td>';
            
            default:
                return '<td>-</td>';
        }
    }
}

/**
 * Gibt alle verfügbaren Spalten mit Labels zurück
 */
if (!function_exists('getAvailableSpalten')) {
    function getAvailableSpalten() {
        // Die deutschen 'label' sind nur noch Rueckfall; angezeigt wird
        // t('col_<id>') - dieselben Namen wie im Tabellenkopf (index.php)
        // und in getSpaltenLabel() (4.3.33, vorher fest deutsch).
        $spalten = [
            'bild' => [
                'label' => 'Bild',
                'icon' => '🖼️',
                'required' => false
            ],
            'kategorie' => [
                'label' => 'Kategorie',
                'icon' => '🏷️',
                'required' => false
            ],
            'ort' => [
                'label' => 'Ort',
                'icon' => '📍',
                'required' => false
            ],
            'preis' => [
                'label' => 'Preis',
                'icon' => '💶',
                'required' => false
            ],
            'kaufdatum' => [
                'label' => 'Kaufdatum',
                'icon' => '📅',
                'required' => false
            ],
            'ersteller' => [
                'label' => 'Ersteller',
                'icon' => '👤',
                'required' => false
            ],
            'dokumente' => [
                'label' => 'Dokumente',
                'icon' => '📄',
                'required' => false
            ],
            'notizen' => [
                'label' => 'Notizen',
                'icon' => '📝',
                'required' => false
            ],
            'aktueller_wert' => [
                'label' => 'Akt. Wert',
                'icon' => '📈',
                'required' => false
            ],
            'wert_differenz' => [
                'label' => 'Differenz',
                'icon' => '↕️',
                'required' => false
            ],
            'wert_prozent' => [
                'label' => '± %',
                'icon' => '📊',
                'required' => false
            ],
            'bewertungsdatum' => [
                'label' => 'Bewertet am',
                'icon' => '🗓️',
                'required' => false
            ],
            'custom1' => [
                'label' => 'Eigenes Feld 1',
                'icon' => '⭐',
                'required' => false
            ],
            'custom2' => [
                'label' => 'Eigenes Feld 2',
                'icon' => '⭐',
                'required' => false
            ]
        ];
        // Hersteller/Modell und Zustand erst nach Migration 016 (4.8)
        if (function_exists('vsMigration016Da') && vsMigration016Da()) {
            $spalten['hersteller_modell'] = ['label' => 'Hersteller / Modell', 'icon' => '🏭', 'required' => false];
            $spalten['erhaltungszustand'] = ['label' => 'Zustand', 'icon' => '🩺', 'required' => false];
        }
        // Garantieende erst nach Migration 017 (4.8)
        if (function_exists('vsMigration017Da') && vsMigration017Da()) {
            $spalten['garantie_bis'] = ['label' => 'Garantie bis', 'icon' => '🛡️', 'required' => false];
        }
        foreach ($spalten as $id => $s) {
            $spalten[$id]['label'] = vsSpaltenStandardName($id, $s['label']);
        }
        return $spalten;
    }
}

/**
 * t($key) mit deutschem Rueckfall, Platzhalter per sprintf. Fuer Helfer, die
 * auch ohne geladene Sprachdatei laufen koennen (Exporte, Tests).
 */
if (!function_exists('vsUebersetzt')) {
    function vsUebersetzt(string $key, string $rueckfall, ...$werte): string {
        $v = function_exists('t') ? t($key) : $key;
        $text = ($v === '' || $v === $key) ? $rueckfall : $v;
        return $werte ? sprintf($text, ...$werte) : $text;
    }
}

/**
 * Uebersetzter Standardname einer Spalte: t('col_<id>'), sonst $rueckfall.
 * Eine gemeinsame Quelle fuer Tabellenkopf, Spalten-Manager und Formular.
 */
if (!function_exists('vsSpaltenStandardName')) {
    function vsSpaltenStandardName(string $id, string $rueckfall = ''): string {
        $key = 'col_' . $id;
        $v   = function_exists('t') ? t($key) : $key;
        return ($v === '' || $v === $key) ? ($rueckfall !== '' ? $rueckfall : $id) : $v;
    }
}

/**
 * Lädt Spalten-Auswahl aus DB (Alias)
 */
if (!function_exists('getSpaltenAuswahl')) {
    function getSpaltenAuswahl() {
        return getUserSpaltenAuswahl();
    }
}

/**
 * Setzt Spalten auf Standard zurück
 */
if (!function_exists('resetSpaltenAuswahl')) {
    function resetSpaltenAuswahl() {
        global $pdo;
    
        try {
            $defaultSpalten = ['bild' => true, 'kategorie' => true, 'ort' => true, 'preis' => true];
            $spaltenJson = json_encode($defaultSpalten);
        
            $stmt = $pdo->prepare("UPDATE users SET spalten_auswahl = ? WHERE username = ?");
            $stmt->execute([$spaltenJson, $_SESSION['username']]);
        
            $_SESSION['spalten_auswahl'] = $defaultSpalten;
        
            return true;
        } catch (PDOException $e) {
            error_log("Fehler beim Zurücksetzen der Spalten: " . $e->getMessage());
            return false;
        }
    }
}

/**
 * Formatiert Preis lokalisiert
 */
if (!function_exists('formatPriceLocalized')) {
    function formatPriceLocalized($price) {
        if ($price === null || $price === '') {
            return '-';
        }
        return vsBetrag($price);   // Schreibweise je Sprache (db.php, 4.9.10)
    }
}

/**
 * Formatiert Datum lokalisiert
 */
if (!function_exists('formatDateLocalized')) {
    function formatDateLocalized($date) {
        if (empty($date) || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
            return '-';
        }
    
        $timestamp = strtotime($date);
        if ($timestamp === false) {
            return '-';
        }
    
        return vsDatum($timestamp);   // Schreibweise je Sprache (db.php, 4.9.10)
    }
}

/**
 * Formatiert Datum+Zeit lokalisiert (dd.mm.yyyy HH:MM)
 */
if (!function_exists('formatDateTimeLocalized')) {
    function formatDateTimeLocalized($datetime) {
        if (empty($datetime) || $datetime === '0000-00-00 00:00:00') {
            return '-';
        }
    
        $timestamp = strtotime($datetime);
        if ($timestamp === false) {
            return '-';
        }
    
        return vsDatum($timestamp, true);
    }
}

/**
 * True, wenn der aktuelle Benutzer laut Einstellung "only_own_items" nur
 * eigene Eintraege sehen darf. Admins und Benutzer mit sieht_alle = 1 sind
 * ausgenommen. Gleiche Regel wie in index.php und helpers_search.php,
 * hier einmal zentral - Aufrufer sind Zugriffspruefungen.
 *
 * Faellt bewusst RESTRIKTIV aus (true), wenn die Abfrage scheitert: ein
 * DB-Fehler darf eine Zugriffspruefung nicht stillschweigend aufheben.
 */
if (!function_exists('vsMigration014Da')) {
    /**
     * Ist Migration 014 (Schadensfaelle, wertsachen.seriennummer) gelaufen?
     * Nach einem Update liegt der neue Code eine Weile vor der Datenbank -
     * bis migrate.php gelaufen ist, duerfen Hinzufuegen/Bearbeiten die Spalte
     * nicht beschreiben (sonst scheitert jedes Speichern), und schadenfall.php
     * zeigt einen Hinweis statt eines Fehlers. Ein SELECT mit LIMIT 0 klappt
     * in MySQL und SQLite.
     */
    function vsMigration014Da(): bool {
        static $da = null;
        if ($da !== null) return $da;
        global $pdo;
        try {
            $pdo->query("SELECT seriennummer FROM wertsachen LIMIT 0");
            $pdo->query("SELECT fall_id FROM schadensfall_gegenstaende LIMIT 0");
            return $da = true;
        } catch (Throwable $e) {
            return $da = false;
        }
    }
}

if (!function_exists('vsMigration016Da')) {
    /**
     * Ist Migration 016 (hersteller, modell, erhaltungszustand) gelaufen?
     * Gleiches Muster wie vsMigration014Da(): bis migrate.php gelaufen ist,
     * zeigen Formulare die Felder nicht und Speichern/Suche lassen sie aus.
     */
    function vsMigration016Da(): bool {
        static $da = null;
        if ($da !== null) return $da;
        global $pdo;
        try {
            $pdo->query("SELECT hersteller, modell, erhaltungszustand FROM wertsachen LIMIT 0");
            return $da = true;
        } catch (Throwable $e) {
            return $da = false;
        }
    }
}

if (!function_exists('vsErhaltungszustaende')) {
    /** Erlaubte Werte fuer wertsachen.erhaltungszustand, in Anzeigereihenfolge. */
    function vsErhaltungszustaende(): array {
        return ['neu', 'sehr_gut', 'gut', 'gebraucht', 'defekt'];
    }
}

if (!function_exists('vsErhaltungszustandText')) {
    /** Uebersetzter Name eines Zustands; leer bei leerem oder unbekanntem Wert. */
    function vsErhaltungszustandText(?string $wert): string {
        if ($wert === null || !in_array($wert, vsErhaltungszustaende(), true)) {
            return '';
        }
        $rueckfall = ['neu' => 'Neu', 'sehr_gut' => 'Sehr gut', 'gut' => 'Gut',
                      'gebraucht' => 'Gebrauchsspuren', 'defekt' => 'Defekt'][$wert];
        return vsUebersetzt('cond_' . $wert, $rueckfall);
    }
}

if (!function_exists('vsHerstellerModellAusPost')) {
    /**
     * hersteller, modell, erhaltungszustand aus einem Formular, gekuerzt und
     * geprueft; unbekannter Zustand wird null.
     */
    function vsHerstellerModellAusPost(array $post): array {
        $zustand = (string)($post['erhaltungszustand'] ?? '');
        return [
            'hersteller'        => mb_substr(trim((string)($post['hersteller'] ?? '')), 0, 100) ?: null,
            'modell'            => mb_substr(trim((string)($post['modell'] ?? '')), 0, 100) ?: null,
            'erhaltungszustand' => in_array($zustand, vsErhaltungszustaende(), true) ? $zustand : null,
        ];
    }
}

if (!function_exists('vsSuchBedingung')) {
    /**
     * Textsuche ueber Name und Notizen, seit 4.8 auch Seriennummer (nach 014)
     * sowie Hersteller und Modell (nach 016). Gibt [SQL-Bedingung in
     * Klammern, Parameter] zurueck - eine Fassung fuer Liste, Statistik und
     * Schnellsuche (ajax_handler.php).
     */
    function vsSuchBedingung(string $begriff, string $alias = 'w'): array {
        $spalten = ['name', 'notizen'];
        if (function_exists('vsMigration014Da') && vsMigration014Da()) {
            $spalten[] = 'seriennummer';
        }
        if (function_exists('vsMigration016Da') && vsMigration016Da()) {
            $spalten[] = 'hersteller';
            $spalten[] = 'modell';
        }
        $teile = array_map(fn($sp) => "$alias.$sp LIKE ?", $spalten);
        return ['(' . implode(' OR ', $teile) . ')', array_fill(0, count($spalten), '%' . $begriff . '%')];
    }
}

if (!function_exists('vsHerstellerModellFelder')) {
    /**
     * Formularfelder Hersteller, Modell, Zustand fuer add.php und edit.php
     * (eine Fassung fuer beide). $werte: gespeicherte oder gesendete Werte.
     */
    function vsHerstellerModellFelder(array $werte): string {
        $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $zustand = (string)($werte['erhaltungszustand'] ?? '');
        $optionen = '<option value="">' . $h(vsUebersetzt('cond_none', '– keine Angabe –')) . '</option>';
        foreach (vsErhaltungszustaende() as $z) {
            $optionen .= '<option value="' . $h($z) . '"' . ($zustand === $z ? ' selected' : '') . '>'
                       . $h(vsErhaltungszustandText($z)) . '</option>';
        }
        return '<div class="vs-hm-reihe" style="display:flex;flex-wrap:wrap;gap:0 12px">'
            . '<div class="form-group" style="flex:1 1 180px;min-width:0">'
            .   '<label for="hersteller"><i class="ti ti-building-factory-2" aria-hidden="true"></i> ' . $h(vsUebersetzt('field_manufacturer', 'Hersteller')) . '</label>'
            .   '<input type="text" id="hersteller" name="hersteller" maxlength="100" autocomplete="off" value="' . $h($werte['hersteller'] ?? '') . '">'
            . '</div>'
            . '<div class="form-group" style="flex:1 1 180px;min-width:0">'
            .   '<label for="modell"><i class="ti ti-tag" aria-hidden="true"></i> ' . $h(vsUebersetzt('field_model', 'Modell')) . '</label>'
            .   '<input type="text" id="modell" name="modell" maxlength="100" autocomplete="off" value="' . $h($werte['modell'] ?? '') . '">'
            . '</div>'
            . '<div class="form-group" style="flex:1 1 180px;min-width:0">'
            .   '<label for="erhaltungszustand"><i class="ti ti-heart-rate-monitor" aria-hidden="true"></i> ' . $h(vsUebersetzt('field_condition', 'Zustand')) . '</label>'
            .   '<select id="erhaltungszustand" name="erhaltungszustand">' . $optionen . '</select>'
            . '</div>'
            . '</div>';
    }
}

if (!function_exists('vsHerstellerModell')) {
    /** "Hersteller Modell" fuer Listen und Dokumente; leer, wenn beides fehlt. */
    function vsHerstellerModell(array $item): string {
        return trim(trim((string)($item['hersteller'] ?? '')) . ' ' . trim((string)($item['modell'] ?? '')));
    }
}

if (!function_exists('vsMigration017Da')) {
    /** Ist Migration 017 (garantie_bis) gelaufen? Muster wie vsMigration016Da(). */
    function vsMigration017Da(): bool {
        static $da = null;
        if ($da !== null) return $da;
        global $pdo;
        try {
            $pdo->query("SELECT garantie_bis FROM wertsachen LIMIT 0");
            return $da = true;
        } catch (Throwable $e) {
            return $da = false;
        }
    }
}

if (!function_exists('vsGarantieBaldTage')) {
    /** So viele Tage vor dem Ende gilt eine Garantie als "laeuft bald ab". */
    function vsGarantieBaldTage(): int {
        return 30;
    }
}

if (!function_exists('vsGarantieAusPost')) {
    /** garantie_bis aus einem Formular: gueltiges Datum JJJJ-MM-TT oder null. */
    function vsGarantieAusPost(array $post): ?string {
        $wert = trim((string)($post['garantie_bis'] ?? ''));
        $d = DateTime::createFromFormat('!Y-m-d', $wert);
        return ($d && $d->format('Y-m-d') === $wert) ? $wert : null;
    }
}

if (!function_exists('vsGarantieStatus')) {
    /**
     * '' (kein Datum), 'abgelaufen', 'bald' (endet in den naechsten
     * vsGarantieBaldTage() Tagen, heute eingeschlossen) oder 'laeuft'.
     */
    function vsGarantieStatus(?string $bis, ?string $heute = null): string {
        if (!$bis || $bis === '0000-00-00') return '';
        $heute = $heute ?? date('Y-m-d');
        if ($bis < $heute) return 'abgelaufen';
        $grenze = date('Y-m-d', strtotime($heute . ' +' . vsGarantieBaldTage() . ' days'));
        return $bis <= $grenze ? 'bald' : 'laeuft';
    }
}

if (!function_exists('vsGarantieText')) {
    /** "12.03.2027", bei Bedarf mit "(läuft bald ab)" oder "(abgelaufen)". */
    function vsGarantieText(?string $bis, ?string $heute = null): string {
        $status = vsGarantieStatus($bis, $heute);
        if ($status === '') return '';
        $text = formatDateLocalized($bis);
        if ($status === 'bald') {
            $text .= ' (' . vsUebersetzt('warranty_soon', 'läuft bald ab') . ')';
        } elseif ($status === 'abgelaufen') {
            $text .= ' (' . vsUebersetzt('warranty_expired', 'abgelaufen') . ')';
        }
        return $text;
    }
}

if (!function_exists('vsGarantieBaldBedingung')) {
    /**
     * SQL-Bedingung "Garantie endet in den naechsten 30 Tagen" mit
     * Parametern. Die Daten rechnet PHP aus - so laeuft dieselbe Abfrage in
     * MySQL und in SQLite (Tests, Valu-Basic).
     */
    function vsGarantieBaldBedingung(string $alias = 'w', ?string $heute = null): array {
        $heute = $heute ?? date('Y-m-d');
        $grenze = date('Y-m-d', strtotime($heute . ' +' . vsGarantieBaldTage() . ' days'));
        $sp = ($alias !== '' ? $alias . '.' : '') . 'garantie_bis';
        return ["($sp >= ? AND $sp <= ?)", [$heute, $grenze]];
    }
}

if (!function_exists('vsGarantieFeld')) {
    /**
     * Formularfeld "Garantie bis" mit Knopf "2 Jahre ab Kaufdatum"
     * (gesetzliche Gewaehrleistung in der EU) fuer add.php und edit.php.
     * Der Knopf liest #kaufdatum; fehlt es, springt er dorthin.
     */
    function vsGarantieFeld(?string $wert): string {
        $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $js = "var k=document.getElementById('kaufdatum'),g=document.getElementById('garantie_bis');"
            . "if(!k||!k.value){if(k)k.focus();return;}"
            . "var t=k.value.split('-').map(Number),d=new Date(t[0]+2,t[1]-1,t[2]);"
            . "if(d.getMonth()!==t[1]-1)d.setDate(0);"
            . "g.value=d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');";
        return '<div class="form-group">'
            . '<label for="garantie_bis"><i class="ti ti-shield-check" aria-hidden="true"></i> ' . $h(vsUebersetzt('field_warranty', 'Garantie bis')) . ':</label>'
            . '<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">'
            .   '<input type="date" id="garantie_bis" name="garantie_bis" value="' . $h($wert ?? '') . '" style="flex:1 1 160px;min-width:0" aria-describedby="garantie_bis_hint">'
            .   '<button type="button" class="btn btn-secondary" style="white-space:nowrap" onclick="' . $h($js) . '">'
            .     $h(vsUebersetzt('warranty_two_years', '2 Jahre ab Kaufdatum')) . '</button>'
            . '</div>'
            . '<small id="garantie_bis_hint" style="color:#595959;font-size:12px">' . $h(vsUebersetzt('field_warranty_hint', 'Ende der Garantie oder Gewährleistung. Das Dashboard meldet sie 30 Tage vorher.')) . '</small>'
            . '</div>';
    }
}

if (!function_exists('userSeesOnlyOwnItems')) {
    function userSeesOnlyOwnItems(): bool {
        global $db;
        // Je Aufruf einmal fragen - Mehrfachaktionen pruefen jeden Gegenstand.
        static $cache = [];
        $schluessel = $_SESSION['username'] ?? '';
        if (array_key_exists($schluessel, $cache)) {
            return $cache[$schluessel];
        }
        return $cache[$schluessel] = _userSeesOnlyOwnItemsAbfrage($db);
    }

    function _userSeesOnlyOwnItemsAbfrage($db): bool {
        try {
            // Die Unterabfrage liefert IMMER eine Zeile (NULL, wenn die
            // Einstellung fehlt). So bedeutet false nur noch "Abfrage
            // gescheitert": Database::selectOne() faengt den Fehler selbst ab,
            // der catch unten wurde deshalb bis 4.6 nie erreicht und "nur
            // eigene" galt bei einem Datenbankfehler als AUS
            // (tests/TESTFUNDE.md, FUND-01).
            $setting = $db->selectOne(
                "SELECT (SELECT setting_value FROM app_settings WHERE setting_key = 'only_own_items') AS setting_value"
            );
            if ($setting === false) {
                return true;
            }
            if (($setting['setting_value'] ?? '0') !== '1') {
                return false;
            }
            $user = $db->selectOne(
                "SELECT role, sieht_alle FROM users WHERE username = ?",
                [$_SESSION['username'] ?? '']
            );
            if (!$user) {
                return true;
            }
            return $user['role'] !== 'admin' && !$user['sieht_alle'];
        } catch (Exception $e) {
            error_log('userSeesOnlyOwnItems failed: ' . $e->getMessage());
            return true;
        }
    }
}

/**
 * Darf der aktuelle Benutzer diesen Gegenstand sehen bzw. anfassen?
 * Prueft NUR "only_own_items" (Besitz = wertsachen.erstellt_von); Rollen-
 * rechte (items_edit, canDelete ...) prueft der Aufrufer wie bisher.
 * $item muss erstellt_von enthalten - fehlt die Spalte, gilt der Gegenstand
 * als fremd (restriktiv). Bis 4.3.32 wirkte die Einstellung nur in der
 * Liste; per Adresse kam man an fremde Gegenstaende heran.
 *
 * Verglichen wird wie in MySQL (Liste: erstellt_von = ?): ohne Ruecksicht
 * auf Gross-/Kleinschreibung und Leerzeichen am Ende. Sonst stuende "Lea"
 * in der Liste von "lea", Bearbeiten meldete aber "nicht gefunden".
 */
if (!function_exists('darfGegenstand')) {
    function darfGegenstand(?array $item): bool {
        if (!$item) {
            return false;
        }
        if (!userSeesOnlyOwnItems()) {
            return true;
        }
        $ersteller = mb_strtolower(rtrim((string)($item['erstellt_von'] ?? '')));
        $benutzer  = mb_strtolower(rtrim((string)($_SESSION['username'] ?? '')));
        return $ersteller !== '' && $ersteller === $benutzer;
    }
}

/**
 * SQL-Zusatz fuer Listen, Exporte und Summen: bei "only_own_items"
 * [" AND w.erstellt_von = ?", [benutzername]], sonst ['', []].
 * $alias = Tabellenkuerzel von wertsachen ('' fuer ohne).
 */
if (!function_exists('nurEigeneSql')) {
    function nurEigeneSql(string $alias = 'w'): array {
        if (!userSeesOnlyOwnItems()) {
            return ['', []];
        }
        $spalte = ($alias !== '' ? $alias . '.' : '') . 'erstellt_von';
        return [" AND $spalte = ?", [$_SESSION['username'] ?? '']];
    }
}

/**
 * Anzeigename einer Tabelle im Aktivitaetsprotokoll (activity_log.tabelle).
 * Bis 4.3.32 stand dort ucfirst() des Tabellennamens - "Wertsachen",
 * "Positionen" usw. auch in der englischen Oberflaeche.
 */
if (!function_exists('vsTabellenName')) {
    function vsTabellenName(?string $tabelle): string {
        $schluessel = [
            'wertsachen'     => 'stats_items',
            'kategorien'     => 'settings_categories',
            'raeume'         => 'loc_tab_rooms',
            'positionen'     => 'loc_positions',
            'standorte'      => 'loc_locations_label',
            'dokumente'      => 'form_documents',
            'versicherungen' => 'nav_insurance',
            'benutzer'       => 'act_col_user',
            'users'          => 'act_col_user',
        ];
        $tabelle = (string)$tabelle;
        $key = $schluessel[strtolower($tabelle)] ?? null;
        if ($key !== null && t($key) !== $key) {
            return t($key);
        }
        return ucfirst($tabelle);
    }
}

/**
 * Zeigt "Zugriff verweigert" Seite und beendet Script
 */
if (!function_exists('showPermissionDenied')) {
    function showPermissionDenied($message = 'Sie haben keine Berechtigung für diese Aktion.') {
        header('HTTP/1.1 403 Forbidden');
        $titel   = htmlspecialchars(vsUebersetzt('access_denied', 'Zugriff verweigert'));
        $zurueck = htmlspecialchars(vsUebersetzt('btn_back_to_overview', '← Zurück zur Übersicht'));
        // lang wie die uebrigen Seiten (WCAG 3.1.1, 6d; fehlte bisher ganz). In der
        // Verwaltung die Sprache von backend/config.php (fr usw. -> englische Texte).
        global $vsBackendSprache;
        $_vsLang = $vsBackendSprache ?? (preg_match('/^[a-z]{2}$/', $_SESSION['lang'] ?? '') ? $_SESSION['lang'] : (defined('APP_LANG') ? APP_LANG : 'de'));
        $html = '<!DOCTYPE html>
    <html lang="' . $_vsLang . '">
    <head>
        <meta charset="UTF-8">
        <title>' . $titel . '</title>
        <style>
            body { font-family: Arial, sans-serif; background: #f5f5f5; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0; }
            .error-box { background: white; padding: 40px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); text-align: center; max-width: 500px; }
            .error-icon { font-size: 64px; margin-bottom: 20px; }
            h1 { color: #d32f2f; margin: 0 0 10px 0; }
            p { color: #666; margin: 0 0 30px 0; }
            a { background: #667eea; color: white; padding: 12px 30px; border-radius: 6px; text-decoration: none; display: inline-block; }
            a:hover { background: #5568d3; }
        </style>
    </head>
    <body>
        <div class="error-box">
            <div class="error-icon">🔒</div>
            <h1>' . $titel . '</h1>
            <p>' . htmlspecialchars($message) . '</p>
            <a href="index.php">' . $zurueck . '</a>
        </div>
    </body>
    </html>';
        echo $html;
        exit;
    }
}

/**
 * Konvertiert HEIC/HEIF zu JPEG mit ImageMagick
 * 
 * @param string $sourcePath Pfad zur HEIC-Datei
 * @param string $destPath Pfad zur JPEG-Ziel-Datei
 * @return bool Erfolg
 */
if (!function_exists('convertHeicToJpeg')) {
    function convertHeicToJpeg($sourcePath, $destPath) {
        try {
            // Imagick verwenden (beste Methode)
            if (extension_loaded('imagick')) {
                $imagick = new Imagick($sourcePath);
            
                // EXIF-Orientierung korrigieren
                $orientation = $imagick->getImageOrientation();
            
                switch ($orientation) {
                    case Imagick::ORIENTATION_BOTTOMRIGHT:
                        $imagick->rotateImage(new ImagickPixel('none'), 180);
                        break;
                    case Imagick::ORIENTATION_RIGHTTOP:
                        $imagick->rotateImage(new ImagickPixel('none'), 90);
                        break;
                    case Imagick::ORIENTATION_LEFTBOTTOM:
                        $imagick->rotateImage(new ImagickPixel('none'), -90);
                        break;
                }
            
                $imagick->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);
            
                // Zu JPEG konvertieren
                $imagick->setImageFormat('jpeg');
                $imagick->setImageCompressionQuality(85);
            
                // Max-Breite wie bei anderen Bildern
                $width = $imagick->getImageWidth();
                $height = $imagick->getImageHeight();
            
                if ($width > 1920 || $height > 1920) {
                    $imagick->scaleImage(1920, 1920, true);
                }
            
                // Speichern
                $imagick->writeImage($destPath);
                $imagick->clear();
                $imagick->destroy();
            
                return true;
            }
        
            // Fallback: ImageMagick convert command
            $command = sprintf(
                'convert %s -auto-orient -quality 85 -resize "1920x1920>" %s 2>&1',
                escapeshellarg($sourcePath),
                escapeshellarg($destPath)
            );
        
            exec($command, $output, $returnCode);
        
            if ($returnCode === 0 && file_exists($destPath)) {
                return true;
            }
        
            error_log("HEIC conversion failed: " . implode("\n", $output));
            return false;
        
        } catch (Exception $e) {
            error_log("HEIC conversion error: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('fehlerprotokollStatus')) {
    /**
     * Wo landet eine Fehlermeldung dieser Instanz?
     *
     * Entstanden am 23.09.2026. Am 18./19.09. gingen zwei Tage dafuer drauf,
     * einen HTTP 500 auf dem NAS zu SEHEN — behoben war er in zehn Minuten.
     * Die Abnahmeliste fragte an keiner Stelle, wo die Fehlermeldung stuende,
     * wenn etwas nicht funktioniert. Diese Funktion beantwortet genau das,
     * auf jeder Instanz einzeln, denn die Antwort ist auf jeder anders.
     *
     * Der Reihe nach:
     *  - PHP_SAPI, weil eine .user.ini NUR bei CGI/FastCGI/FPM gelesen wird.
     *    Laeuft PHP als Apache-Modul, ist die Datei wirkungslos, und die
     *    Einstellungen muessten in die .htaccess. Eine Datei, die da liegt
     *    und nichts tut, ist schlimmer als keine.
     *  - ob eine .user.ini im Anwendungsverzeichnis liegt (sie wird nicht
     *    synchronisiert: 'ini' steht in keiner der Erweiterungslisten)
     *  - die WIRKSAMEN Werte, nicht die erhofften
     *  - das Ziel: Pfad, beschreibbar, vorhanden, Groesse, letzte Aenderung.
     *    Ein Protokoll, in das nicht geschrieben werden kann, sieht in jeder
     *    Einstellungsanzeige richtig aus und ist trotzdem leer.
     *
     * @param string $appDir Verzeichnis der Anwendung (dort liegt die .user.ini)
     * @return array
     */
    function fehlerprotokollStatus(string $appDir): array
    {
        $anAus = function ($wert): bool {
            $w = strtolower(trim((string)$wert));
            return $w === '1' || $w === 'on' || $w === 'true' || $w === 'yes';
        };

        $sapi = PHP_SAPI;
        $iniPfad = rtrim($appDir, '/') . '/.user.ini';

        $stufe = (int)ini_get('error_reporting');
        $ziel  = trim((string)ini_get('error_log'));

        $status = [
            'sapi'            => $sapi,
            'userini_wirkt'   => !in_array($sapi, ['apache2handler', 'apache', 'cli'], true),
            'userini_pfad'    => $iniPfad,
            'userini_da'      => is_file($iniPfad),
            'anzeigen'        => $anAus(ini_get('display_errors')),
            'protokollieren'  => $anAus(ini_get('log_errors')),
            'stufe'           => $stufe,
            'stufe_alle'      => ($stufe & E_ALL) === E_ALL,
            'ziel'            => $ziel,
            'ziel_art'        => 'server',
            'ziel_da'         => false,
            'ziel_groesse'    => null,
            'ziel_datum'      => null,
            'ziel_schreibbar' => false,
        ];

        if ($ziel === '') {
            // Kein eigener Pfad: PHP schreibt ins Protokoll des Webservers.
            // Das ist nicht schlimm, aber man muss wissen, wo man nachsieht —
            // und bei geteilten Webspaces kommt man da nicht immer hin.
            return $status;
        }
        if (strtolower($ziel) === 'syslog') {
            $status['ziel_art'] = 'syslog';
            return $status;
        }

        $status['ziel_art'] = 'datei';
        if (is_file($ziel)) {
            $status['ziel_da']         = true;
            $status['ziel_groesse']    = (int)filesize($ziel);
            $status['ziel_datum']      = (int)filemtime($ziel);
            $status['ziel_schreibbar'] = is_writable($ziel);
        } else {
            // Noch keine Datei: dann entscheidet das Verzeichnis darueber, ob
            // je eine entstehen kann.
            $verz = dirname($ziel);
            $status['ziel_schreibbar'] = is_dir($verz) && is_writable($verz);
        }
        return $status;
    }
}

/**
 * Standort und Position aus dem Formular von add.php / edit.php lesen.
 *
 * Bis 26.09.2026 war das Auswahlfeld "Standort" nur ein Filter fuer die
 * Positionen: gespeichert wurde allein position_id, der Standort beim
 * naechsten Aufruf aus der Position zurueckgerechnet. Wer einen Standort
 * ohne Position waehlte, verlor ihn beim Speichern ohne jede Meldung.
 * Jetzt landet er in wertsachen.standort_id.
 *
 * Ist eine Position gewaehlt, gilt IHR Standort (positionen.raum_id - die
 * Spalte heisst raum_id, zeigt aber auf standorte). So koennen Standort und
 * Position nicht auseinanderlaufen, auch wenn jemand das Formular von Hand
 * abschickt.
 *
 * @return array{0: ?int, 1: ?int}  [standort_id, position_id]
 */
if (!function_exists('standortAusFormular')) {
    function standortAusFormular($db, array $post) {
        $standort_id = (int)($post['standort_raum'] ?? 0) ?: null;
        $position_id = (int)($post['position_id'] ?? 0) ?: null;

        if ($position_id !== null) {
            $pos = $db->selectOne("SELECT raum_id FROM positionen WHERE id = ?", [$position_id]);
            if ($pos) {
                $standort_id = (int)$pos['raum_id'] ?: null;
            } else {
                $position_id = null;
            }
        }
        if ($standort_id !== null && !$db->selectOne("SELECT id FROM standorte WHERE id = ?", [$standort_id])) {
            $standort_id = null;
        }
        return [$standort_id, $position_id];
    }
}

/**
 * Versionsnummer der Anwendung aus wert-update/version.json (dieselbe Quelle
 * wie die Anmeldeseite und der Version-Check). Leer, wenn die Datei fehlt
 * oder unlesbar ist. Seit 4.6.1 auch unter "ValuSafe" in der Kopfzeile der
 * Liste - Vorschlag Joerg, 28.10.2026.
 */
if (!function_exists('vsAppVersion')) {
    function vsAppVersion(?string $datei = null): string {
        static $cache = [];
        $datei = $datei ?? __DIR__ . '/wert-update/version.json';
        if (!array_key_exists($datei, $cache)) {
            $daten = is_file($datei) ? json_decode((string)file_get_contents($datei), true) : null;
            $cache[$datei] = is_array($daten) ? (string)($daten['version'] ?? '') : '';
        }
        return $cache[$datei];
    }
}

?>
