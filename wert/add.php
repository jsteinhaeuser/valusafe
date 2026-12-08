<?php
// add.php - MIT ÜBERSETZUNGEN - CSS FIX
require_once 'db.php';
require_once 'helpers.php';
require_once 'helpers_images.php';
requireLogin();
// Bis 4.3.32 nur requireLogin(): ein Leser konnte per Adresse anlegen.
requirePermission('items_add');
define('PAGE_TITLE', t('form_new_item') . ' - ' . t('app_title'));

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateRequest();
    // Umlaute aus Buecher-APIs/iPhone zusammensetzen (NFD -> NFC), seit 4.9 / VB 2.7
    $_POST = vsNfc($_POST);
    
    // Daten bereinigen
    $data = sanitizeWertsachenInput($_POST);
    
    // Validierung
    $errors = validateWertsachenData($data);
    
    // Duplikat-Prüfung (weiche Warnung — nur wenn kein hard override)
    $duplikatWarnung = false;
    if (empty($errors) && !isset($_POST['duplikat_bestaetigt'])) {
        $ersteller_check = trim($_POST['erstellt_von'] ?? '');
        if (empty($ersteller_check)) {
            $user_check = $db->selectOne("SELECT standard_ersteller FROM users WHERE username = ?", [$_SESSION['username']]);
            $ersteller_check = $user_check['standard_ersteller'] ?? $_SESSION['username'];
        }
        if (userSeesOnlyOwnItems()) {
            $ersteller_check = $_SESSION['username'];
        }
        $existing = $db->selectOne(
            "SELECT id FROM wertsachen WHERE name = ? AND erstellt_von = ? LIMIT 1",
            [$data['name'], $ersteller_check]
        );
        if ($existing) {
            $duplikatWarnung = true;
        }
    }
    
    // Datei-Upload
    $uploadResult = handleFileUpload($_FILES['bild'] ?? null);
    if (isset($uploadResult['errors'])) {
        $errors = array_merge($errors, $uploadResult['errors']);
    }
    
    if (empty($errors) && !$duplikatWarnung) {
        try {
            // Ersteller aus Formular oder Standard
            $ersteller = trim($_POST['erstellt_von'] ?? '');
            if (empty($ersteller)) {
                $user = $db->selectOne("SELECT standard_ersteller FROM users WHERE username = ?", [$_SESSION['username']]);
                $ersteller = $user['standard_ersteller'] ?? $_SESSION['username'];
            }
            // Bei "nur eigene" waere ein Gegenstand unter anderem Namen fuer
            // den Benutzer sofort unsichtbar - Ersteller fest auf das Konto.
            if (userSeesOnlyOwnItems()) {
                $ersteller = $_SESSION['username'];
            }
            
            // Gelistet am Datum
            $gelistet_am = trim($_POST['gelistet_am'] ?? '');
            if (empty($gelistet_am)) {
                $gelistet_am = date('Y-m-d'); // Heute
            }
            
            $custom1_wert = trim($_POST['custom1_wert'] ?? '') ?: null;
            $custom1_typ  = in_array($_POST['custom1_typ'] ?? '', ['text','zahl']) ? $_POST['custom1_typ'] : 'text';
            $custom2_wert = trim($_POST['custom2_wert'] ?? '') ?: null;
            $custom2_typ  = in_array($_POST['custom2_typ'] ?? '', ['text','zahl']) ? $_POST['custom2_typ'] : 'text';
            [$standort_id, $position_id] = standortAusFormular($db, $_POST);
            // Barcode: bis 4.3.34 stand hier $data['barcode'] - das Feld liefert
            // sanitizeWertsachenInput() nicht, der Barcode ging beim Anlegen verloren.
            $barcode      = trim($_POST['barcode'] ?? '') ?: null;
            $seriennummer = mb_substr(trim($_POST['seriennummer'] ?? ''), 0, 100) ?: null;

            $sql = "INSERT INTO wertsachen (name, raum_id, kategorie_id, kaufdatum, preis, notizen, bild, erstellt_von, gelistet_am, custom1_wert, custom1_typ, custom2_wert, custom2_typ, barcode, position_id, standort_id) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $newId = $db->insert($sql, [
                $data['name'],
                $data['raum_id'],
                $data['kategorie_id'],
                $data['kaufdatum'],
                $data['preis'],
                $data['notizen'],
                $uploadResult['filename'],
                $ersteller,
                $gelistet_am,
                $custom1_wert,
                $custom1_typ,
                $custom2_wert,
                $custom2_typ,
                $barcode,
                $position_id,
                $standort_id,
            ]);
            // Seriennummer erst nach Migration 014 (4.4) - sonst scheitert das Speichern
            if ($newId && $seriennummer !== null && vsMigration014Da()) {
                $db->execute("UPDATE wertsachen SET seriennummer = ? WHERE id = ?", [$seriennummer, $newId]);
            }
            // Hersteller, Modell, Zustand erst nach Migration 016 (4.8)
            if ($newId && vsMigration016Da()) {
                $hm = vsHerstellerModellAusPost($_POST);
                if (array_filter($hm, fn($v) => $v !== null)) {
                    $db->execute("UPDATE wertsachen SET hersteller = ?, modell = ?, erhaltungszustand = ? WHERE id = ?",
                        [$hm['hersteller'], $hm['modell'], $hm['erhaltungszustand'], $newId]);
                }
            }
            // Garantieende erst nach Migration 017 (4.8)
            if ($newId && vsMigration017Da() && ($garantie = vsGarantieAusPost($_POST)) !== null) {
                $db->execute("UPDATE wertsachen SET garantie_bis = ? WHERE id = ?", [$garantie, $newId]);
            }
            
            Security::logSecurityEvent('item_created', [
                'item_name' => $data['name'],
                'id' => $newId
            ]);
            
            // ===== ACTIVITY LOG =====
            logActivity('created', 'wertsachen', $newId, $data['name'], null, [
                'name' => $data['name'],
                'kategorie_id' => $data['kategorie_id'],
                'raum_id' => $data['raum_id'],
                'preis' => $data['preis'],
                'kaufdatum' => $data['kaufdatum']
            ]);
            // ========================
            
            // Wenn Bild hochgeladen: auch in item_images speichern
            if (!empty($uploadResult['filename'])) {
                addItemImage($newId, $uploadResult['filename'], true);
            }
            
            // Weiterleitung zu edit.php für weitere Bilder
            // ?new=1 zeigt Hinweis "Gespeichert! Weitere Bilder hochladen?"
            redirectWithMessage('edit.php?id=' . $newId . '&new=1', t('msg_item_created'));
            
        } catch (PDOException $e) {
            $errors[] = handleDatabaseError($e, 'add_item');
        }
    }
}

try {
    $raeume = $db->select("SELECT * FROM raeume ORDER BY name");
    $kategorien = $db->select("SELECT * FROM kategorien ORDER BY name");
    $standorte = $db->select("SELECT id, name FROM standorte ORDER BY name");
    
    // Standard-Ersteller laden
    $user = $db->selectOne("SELECT standard_ersteller FROM users WHERE username = ?", [$_SESSION['username']]);
    $standard_ersteller = $user['standard_ersteller'] ?? $_SESSION['username'];
    $erstellerFest = userSeesOnlyOwnItems();
    if ($erstellerFest) {
        $standard_ersteller = $_SESSION['username'];
    }
} catch (PDOException $e) {
    die(t('error_loading_data'));
}

$vsSeiteHatH1 = true;   // eigene h1 (Seitentitel), Kopf zeigt den Titel als span (WCAG Schritt 3)
include 'header_next_page.php';
?>
<link rel="stylesheet" href="css/cropper.min.css">
<link rel="stylesheet" href="css/bild_zuschnitt.css">

<style>
/* Mobile-First Optimierungen */
.form-single {
    max-width: 100%;
}

@media (min-width: 768px) {
    .form-single {
        max-width: 800px;
        margin: 0 auto;
    }
}

/* Drag & Drop Zone */
.upload-zone {
    display: block;
    border: 3px dashed var(--vs-border);
    border-radius: 12px;
    padding: 40px 20px;
    text-align: center;
    background: var(--vs-surface-2);
    cursor: pointer;
    transition: all 0.3s ease;
    margin-bottom: 15px;
    position: relative;
}

.upload-zone:hover {
    border-color: var(--vs-accent);
    background: var(--vs-accent-light);
}

.upload-zone.drag-over {
    border-color: var(--vs-success);
    background: var(--vs-success-light);
    transform: scale(1.02);
}

.upload-zone-icon {
    font-size: 3em;
    margin-bottom: 15px;
    color: var(--vs-accent);
}

.upload-zone-text {
    font-size: 1.1em;
    color: var(--vs-text);
    margin-bottom: 10px;
}

.upload-zone-hint {
    font-size: 0.9em;
    color: var(--vs-text-muted);
}

.upload-zone input[type="file"] {
    display: none;
}

/* Mobile Touch-optimiert */
@media (max-width: 768px) {
    .upload-zone {
        padding: 30px 15px;
    }
    
    .upload-zone-icon {
        font-size: 2.5em;
    }
    
    .upload-zone-text {
        font-size: 1em;
    }
}

/* Bildvorschau */
.image-preview-container {
    margin-top: 20px;
    text-align: center;
    display: none;
}

.image-preview-container.active {
    display: block;
}

.image-preview {
    max-width: 100%;
    max-height: 400px;
    border-radius: 8px;
    box-shadow: var(--vs-shadow-hovered);
    margin-bottom: 15px;
}

.image-preview-actions {
    display: flex;
    gap: 10px;
    justify-content: center;
    flex-wrap: wrap;
}

.btn-remove-image {
    background: var(--vs-danger);
    color: white;
    border: none;
    padding: 10px 20px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 14px;
    transition: all 0.3s;
}

.btn-remove-image:hover {
    background: var(--vs-accent-hover);
}

/* Große Touch-freundliche Buttons */
@media (max-width: 768px) {
    .form-actions .btn {
        padding: 15px 25px;
        font-size: 16px;
        width: 100%;
        margin: 5px 0;
    }
    
    .form-row {
        grid-template-columns: 1fr !important;
    }
}

/* Select & Input Mobile-optimiert */
@media (max-width: 768px) {
    input[type="text"],
    input[type="number"],
    input[type="date"],
    select,
    textarea {
        font-size: 16px; /* Verhindert Zoom auf iOS */
        padding: 12px;
    }
}

/* Kamera-Button für Mobile */
.camera-options {
    display: flex;
    gap: 10px;
    margin-top: 10px;
    justify-content: center;
    flex-wrap: wrap;
}

.camera-options button {
    padding: 12px 24px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    transition: all 0.3s;
    background: var(--vs-accent);
    color: var(--vs-accent-text);
}

.camera-options button:hover {
    background: var(--vs-accent-hover);
    transform: translateY(-2px);
}

@media (max-width: 768px) {
    .camera-options button {
        flex: 1;
        min-width: 140px;
        padding: 15px;
        font-size: 15px;
    }
}
</style>

<h1 class="vs-seitentitel"><?php echo t('form_new_item'); ?></h1>
<?php // Gegenstueck zum Link "Vollstaendiges Formular" in quick_add.php (nach 4.7) ?>
<p style="margin:-6px 0 14px; font-size:13px; color:var(--vs-text-muted);"><?php echo t('add_quick_hint'); ?> <a href="quick_add.php"><?php echo tn('quick_title', 'Schnellerfassung'); ?> →</a></p>

<?php echo showErrorMessages($errors); ?>

<?php if (!empty($duplikatWarnung)): ?>
<div role="alert" style="
    background: var(--vs-warning-light);
    border: 1px solid var(--vs-warning);
    border-left: 4px solid var(--vs-warning);
    border-radius: 10px;
    padding: 16px 20px;
    margin-bottom: 20px;
    display: flex;
    align-items: flex-start;
    gap: 14px;
    flex-wrap: wrap;
">
    <i class="ti ti-alert-triangle" style="font-size:22px;flex-shrink:0;color:var(--vs-warning);"></i>
    <div style="flex:1;">
        <?php // uebersetzt (WCAG 3.1.2; 4.9.9) ?>
        <strong style="color:var(--vs-warning-text);"><?php echo htmlspecialchars(t('dup_title')); ?></strong><br>
        <span style="font-size:13px; color:var(--vs-warning-text);">
            <?php echo sprintf(htmlspecialchars(t('dup_text_add')), '<strong>„' . htmlspecialchars($data['name']) . '“</strong>'); ?>
        </span>
    </div>
    <form method="POST" style="margin:0; display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
        <?php echo Security::getCSRFInput(); ?>
        <?php foreach ($_POST as $k => $v): ?>
            <?php if ($k !== 'csrf_token' && !is_array($v)): ?>
                <input type="hidden" name="<?php echo htmlspecialchars($k); ?>"
                       value="<?php echo htmlspecialchars($v); ?>">
            <?php endif; ?>
        <?php endforeach; ?>
        <input type="hidden" name="duplikat_bestaetigt" value="1">
        <button type="submit" style="
            padding: 8px 18px;
            background: var(--vs-warning);
            color: white;
            border: none;
            border-radius: 7px;
            font-weight: 600;
            cursor: pointer;
            font-size: 13px;
        "><i class="ti ti-check"></i> <?php echo tn('form_save_anyway', 'Trotzdem speichern'); ?></button>
        <a href="add.php" style="
            padding: 8px 18px;
            background: white;
            border: 1px solid var(--vs-border);
            border-radius: 7px;
            font-size: 13px;
            color: var(--vs-text);
            text-decoration: none;
        "><i class="ti ti-pencil"></i> <?php echo tn('form_change_name', 'Namen ändern'); ?></a>
    </form>
</div>
<?php endif; ?>

<style>
.form-section {
    background: var(--vs-surface);
    border-radius: var(--vs-r-lg);
    box-shadow: var(--vs-shadow-resting);
    margin-bottom: 20px;
    overflow: hidden;
}
.form-section-header {
    padding: 14px 20px;
    font-size: 15px;
    font-weight: 600;
    color: white;
    display: flex;
    align-items: center;
    gap: 8px;
}
.form-section-header.blue   { background: var(--vs-accent); color: var(--vs-accent-text); }
.form-section-header.green  { background: var(--vs-success); }
.form-section-header.purple { background: var(--vs-purple, #6d28d9); } /* --vs-purple ist nirgends definiert - war weiss auf weiss */
.form-section-header.gray   { background: var(--vs-text); color: var(--vs-surface); } /* umgekehrt: in Midnight ist --vs-text hell, weisse Schrift darauf 1,3:1 */
.form-section-body {
    padding: 20px;
}

/* Label-Abstand zu Feldern */
.form-section-body .form-group label {
    display: block;
    margin-bottom: 6px;
    font-size: var(--vs-text-sm);
    font-weight: var(--vs-weight-medium);
    color: var(--vs-text);
}
.form-section-body .form-group {
    margin-bottom: var(--vs-sp-5);
}
</style>

<form method="POST" action="" enctype="multipart/form-data" class="form-single" id="addForm">
    <?php echo Security::getCSRFInput(); ?>
    <?php // Was "*" bedeutet, steht vor dem ersten Feld (WCAG 3.3.2, 4.9.8) ?>
    <p class="vs-pflicht-hinweis"><?php echo htmlspecialchars(t('form_required_hint'), ENT_QUOTES, 'UTF-8'); ?></p>

    <!-- ── Sektion 1: Basisdaten ──────────────────────────────── -->
    <div class="form-section">
        <div class="form-section-header blue"><i class="ti ti-package" aria-hidden="true"></i> <?php echo t('form_section_basic'); ?></div>
        <div class="form-section-body">

    <div class="form-group">
        <label for="name"><?php echo t('form_name'); ?>: *</label>
        <input type="text" id="name" name="name" required maxlength="255"
               value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>"
               autofocus<?php echo vsFeldFehlerAttr($errors, 'name'); ?>>
        <?php echo vsFeldFehlerText($errors, 'name'); ?>
    </div>
    
    <div class="form-group">
        <label for="raum_id"><?php echo t('form_location'); ?>:</label>
        <select id="raum_id" name="raum_id">
            <?php echo generateSelectOptions($raeume, $_POST['raum_id'] ?? null, t('placeholder_select')); ?>
        </select>
    </div>
    
    <!-- ── Standort ──────────────────────────────────────────── -->
    <?php if (!empty($standorte)): ?>
    <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        <div class="form-group">
            <label for="standort_raum"><?php echo t('standort_raum'); ?>:</label>
            <select id="standort_raum" name="standort_raum" class="form-control">
                <option value=""><?php echo t('standort_kein'); ?></option>
                <?php foreach ($standorte as $r): ?>
                    <option value="<?php echo $r['id']; ?>"
                        <?php echo (isset($_POST['standort_raum']) && $_POST['standort_raum'] == $r['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($r['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="position_id"><?php echo t('standort_position'); ?>:</label>
            <select id="position_id" name="position_id" class="form-control" disabled>
                <option value=""><?php echo t('standort_position_waehlen'); ?></option>
            </select>
        </div>
    </div>
    <?php endif; ?>
    <!-- ── Ende Standort ──────────────────────────────────────── -->

    <div class="form-group">
        <label for="kategorie_id"><?php echo t('form_category'); ?>:</label>
        <select id="kategorie_id" name="kategorie_id">
            <?php echo generateSelectOptions($kategorien, $_POST['kategorie_id'] ?? null, t('placeholder_select')); ?>
        </select>
    </div>

    <div class="form-group">
        <label for="erstellt_von"><?php echo t('form_created_by'); ?>:</label>
        <input type="text" id="erstellt_von" name="erstellt_von" maxlength="100"
               value="<?php echo htmlspecialchars($erstellerFest ? $standard_ersteller : ($_POST['erstellt_von'] ?? $standard_ersteller)); ?>"
               placeholder="<?php echo htmlspecialchars($standard_ersteller); ?>"
               <?php echo $erstellerFest ? 'readonly' : ''; ?>>
        <small><?php echo sprintf(t('form_help_created_by_default'), htmlspecialchars($standard_ersteller)); ?></small>
    </div>

        </div>
    </div>

    <!-- ── Sektion 2: Wert & Kauf ─────────────────────────────── -->
    <div class="form-section">
        <div class="form-section-header green"><i class="ti ti-currency-euro" aria-hidden="true"></i> <?php echo t('form_section_value'); ?></div>
        <div class="form-section-body">

    <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        <div class="form-group">
            <label for="kaufdatum"><?php echo t('form_purchase_date'); ?>:</label>
            <input type="date" id="kaufdatum" name="kaufdatum" 
                   value="<?php echo htmlspecialchars($_POST['kaufdatum'] ?? ''); ?>"<?php echo vsFeldFehlerAttr($errors, 'kaufdatum'); ?>>
            <?php echo vsFeldFehlerText($errors, 'kaufdatum'); ?>
        </div>
        
        <div class="form-group">
            <label for="gelistet_am"><?php echo t('form_listed_date'); ?>:</label>
            <input type="date" id="gelistet_am" name="gelistet_am" 
                   value="<?php echo htmlspecialchars($_POST['gelistet_am'] ?? date('Y-m-d')); ?>">
        </div>
    </div>

    <?php if (vsMigration017Da()): ?>
    <!-- GARANTIE BIS (4.8) -->
    <?php echo vsGarantieFeld($_POST['garantie_bis'] ?? null); ?>
    <?php endif; ?>
    
    <style>
    @media (max-width: 768px) {
        .form-row { grid-template-columns: 1fr !important; gap: 0 !important; }
    }
    </style>
    
    <div class="form-group">
        <label for="preis"><?php echo t('form_price'); ?>:</label>
        <input type="text" 
               id="preis" 
               name="preis" 
               inputmode="decimal"
               pattern="[0-9]*[.,]?[0-9]*"
               value="<?php echo htmlspecialchars($_POST['preis'] ?? '0'); ?>"
               placeholder="0.00"<?php echo vsFeldFehlerAttr($errors, 'preis'); ?>>
        <?php echo vsFeldFehlerText($errors, 'preis'); ?>
        <small style="color: #595959; font-size: 12px;"><?php echo t('price_decimal_hint'); ?></small>
    </div>

    <?php if (vsMigration014Da()): ?>
    <!-- SERIENNUMMER (4.4) -->
    <div class="form-group">
        <label for="seriennummer"><i class="ti ti-hash" aria-hidden="true"></i> <?php echo t('field_serial'); ?></label>
        <input type="text" id="seriennummer" name="seriennummer" maxlength="100" autocomplete="off"
               value="<?php echo htmlspecialchars($_POST['seriennummer'] ?? ''); ?>"
               aria-describedby="seriennummer_hint">
        <small id="seriennummer_hint" style="color: #595959; font-size: 12px;"><?php echo t('field_serial_hint'); ?></small>
    </div>
    <?php endif; ?>

    <?php if (vsMigration016Da()): ?>
    <!-- HERSTELLER, MODELL, ZUSTAND (4.8) -->
    <?php echo vsHerstellerModellFelder($_POST); ?>
    <?php endif; ?>

    <!-- BARCODE -->
    <div class="form-group">
        <label for="barcode"><i class="ti ti-barcode" aria-hidden="true"></i> Barcode / ISBN:</label>
        <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
            <input type="text" id="barcode" name="barcode" maxlength="100"
                   value="<?php echo htmlspecialchars($_POST['barcode'] ?? ''); ?>"
                   placeholder="<?php echo t('barcode_placeholder'); ?>"
                   style="flex:1; min-width:12em;">
            <button type="button" id="btnScanBarcode" onclick="startBarcodeScanner()"
                    style="padding:8px 14px; background:#1a6fb5; color:white; border:none; border-radius:6px; cursor:pointer; font-size:13px; white-space:nowrap;">
                <?php echo t('barcode_scan_button'); ?>
            </button>
            <button type="button" id="btnKatNr" onclick="lookupKatNrFragen()"
                    style="padding:8px 14px; background:#fff; color:#1a6fb5; border:1px solid #1a6fb5; border-radius:6px; cursor:pointer; font-size:13px; white-space:nowrap;"
                    title="<?php echo htmlspecialchars(t('barcode_catno_prompt'), ENT_QUOTES, 'UTF-8'); ?>">
                <i class="ti ti-vinyl" aria-hidden="true"></i> <?php echo htmlspecialchars(t('barcode_catno_button'), ENT_QUOTES, 'UTF-8'); ?>
            </button>
        </div>
        <div id="isbn-lookup-result" role="status" style="display:none; margin-top:8px; padding:10px 14px; background:#f0fdf4; border-left:4px solid #16a34a; border-radius:4px; font-size:13px; color:#166534;"></div>
    </div>

    <!-- Barcode Scanner Modal -->
    <div id="barcodeScannerModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.85); z-index:9999; flex-direction:column; align-items:center; justify-content:center;">
        <div style="background:white; border-radius:12px; padding:20px; max-width:420px; width:95%; text-align:center;">
            <h3 style="margin-bottom:12px;"><i class="ti ti-barcode" aria-hidden="true"></i> <?php echo t('barcode_scan_title'); ?></h3>
            <div style="position:relative; width:100%; border-radius:8px; overflow:hidden; background:#000;">
                <video id="barcodeVideo" style="width:100%; display:block;" autoplay playsinline muted></video>
                <div style="position:absolute; top:50%; left:10%; right:10%; height:2px; background:rgba(52,152,219,0.8); transform:translateY(-50%); pointer-events:none;"></div>
            </div>
            <p style="margin-top:10px; font-size:13px; color:#595959;"><?php echo t('barcode_in_frame'); ?></p>
            <button type="button" onclick="stopBarcodeScanner()"
                    style="margin-top:12px; padding:10px 24px; background:#e74c3c; color:white; border:none; border-radius:6px; cursor:pointer; font-size:14px;">
                ✕ <?php echo t('btn_cancel'); ?>
            </button>
        </div>
    </div>

        </div>
    </div>

    <!-- ── Sektion 3: Notizen ─────────────────────────────────── -->
    <div class="form-section">
        <div class="form-section-header purple"><i class="ti ti-notes" aria-hidden="true"></i> <?php echo t('form_section_notes'); ?></div>
        <div class="form-section-body">

    <div class="form-group">
        <label for="notizen"><?php echo t('form_notes'); ?>:</label>
        <textarea id="notizen" name="notizen" rows="5" maxlength="5000"><?php echo htmlspecialchars($_POST['notizen'] ?? ''); ?></textarea>
    </div>

    <!-- FREIE FELDER -->
    <?php
    $custom1_label = getSpaltenLabel('custom1');
    $custom2_label = getSpaltenLabel('custom2');
    ?>
    <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        <div class="form-group">
            <label for="custom1_wert"><i class="ti ti-star" aria-hidden="true"></i> <?php echo htmlspecialchars($custom1_label); ?>:</label>
            <input type="text" id="custom1_wert" name="custom1_wert"
                   value="<?php echo htmlspecialchars($_POST['custom1_wert'] ?? ''); ?>"
                   placeholder="<?php echo t('custom_field_placeholder'); ?>">
            <fieldset style="border:none; padding:0; margin:4px 0 0 0;">
                <legend style="font-size:12px; color:#595959; font-weight:normal; padding:0; margin-bottom:2px;"><?php echo t('custom_field_type'); ?></legend>
                <label style="margin-right:12px;"><input type="radio" name="custom1_typ" value="text" checked> Text</label>
                <label><input type="radio" name="custom1_typ" value="zahl"> <?php echo t('custom_field_number'); ?></label>
            </fieldset>
        </div>
        <div class="form-group">
            <label for="custom2_wert"><i class="ti ti-star" aria-hidden="true"></i> <?php echo htmlspecialchars($custom2_label); ?>:</label>
            <input type="text" id="custom2_wert" name="custom2_wert"
                   value="<?php echo htmlspecialchars($_POST['custom2_wert'] ?? ''); ?>"
                   placeholder="<?php echo t('custom_field_placeholder'); ?>">
            <fieldset style="border:none; padding:0; margin:4px 0 0 0;">
                <legend style="font-size:12px; color:#595959; font-weight:normal; padding:0; margin-bottom:2px;"><?php echo t('custom_field_type'); ?></legend>
                <label style="margin-right:12px;"><input type="radio" name="custom2_typ" value="text" checked> Text</label>
                <label><input type="radio" name="custom2_typ" value="zahl"> <?php echo t('custom_field_number'); ?></label>
            </fieldset>
        </div>
    </div>

        </div>
    </div>

    <!-- ── Sektion 4: Bild ────────────────────────────────────── -->
    <div class="form-section">
        <div class="form-section-header gray"><i class="ti ti-photo" aria-hidden="true"></i> <?php echo t('form_image'); ?></div>
        <div class="form-section-body">
        
        <!-- Drag & Drop Zone -->
        <label class="upload-zone" id="uploadZone" for="bild" style="cursor:pointer;"
               role="button" tabindex="0"
               aria-label="<?php echo t('upload_drag_or_click'); ?>"
               onkeydown="if(event.key==='Enter'||event.key===' '){document.getElementById('bild').click();}">
            <div class="upload-zone-icon"><i class="ti ti-camera-plus"></i></div>
            <div class="upload-zone-text"><?php echo t('upload_drag_or_click'); ?></div>
            <div class="upload-zone-hint">
                <?php echo sprintf(t('upload_max_size'), (MAX_FILE_SIZE / 1024 / 1024)); ?> · <?php echo t('upload_formats'); ?>
            </div>
        </label>
        <!-- Input außerhalb der Zone — display:none, wird via label geöffnet -->
        <input type="file" id="bild" name="bild" style="display:none;">
        
        <!-- Upload Fehlermeldung -->
        <div id="uploadError" style="display:none; margin-top:10px; padding:10px 14px; background:#fdecea; border-left:4px solid #c0392b; border-radius:4px; color:#c0392b; font-size:14px;"></div>
        <div id="compressInfo" style="display:none; margin-top:10px; padding:8px 14px; background:#f0fdf4; border-left:4px solid #16a34a; border-radius:4px; color:#166534; font-size:13px;"></div>

        <!-- Mobile: Kamera/Galerie Auswahl -->
        <div class="camera-options" id="cameraOptions" style="display: none;">
            <button type="button" onclick="openCamera()"><i class="ti ti-camera" aria-hidden="true"></i> <?php echo t('upload_camera'); ?></button>
            <button type="button" onclick="openGallery()"><i class="ti ti-photo" aria-hidden="true"></i> <?php echo t('upload_gallery'); ?></button>
        </div>
        
        <!-- Bildvorschau -->
        <div class="image-preview-container" id="imagePreviewContainer">
            <img id="imagePreview" src="" alt="<?php echo t('form_image'); ?>" class="image-preview">
            <div class="image-preview-actions">
                <button type="button" class="vs-crop-open" id="cropOpen" onclick="bildZuschneiden()" hidden>
                    <i class="ti ti-crop" aria-hidden="true"></i> <?php echo t('js_crop_button'); ?>
                </button>
                <button type="button" class="btn-remove-image" onclick="removeImage()">
                    <i class="ti ti-trash" aria-hidden="true"></i> <?php echo t('upload_remove_image'); ?>
                </button>
            </div>
        </div>

    </div><!-- /.form-section-body -->
    </div><!-- /.form-section Bild -->

    <div class="form-actions">
        <button type="submit" class="vs-btn vs-btn-primary"><?php echo t('form_save'); ?></button>
        <a href="index.php" class="vs-btn vs-btn-secondary"><?php echo t('form_cancel'); ?></a>
    </div>
</form>

<script>
// Übersetzungen für JavaScript
const translations = {
    // Tatsaechliche Servergrenze (upload_max_filesize, post_max_size, MAX_FILE_SIZE), seit 4.9.3
    errorSize: <?php echo json_encode(sprintf(t("upload_error_size"), vbMbText(vbUploadGrenzeBytes()))); ?>,
    errorType: <?php echo json_encode(t("upload_error_type")); ?>,
    confirmCancel: <?php echo json_encode(t("confirm_cancel_unsaved")); ?>
};

// Mobile Detection
const isMobile = /iPhone|iPad|iPod|Android/i.test(navigator.userAgent);

// Zeige Kamera-Optionen nur auf Mobile
if (isMobile) {
    document.getElementById('cameraOptions').style.display = 'flex';
}

// Drag & Drop Funktionalität
const uploadZone = document.getElementById('uploadZone');
const fileInput = document.getElementById('bild');
const imagePreviewContainer = document.getElementById('imagePreviewContainer');
const imagePreview = document.getElementById('imagePreview');

// Click auf Upload Zone — label öffnet den Dialog nativ (kein fileInput.click() nötig)
// Auf Mobile: label deaktivieren, stattdessen Kamera-Buttons nutzen
uploadZone.addEventListener('click', (e) => {
    if (isMobile) { e.preventDefault(); }
});

// Drag Over
uploadZone.addEventListener('dragover', (e) => {
    e.preventDefault();
    uploadZone.classList.add('drag-over');
});

// Drag Leave
uploadZone.addEventListener('dragleave', () => {
    uploadZone.classList.remove('drag-over');
});

// Drop
uploadZone.addEventListener('drop', (e) => {
    e.preventDefault();
    uploadZone.classList.remove('drag-over');
    
    const files = e.dataTransfer.files;
    if (files.length > 0) {
        fileInput.files = files;
        handleFileSelect(files[0]);
    }
});

// File Input Change
fileInput.addEventListener('change', (e) => {
    if (e.target.files.length > 0) {
        handleFileSelect(e.target.files[0]);
    }
});

// Kamera öffnen (Mobile)
function openCamera() {
    const input = document.createElement('input');
    input.type = 'file';
    // Kein Accept-Filter - alle Dateien erlauben, PHP prüft später
    input.capture = 'environment'; // Rückkamera
    input.onchange = (e) => {
        if (e.target.files.length > 0) {
            fileInput.files = e.target.files;
            handleFileSelect(e.target.files[0]);
        }
    };
    input.click();
}

// Galerie öffnen (Mobile)
function openGallery() {
    fileInput.click();
}

// Datei-Handling
// ── Bildkomprimierung ────────────────────────────────────────────────────
const COMPRESS_MAX_BYTES = 1.5 * 1024 * 1024;  // 1.5 MB
// Groesste Datei, die der Server annimmt (min. aus upload_max_filesize,
// post_max_size, MAX_FILE_SIZE), seit 4.9.3
const UPLOAD_MAX_BYTES   = <?php echo (int)vbUploadGrenzeBytes(); ?>;
const COMPRESS_MAX_DIM   = 1920;                 // px längste Seite
const COMPRESS_QUALITY   = 0.85;
const COMPRESS_MIN_QUAL  = 0.50;

function formatBytes(bytes) {
    if (bytes < 1024)    return bytes + ' B';
    if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / 1048576).toFixed(2) + ' MB';
}

async function compressImage(file) {
    return new Promise((resolve, reject) => {
        const fr = new FileReader();
        fr.onerror = () => reject(new Error('FileReader-Fehler'));
        fr.onload  = (ev) => {
            const img = new Image();
            img.onerror = () => reject(new Error('Bild konnte nicht geladen werden'));
            img.onload  = () => {
                let width  = img.naturalWidth;
                let height = img.naturalHeight;
                if (width === 0 || height === 0) { reject(new Error('Bildgröße 0')); return; }
                if (width > COMPRESS_MAX_DIM || height > COMPRESS_MAX_DIM) {
                    const ratio = Math.min(COMPRESS_MAX_DIM / width, COMPRESS_MAX_DIM / height);
                    width  = Math.round(width  * ratio);
                    height = Math.round(height * ratio);
                }
                const canvas = document.createElement('canvas');
                canvas.width  = width;
                canvas.height = height;
                const ctx = canvas.getContext('2d');
                if (!ctx) { reject(new Error('Canvas nicht verfügbar')); return; }
                ctx.drawImage(img, 0, 0, width, height);
                // WebP-Support prüfen (Safari-Fallback auf JPEG)
                const testData = canvas.toDataURL('image/webp');
                const format   = testData.startsWith('data:image/webp') ? 'image/webp' : 'image/jpeg';
                let quality = COMPRESS_QUALITY;
                const tryCompress = () => {
                    canvas.toBlob(blob => {
                        if (!blob) { reject(new Error('toBlob lieferte null')); return; }
                        if (blob.size <= COMPRESS_MAX_BYTES || quality <= COMPRESS_MIN_QUAL) {
                            resolve({ blob, format });
                        } else {
                            quality = Math.max(quality - 0.08, COMPRESS_MIN_QUAL);
                            tryCompress();
                        }
                    }, format, quality);
                };
                tryCompress();
            };
            img.src = ev.target.result;
        };
        fr.readAsDataURL(file);
    });
}

function injectCompressedFile(blob, originalName, format) {
    const ext     = format === 'image/webp' ? '.webp' : '.jpg';
    const newFile = new File([blob], originalName.replace(/\.[^/.]+$/, '') + ext, { type: format });
    try {
        const dt = new DataTransfer();
        dt.items.add(newFile);
        fileInput.files = dt.files;
    } catch(e) { console.warn('DataTransfer nicht unterstützt:', e); }
}

// Zuschnitt (4.4.1): rohBild ist die zuletzt AUSGEWAEHLTE Datei - jeder neue
// Zuschnitt beginnt beim Original, nicht beim schon zugeschnittenen Ergebnis.
let rohBild = null;

function bildZuschneiden() {
    if (!rohBild || !window.vsBildZuschnitt) { return; }
    vsBildZuschnitt.oeffnen(rohBild).then(function (blob) {
        if (!blob) { return; }
        const name = (rohBild.name || 'bild').replace(/\.[^/.]+$/, '') + '.jpg';
        const neu  = new File([blob], name, { type: 'image/jpeg' });
        // Ins Formularfeld legen - handleFileSelect tut das nur, wenn es komprimiert
        try {
            const dt = new DataTransfer();
            dt.items.add(neu);
            fileInput.files = dt.files;
        } catch (e) { console.warn('DataTransfer nicht unterstützt:', e); }
        handleFileSelect(neu, true);
    }).catch(function (err) {
        const errDiv = document.getElementById('uploadError');
        errDiv.textContent   = vsT('js_crop_failed', 'Zuschnitt fehlgeschlagen: %s', err.message);
        errDiv.style.display = 'block';
    });
}

function handleFileSelect(file, ausZuschnitt) {
    const allowedTypes      = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'image/heif'];
    const allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif'];
    const errDiv            = document.getElementById('uploadError');
    const infoDiv           = document.getElementById('compressInfo');

    errDiv.style.display  = 'none';
    infoDiv.style.display = 'none';

    const extension   = file.name.split('.').pop().toLowerCase();
    const isValidType = allowedTypes.includes(file.type) || allowedExtensions.includes(extension);

    if (!isValidType) {
        errDiv.textContent   = translations.errorType + ' (' + vsT('js_detected_type', 'erkannt: %s, Endung: .%s', file.type, extension) + ')';
        errDiv.style.display = 'block';
        return;
    }

    // GIF und HEIC werden nicht verkleinert: gegen die Servergrenze pruefen,
    // sonst verwirft der Server das ganze Formular (4.9.3, aus Valu-Basic 2.9.2)
    const unkomprimiert = ['gif', 'heic', 'heif'].includes(extension) || file.type === 'image/gif';
    if ((unkomprimiert || file.size <= COMPRESS_MAX_BYTES) && file.size > UPLOAD_MAX_BYTES) {
        fileInput.value      = '';
        errDiv.textContent   = translations.errorSize + ' (' + formatBytes(file.size) + ')';
        errDiv.style.display = 'block';
        return;
    }

    if (!ausZuschnitt) { rohBild = file; }
    document.getElementById('cropOpen').hidden =
        !(window.vsBildZuschnitt && vsBildZuschnitt.moeglich(rohBild));

    // HEIC: kein Browser-Preview
    if (extension === 'heic' || extension === 'heif') {
        imagePreview.src = 'data:image/svg+xml,%3Csvg xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22 width%3D%22200%22 height%3D%22200%22%3E%3Crect fill%3D%22%23667eea%22 width%3D%22200%22 height%3D%22200%22%2F%3E%3Ctext x%3D%2250%25%22 y%3D%2250%25%22 font-size%3D%2260%22 text-anchor%3D%22middle%22 dy%3D%22.3em%22 fill%3D%22white%22%3E%F0%9F%93%B8%3C%2Ftext%3E%3Ctext x%3D%2250%25%22 y%3D%2275%25%22 font-size%3D%2216%22 text-anchor%3D%22middle%22 fill%3D%22white%22%3EHEIC%3C%2Ftext%3E%3C%2Fsvg%3E';
        imagePreviewContainer.classList.add('active');
        uploadZone.style.display = 'none';
        return;
    }

    const originalSize  = file.size;
    const needsCompress = originalSize > COMPRESS_MAX_BYTES;
    const isGif         = (file.type === 'image/gif' || extension === 'gif');

    // GIF oder unter Limit: direkt Vorschau
    if (isGif || !needsCompress) {
        const reader = new FileReader();
        reader.onload = (ev) => {
            imagePreview.src = ev.target.result;
            imagePreviewContainer.classList.add('active');
            uploadZone.style.display = 'none';
            infoDiv.textContent   = '✓ ' + formatBytes(originalSize) + ' – ' + vsT('js_compress_none', 'keine Komprimierung nötig');
            infoDiv.style.display = 'block';
        };
        reader.readAsDataURL(file);
        return;
    }

    // Komprimierung
    infoDiv.textContent   = '… Komprimiere…';
    infoDiv.style.display = 'block';

    compressImage(file).then(({ blob, format }) => {
        injectCompressedFile(blob, file.name, format);
        const saving = Math.round((1 - blob.size / originalSize) * 100);
        const fmt    = format === 'image/webp' ? 'WebP' : 'JPEG';
        const reader = new FileReader();
        reader.onload = (ev) => {
            imagePreview.src = ev.target.result;
            imagePreviewContainer.classList.add('active');
            uploadZone.style.display = 'none';
        };
        reader.readAsDataURL(blob);
        infoDiv.innerHTML     = '🗜️ <strong>' + formatBytes(originalSize) + '</strong> → <strong>'
                               + formatBytes(blob.size) + '</strong> (−' + saving + '%, ' + fmt + ')';
        infoDiv.style.display = 'block';
    }).catch(err => {
        // Fallback: Original verwenden
        const maxSize = UPLOAD_MAX_BYTES;
        if (file.size > maxSize) {
            fileInput.value      = '';
            errDiv.textContent   = translations.errorSize + ' (' + formatBytes(file.size) + ')';
            errDiv.style.display = 'block';
            return;
        }
        const reader = new FileReader();
        reader.onload = (ev) => {
            imagePreview.src = ev.target.result;
            imagePreviewContainer.classList.add('active');
            uploadZone.style.display = 'none';
        };
        reader.readAsDataURL(file);
        infoDiv.textContent   = '! ' + vsT('js_compress_failed', 'Komprimierung fehlgeschlagen – Original') + ' (' + formatBytes(file.size) + ')';
        infoDiv.style.display = 'block';
    });
}

// Bild entfernen
function removeImage() {
    rohBild = null;
    document.getElementById('cropOpen').hidden = true;
    fileInput.value = '';
    imagePreview.src = '';
    imagePreviewContainer.classList.remove('active');
    uploadZone.style.display = 'block';
    document.getElementById('compressInfo').style.display = 'none';
    document.getElementById('uploadError').style.display  = 'none';
}

// Tastenkombinationen
document.addEventListener('keydown', (e) => {
    // Strg+S / Cmd+S zum Speichern
    if ((e.ctrlKey || e.metaKey) && e.key === 's') {
        e.preventDefault();
        document.getElementById('addForm').submit();
    }
    
    // ESC zum Abbrechen
    if (e.key === 'Escape') {
        vsConfirm(translations.confirmCancel).then(function (ja) {
            if (ja) { window.location.href = 'index.php'; }
        });
    }
});

// ============================================================
// AUTOSAVE – speichert Formularfelder in localStorage (onblur)
// ============================================================
(function() {
    const DRAFT_KEY = 'wert_add_draft';
    const FIELDS = ['name', 'raum_id', 'kategorie_id', 'kaufdatum', 'gelistet_am', 'preis', 'erstellt_von', 'notizen'];

    // Entwurf speichern
    function saveDraft() {
        var draft = { _saved: new Date().toLocaleString('<?php echo vsJsLocale(); ?>') };
        FIELDS.forEach(function(id) {
            var el = document.getElementById(id);
            if (el) draft[id] = el.value;
        });
        try { localStorage.setItem(DRAFT_KEY, JSON.stringify(draft)); } catch(e) {}
    }

    // Entwurf laden
    function loadDraft(draft) {
        FIELDS.forEach(function(id) {
            var el = document.getElementById(id);
            if (el && draft[id] !== undefined) el.value = draft[id];
        });
    }

    // Entwurf löschen
    function clearDraft() {
        try { localStorage.removeItem(DRAFT_KEY); } catch(e) {}
    }

    // Banner anzeigen
    function showBanner(draft) {
        var banner = document.createElement('div');
        banner.id = 'autosave-banner';
        banner.style.cssText = 'background:#fff8e1; border:1px solid #f59e0b; border-radius:10px; padding:14px 20px; margin-bottom:18px; display:flex; align-items:center; gap:14px; flex-wrap:wrap; font-size:14px;';
        banner.setAttribute('role', 'status');
        banner.innerHTML = '<span>💾 <strong>' + vsEsc(vsT('js_draft_found', 'Entwurf vom %s gefunden.', draft._saved)) + '</strong></span>'
            + '<button type="button" id="autosave-restore" style="padding:6px 14px; background:#b45309; color:#fff; border:none; border-radius:6px; cursor:pointer; font-weight:600;">' + vsEsc(vsT('js_restore', 'Wiederherstellen')) + '</button>'
            + '<button type="button" id="autosave-discard" style="padding:6px 14px; background:transparent; border:1px solid #767676; border-radius:6px; cursor:pointer;">' + vsEsc(vsT('js_discard', 'Verwerfen')) + '</button>';
        
        var form = document.getElementById('addForm');
        form.parentNode.insertBefore(banner, form);

        document.getElementById('autosave-restore').addEventListener('click', function() {
            loadDraft(draft);
            banner.remove();
        });
        document.getElementById('autosave-discard').addEventListener('click', function() {
            clearDraft();
            banner.remove();
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        // Prüfen ob Entwurf vorhanden
        try {
            var raw = localStorage.getItem(DRAFT_KEY);
            if (raw) {
                var draft = JSON.parse(raw);
                if (draft.name || draft.notizen) showBanner(draft);
            }
        } catch(e) {}

        // onblur auf alle Felder
        FIELDS.forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.addEventListener('blur', saveDraft);
        });

        // Entwurf löschen wenn Formular erfolgreich abgesendet wird
        document.getElementById('addForm').addEventListener('submit', function() {
            // Umlaute zusammensetzen (NFD -> NFC, z. B. vom iPhone), seit 4.9 / VB 2.7
            this.querySelectorAll('input[type="text"], input:not([type]), textarea').forEach(function(el) {
                if (el.value && el.value.normalize) el.value = el.value.normalize('NFC');
            });
            clearDraft();
        });
    });
})();
</script>

<script src="js/cropper.min.js"></script>
<script src="js/bild_zuschnitt.js"></script>

<!-- Barcode Scanner: Native BarcodeDetector + ZXing Fallback (iOS/Safari) -->
<script src="js/zxing-browser.min.js"></script>
<script>
(function() {
    let stream     = null;
    let animFrame  = null;
    let zxingReader = null;

    function onBarcodeFound(code) {
        stopBarcodeScanner();
        document.getElementById('barcode').value = code;
        const val = code.replace(/[^0-9X]/gi, '').toUpperCase();
        if (val.length >= 8) lookupBarcode(val);
    }

    // ── Native BarcodeDetector: Desktop Chrome / Android ─────────────────
    async function startNativeScanner() {
        const modal = document.getElementById('barcodeScannerModal');
        modal.style.display = 'flex';
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } }
            });
            const video = document.getElementById('barcodeVideo');
            video.srcObject = stream;
            await video.play();
            const detector = new BarcodeDetector({
                formats: ['ean_13', 'ean_8', 'code_128', 'code_39', 'qr_code', 'upc_a', 'upc_e']
            });
            const scan = async () => {
                if (!stream) return;
                try {
                    const codes = await detector.detect(video);
                    if (codes.length > 0) { onBarcodeFound(codes[0].rawValue); return; }
                } catch(e) {}
                animFrame = requestAnimationFrame(scan);
            };
            animFrame = requestAnimationFrame(scan);
        } catch(e) {
            stopBarcodeScanner();
            vsAlert(<?php echo json_encode(t('error_camera_unavailable')); ?>.replace('%s', function () { return e.message; }));
        }
    }


    // ── ZXing: iPhone/iPad, Safari, Firefox (kein BarcodeDetector) ──────
    // Seit 4.9 / VB 2.7. Bis dahin war zxing-browser.min.js geladen, aber
    // unbenutzt, und ohne BarcodeDetector blieb nur die Handeingabe.
    // Das Bundle ist @zxing/library (globales ZXing): decodeFromConstraints
    // liest fortlaufend und ruft den Rueckruf je Bild, reset() gibt die
    // Kamera frei.
    async function startZxingScanner() {
        const modal = document.getElementById('barcodeScannerModal');
        modal.style.display = 'flex';
        const F = ZXing.BarcodeFormat;
        const hints = new Map();
        hints.set(ZXing.DecodeHintType.POSSIBLE_FORMATS,
                  [F.EAN_13, F.EAN_8, F.UPC_A, F.UPC_E, F.CODE_128, F.CODE_39, F.QR_CODE]);
        hints.set(ZXing.DecodeHintType.TRY_HARDER, true);
        const reader = new ZXing.BrowserMultiFormatReader(hints);
        zxingReader = reader;
        try {
            await reader.decodeFromConstraints(
                { video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } } },
                document.getElementById('barcodeVideo'),
                function (result) {
                    // Nur der erste Treffer zaehlt; danach ist zxingReader null.
                    if (result && zxingReader === reader) onBarcodeFound(result.getText());
                }
            );
            // Abgebrochen, waehrend iOS noch nach der Kamera fragte: dann
            // lief die Kamera erst danach an und muss wieder aus.
            if (zxingReader !== reader) { reader.stopContinuousDecode(); reader.reset(); }
        } catch (e) {
            if (zxingReader !== reader) return;   // schon abgebrochen
            // Kamera verweigert oder nicht vorhanden: weiter mit der Handeingabe
            stopBarcodeScanner();
            window.startBarcodeScanner(true);
        }
    }

    window.startBarcodeScanner = function(ohneKamera) {
        // Desktop/Android: native BarcodeDetector (Kamera-Stream)
        if ('BarcodeDetector' in window) {
            startNativeScanner();
            return;
        }
        // Ohne BarcodeDetector die Kamera ueber ZXing (seit 4.9 / VB 2.7).
        // ohneKamera: nach einem Kamerafehler direkt zur Handeingabe.
        if (!ohneKamera && window.ZXing && navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
            startZxingScanner();
            return;
        }
        // iOS/Safari: manuelle Eingabe (Kamera-API zu unzuverlässig)
        // Text aus der Sprachdatei; json_encode liefert die Anfuehrungszeichen
        // mit und maskiert JS-sicher (Muster wie backend/locations.php).
        vsPrompt(<?php echo json_encode(t('barcode_manual_prompt')); ?>, '').then(function (code) {
            if (code && code.trim()) {
                document.getElementById('barcode').value = code.trim();
                const val = code.trim().replace(/[^0-9X]/gi, '').toUpperCase();
                if (val.length >= 8) lookupBarcode(val);
            }
        });
    };

    window.stopBarcodeScanner = function() {
        if (animFrame)   { cancelAnimationFrame(animFrame); animFrame = null; }
        if (stream)      { stream.getTracks().forEach(t => t.stop()); stream = null; }
        if (zxingReader) { try { zxingReader.stopContinuousDecode(); zxingReader.reset(); } catch(e) {} zxingReader = null; }
        const video = document.getElementById('barcodeVideo');
        if (video) video.srcObject = null;
        document.getElementById('barcodeScannerModal').style.display = 'none';
    };

    // Katalognummer (4.9.3): fuer aeltere LPs ohne Barcode. Sucht nur, das
    // Barcode-Feld bleibt unberuehrt; die Nummer landet ueber die Notiz.
    window.lookupKatNrFragen = function() {
        vsPrompt(<?php echo json_encode(t('barcode_catno_prompt')); ?>, '').then(function (k) {
            if (k && k.trim()) lookupBarcode('', k.trim());
        });
    };

    window.lookupBarcode = async function(code, katnr) {
        const clean = String(code || '').replace(/[^0-9X]/gi, '').toUpperCase();
        const res   = document.getElementById('isbn-lookup-result');
        if (katnr && !/\d/.test(katnr)) {
            res.style.display = 'block';
            res.style.background = '#fef2f2'; res.style.borderColor = '#dc2626'; res.style.color = '#991b1b';
            res.textContent = '✗ ' + vsT('js_catno_invalid', 'Bitte eine Katalognummer mit Ziffern eingeben, z. B. SHVL 804.');
            return;
        }
        res.style.display = 'block';
        res.textContent   = '… ' + vsT('js_lookup_searching', 'Produktdaten werden gesucht …');
        res.style.background = '#f0fdf4'; res.style.borderColor = '#16a34a'; res.style.color = '#166534';
        try {
            const r    = await fetch(katnr ? 'barcode_lookup.php?katnr=' + encodeURIComponent(katnr)
                                           : `barcode_lookup.php?code=${clean}`);
            const data = await r.json();
            // Umlaute aus der API zusammensetzen (NFD -> NFC), seit 4.9 / VB 2.7
            for (const k in data) { if (typeof data[k] === 'string' && data[k].normalize) data[k] = data[k].normalize('NFC'); }
            if (!data.found) {
                res.style.background = '#fef2f2'; res.style.borderColor = '#dc2626'; res.style.color = '#991b1b';
                res.textContent = '✗ ' + (data.busy
                    ? vsT('js_lookup_busy', 'MusicBrainz ist gerade ausgelastet – bitte in ein paar Sekunden noch einmal versuchen.')
                    : vsT('js_lookup_none', 'Keine Produktdaten gefunden – bitte manuell eintragen.'));
                return;
            }
            const nameEl  = document.getElementById('name');
            const notesEl = document.getElementById('notizen');
            const dateEl  = document.getElementById('kaufdatum');
            const authEl  = document.getElementById('erstellt_von');
            if (data.name && !nameEl.value) nameEl.value = data.name;
            // Ladenpreis (DNB, seit 4.9) nur in ein leeres Preisfeld bzw. eines mit 0
            const preisEl = document.getElementById('preis');
            if (data.price && preisEl && !(parseFloat(String(preisEl.value).replace(',', '.')) > 0)) preisEl.value = Number(data.price).toFixed(2);
            // Bei Musik ist das Jahr die Veroeffentlichung, nicht der Kauf
            if (data.year && data.type !== 'music') {
                const y = (data.year + '').match(/\d{4}/)?.[0];
                if (y && !dateEl.value) dateEl.value = y + '-01-01';
            }
            if (data.type === 'book' && data.brand && !authEl.value) authEl.value = data.brand;
            // Notizen: description aus API verwenden
            if (data.description && !notesEl.value) {
                notesEl.value = data.description;
            } else if (!notesEl.value) {
                // Fallback: Notizen manuell zusammenbauen
                const lines = [];
                if (data.brand    && data.type === 'book') lines.push(vsT('js_note_author', 'Autor') + ': ' + data.brand);
                if (data.brand    && data.type !== 'book') lines.push(vsT('js_note_brand', 'Marke') + ': ' + data.brand);
                if (data.category) lines.push(vsT('js_note_category', 'Kategorie') + ': ' + data.category);
                if (data.year)     lines.push(vsT('js_note_year', 'Jahr') + ': ' + data.year);
                if (lines.length)  notesEl.value = lines.join('\n');
            }
            if (data.cover) {
                window._isbnCoverUrl = data.cover;
                const src = data.source ? ` <span style="font-size:12px;color:#595959;">(${vsEsc(data.source)})</span>` : '';
                res.innerHTML = `<i class="ti ti-check" style="color:var(--vs-success)"></i> <strong>${vsEsc(data.name)}</strong>${data.brand ? ' – ' + vsEsc(data.brand) : ''}${data.year ? ' (' + vsEsc(data.year) + ')' : ''}${src}<br>
                    <button type="button" onclick="applyISBNCover()" style="background:none; border:none; padding:0; color:#0369a1; font-size:12px; cursor:pointer; text-decoration:underline;"><i class='ti ti-camera' aria-hidden='true'></i> ${vsEsc(vsT('js_lookup_take_image', 'Bild übernehmen'))}</button>`;
            } else {
                const src = data.source ? ` <span style="font-size:12px;color:#595959;">(${vsEsc(data.source)})</span>` : '';
                res.innerHTML = `<i class="ti ti-check" style="color:var(--vs-success)"></i> <strong>${vsEsc(data.name)}</strong>${data.brand ? ' – ' + vsEsc(data.brand) : ''}${data.year ? ' (' + vsEsc(data.year) + ')' : ''}${src}`;
            }
            res.style.background = '#f0fdf4'; res.style.borderColor = '#16a34a'; res.style.color = '#166534';
        } catch(e) {
            res.style.background = '#fef2f2'; res.style.borderColor = '#dc2626'; res.style.color = '#991b1b';
            res.textContent = '! ' + vsT('js_lookup_error', 'Fehler beim Abrufen: %s', e.message);
        }
    };
    window.lookupISBN = window.lookupBarcode;

    window.applyISBNCover = async function() {
        if (!window._isbnCoverUrl) return;
        try {
            // PHP-Proxy umgeht CORS-Beschränkungen externer Bild-URLs
            const r    = await fetch('cover_proxy.php?url=' + encodeURIComponent(window._isbnCoverUrl));
            if (!r.ok) throw new Error('HTTP ' + r.status);
            const blob = await r.blob();
            const file = new File([blob], 'cover.jpg', { type: blob.type });
            const dt   = new DataTransfer();
            dt.items.add(file);
            document.getElementById('bild').files = dt.files;
            document.getElementById('bild').dispatchEvent(new Event('change'));
        } catch(e) {
            vsAlert(<?php echo json_encode(t('error_cover_load')); ?>.replace('%s', function () { return e.message; }));
        }
    };

    document.getElementById('barcode')?.addEventListener('blur', function() {
        const val = this.value.replace(/[^0-9X]/gi, '').toUpperCase();
        if (val.length >= 8) lookupBarcode(val);
    });
})();
</script>

<?php include 'footer_next_page.php'; ?>
<!-- ── Standort Cascading Dropdown ─────────────────────────────────────── -->
<script>
(function () {
    var raumSelect     = document.getElementById('standort_raum');
    var positionSelect = document.getElementById('position_id');
    if (!raumSelect || !positionSelect) return;

    function ladePositionen(raumId, preselectId) {
        positionSelect.innerHTML = '<option value="">' + vsEsc(vsT('js_position_choose', 'Position wählen …')) + '</option>';
        if (!raumId) { positionSelect.disabled = true; return; }
        fetch('ajax/get_positionen.php?raum_id=' + raumId)
            .then(function(r) { return r.json(); })
            .then(function(data) {
                positionSelect.disabled = false;
                data.forEach(function(p) {
                    var opt = document.createElement('option');
                    opt.value = p.id;
                    opt.textContent = p.name;
                    if (preselectId && p.id == preselectId) opt.selected = true;
                    positionSelect.appendChild(opt);
                });
            })
            .catch(function() { positionSelect.disabled = true; });
    }

    raumSelect.addEventListener('change', function() {
        ladePositionen(this.value, null);
    });

    if (raumSelect.value) {
        ladePositionen(raumSelect.value, <?php echo (int)($_POST['position_id'] ?? 0); ?>);
    }
})();
</script>