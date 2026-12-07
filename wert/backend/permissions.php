<?php
/**
 * backend/permissions.php
 * Dynamische Berechtigungsverwaltung – Admin only.
 * Liest aus DB-Tabelle 'permissions', speichert per AJAX.
 */
// Wie alle Verwaltungsseiten ueber backend/config.php (laedt ../config.php,
// ../db.php und backend/lang). Bis 4.9.8 stand hier nur ../db.php: dessen
// require_once 'config.php' fand aus backend/ heraus backend/config.php, noch
// vor dem Sitzungsstart - Backend-Sprache stand dann immer auf de, die Seite
// war mit lang="de" ausgezeichnet, obwohl sie in der Benutzersprache erschien.
require_once __DIR__ . '/config.php';
require_once '../helpers.php';
requireAdmin();

define('PAGE_TITLE', t('perm_page_title'));
$pageTitle = PAGE_TITLE;   // layout/header_next_page.php liest $pageTitle (4.9.5)
$currentPage = basename(__FILE__);
$vsSeiteHatH1 = true;   // eigene h1 unten, Kopf zeigt den Titel als span (WCAG Schritt 3)
include 'layout/header_next_page.php';

// Berechtigungen aus DB laden
$permsBySection = [];
$dbOk = false;
try {
    // id als zweites Kriterium: settings_delete_account (4.3.33) teilt sich
    // sort_order 25 mit settings_password und soll darunter stehen.
    $rows = $pdo->query("SELECT * FROM permissions ORDER BY sort_order ASC, id ASC")->fetchAll();
    // Wirkungslose Schalter nicht anbieten (OWASP-A01-006, db.php)
    $rows = array_values(array_filter($rows, fn($r) => !in_array($r['action_key'], VS_RECHTE_AUSGEBLENDET, true)));
    // install/schema.sql legt die Abschnitte mit deutschen Namen an
    // ("Gegenstände", "Admin-Bereich" ...), die Uebersetzung unten kennt nur
    // die Kurzschluessel - bis 4.3.32 erschienen sie dann als "• GEGENSTäNDE".
    $abschnittAlias = [
        'Gegenstände'        => 'items',
        'Bulk-Aktionen'      => 'bulk',
        'Bilder & Dokumente' => 'media',
        'Export'             => 'export',
        'Einstellungen'      => 'settings',
        'Admin-Bereich'      => 'admin',
        'Schadensfall'       => 'claims',
    ];
    foreach ($rows as $r) {
        $permsBySection[$abschnittAlias[$r['section']] ?? $r['section']][] = $r;
    }
    $dbOk = true;
} catch (PDOException $e) {
    $dbError = $e->getMessage();
}

$sectionIcons = [
    'items'    => ['icon' => '<i class="ti ti-package"></i>',  'label' => 'perm_group_items'],
    'bulk'     => ['icon' => '<i class="ti ti-checkbox"></i>', 'label' => 'perm_group_bulk'],
    'media'    => ['icon' => '<i class="ti ti-camera"></i>',   'label' => 'perm_group_media'],
    'export'   => ['icon' => '<i class="ti ti-upload"></i>',   'label' => 'perm_group_export'],
    'settings' => ['icon' => '<i class="ti ti-settings"></i>', 'label' => 'perm_group_settings'],
    'claims'   => ['icon' => '<i class="ti ti-alert-triangle"></i>', 'label' => 'perm_group_claims'],
    'admin'    => ['icon' => '<i class="ti ti-key"></i>',      'label' => 'perm_group_admin'],
];

// Übersetzungs-Map: action_key → lang-Key
$actionLabelMap = [
    'items_view'       => 'perm_act_items_view',
    'items_search'     => 'perm_act_items_search',
    'items_add'        => 'perm_act_items_add',
    'items_edit'       => 'perm_act_items_edit',
    'items_delete'     => 'perm_act_items_delete',
    'items_hide'       => 'perm_act_items_hide',
    'items_value'      => 'perm_act_items_value',
    'bulk_delete'      => 'perm_act_bulk_delete',
    'bulk_hide'        => 'perm_act_bulk_hide',
    'bulk_update'      => 'perm_act_bulk_update',
    'media_view'       => 'perm_act_media_view',
    'media_upload'     => 'perm_act_media_upload',
    'media_delete'     => 'perm_act_media_delete',
    'docs_view'        => 'perm_act_docs_view',
    'docs_upload'      => 'perm_act_docs_upload',
    'docs_delete'      => 'perm_act_docs_delete',
    'export_pdf'       => 'perm_act_export_pdf',
    'export_csv'       => 'perm_act_export_csv',
    'export_html'      => 'perm_act_export_html',
    'export_insurance' => 'perm_act_export_insurance',
    'export_qr'        => 'perm_act_export_qr',
    'settings_theme'   => 'perm_act_settings_theme',
    'settings_lang'    => 'perm_act_settings_lang',
    'settings_columns' => 'perm_act_settings_columns',
    'settings_password'=> 'perm_act_settings_password',
    'settings_delete_account' => 'perm_act_settings_delete_account',
    'claims_view'      => 'perm_act_claims_view',
    'claims_manage'    => 'perm_act_claims_manage',
    'admin_users'      => 'perm_act_admin_users',
    'admin_categories' => 'perm_act_admin_categories',
    'admin_locations'  => 'perm_act_admin_locations',
    'admin_logs'       => 'perm_act_admin_logs',
    'admin_log'        => 'perm_act_admin_logs', // so heisst der Schluessel in install/schema.sql
    'admin_backup'     => 'perm_act_admin_backup',
    'admin_permissions'=> 'perm_act_admin_permissions',
    'admin_restore'    => 'perm_act_admin_restore',
];

$csrfToken = Security::generateCSRFToken();
?>

<main class="backend-main">
<div class="backend-content">

    <div class="vs-page-header" style="margin-bottom:var(--vs-sp-6);">
        <h1><i class="ti ti-shield-lock"></i> <?php echo t('perm_page_heading'); ?></h1>
        <p style="color:#666; margin-top:4px;"><?php echo t('perm_checkbox_hint'); ?> <?php echo t('perm_admin_fixed_note'); ?></p>
    </div>

    <style>
        .perm-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
            background: var(--vs-surface);
            border-radius: var(--vs-r-lg);
            overflow: hidden;
            box-shadow: var(--vs-shadow-resting);
        }
        .perm-table thead tr {
            background: var(--vs-accent);
            color: var(--vs-surface);
        }
        .perm-table thead th {
            padding: 14px 18px;
            text-align: center;
            font-weight: 600;
            font-size: 13px;
            letter-spacing: 0.3px;
        }
        .perm-table thead th:first-child { text-align: left; }
        .perm-table tbody tr {
            border-bottom: 1px solid var(--vs-border);
            transition: background 0.15s;
        }
        .perm-table tbody tr:hover { background: var(--vs-accent-light); }
        .perm-table tbody tr.section-header { background: var(--vs-accent-light); }
        .perm-table tbody tr.section-header td {
            padding: 10px 18px;
            font-weight: 700;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: var(--vs-accent-on-light);   /* auf --vs-accent-light, Midnight 3,76:1 mit --vs-accent */
        }
        .perm-table tbody td {
            padding: 11px 18px;
            vertical-align: middle;
        }
        .perm-table tbody td:not(:first-child) { text-align: center; }
        .perm-label {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .perm-icon { font-size: 16px; width: 24px; text-align: center; }
        .perm-section-note {
            display: block;
            margin-top: 2px;
            font-weight: 400;
            font-size: 12px;
            text-transform: none;
            letter-spacing: 0;
            color: var(--vs-text);
        }
        .perm-cell-note {
            display: block;
            margin-top: 2px;
            font-size: 12px;
            color: var(--vs-text);
        }

        /* Checkbox-Styling */
        .perm-check {
            appearance: none;
            -webkit-appearance: none;
            width: 22px;
            height: 22px;
            border-radius: var(--vs-r-sm);
            border: 2px solid var(--vs-border);
            cursor: pointer;
            position: relative;
            display: inline-block;
            vertical-align: middle;
            transition: all 0.15s;
        }
        .perm-check:checked {
            border-color: var(--vs-success);
            background: var(--vs-success);
        }
        .perm-check:checked::after {
            content: '';
            position: absolute;
            left: 5px;
            top: 2px;
            width: 8px;
            height: 12px;
            border: 2px solid var(--vs-surface);
            border-top: none;
            border-left: none;
            transform: rotate(45deg);
        }
        .perm-check:disabled {
            cursor: default;
            opacity: 0.6;
        }
        /* Feste Kaestchen (seit 4.9.3): volle Farbe plus Schloss. Bis 4.9.2
           waren sie nur blass (opacity 0.55) - ein fester Haken sah aus wie
           "nicht gesetzt" (Rueckmeldung 17.11.2026). */
        .perm-check.locked {
            cursor: not-allowed;
            opacity: 1;
        }
        .perm-check.locked:not(:checked) {
            background: var(--vs-surface-2);
            border-color: var(--vs-border-strong);
        }
        .perm-lockbox {
            position: relative;
            display: inline-block;
            line-height: 0;
        }
        .perm-lock {
            position: absolute;
            right: -9px;
            bottom: -7px;
            font-size: 13px;
            line-height: 1;
            padding: 1px;
            border-radius: 50%;
            background: var(--vs-surface);
            color: var(--vs-text-muted);
            pointer-events: none;
        }
        .perm-check.saving {
            border-color: var(--vs-warning);
            background: var(--vs-warning);
            animation: pulse 0.6s ease-in-out infinite alternate;
        }
        @keyframes pulse { from { opacity: 1; } to { opacity: 0.5; } }
        .perm-check.error {
            border-color: var(--vs-danger);
            background: var(--vs-danger);
        }

        /* Rollen-Badges */
        .role-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: var(--vs-r-pill);
            font-weight: 600;
            font-size: 13px;
        }
        .role-admin  { background: var(--vs-danger-light); color: var(--vs-danger-text); }
        .role-editor { background: var(--vs-accent-light); color: var(--vs-accent-on-light); }  /* Midnight 3,76:1 mit --vs-accent (Schritt 7) */
        .role-read   { background: var(--vs-success-light); color: var(--vs-success-text); }

        /* Toast */
        #perm-toast {
            position: fixed;
            bottom: 24px;
            right: 24px;
            background: var(--vs-success);
            color: var(--vs-surface);
            padding: 12px 20px;
            border-radius: var(--vs-r-lg);
            font-size: 14px;
            font-weight: 600;
            box-shadow: var(--vs-shadow-hovered);
            opacity: 0;
            transform: translateY(10px);
            transition: all 0.3s;
            z-index: 9999;
            pointer-events: none;
        }
        #perm-toast.show {
            opacity: 1;
            transform: translateY(0);
        }
        #perm-toast.error { background: var(--vs-danger); }

        .install-hint {
            background: var(--vs-warning-light);
            border: 1px solid var(--vs-warning);
            border-radius: var(--vs-r-lg);
            padding: 16px 20px;
            margin-bottom: 24px;
            font-size: 14px;
            color: var(--vs-warning-text);
        }
        .install-hint a { color: var(--vs-warning-text); font-weight: 600; }
    </style>

    <?php if (!$dbOk): ?>
    <div class="install-hint">
        <i class="ti ti-alert-triangle" style="color:var(--vs-warning);"></i> Die Tabelle <code>permissions</code> wurde noch nicht angelegt.
        Bitte zuerst <a href="../permissions_install.php">permissions_install.php</a> ausführen.
        <br><small style="opacity:.7">Fehler: <?php echo htmlspecialchars($dbError ?? ''); ?></small>
    </div>
    <?php else: ?>

    <!-- Rollen-Erklärung -->
    <div style="display:flex; gap:12px; margin-bottom:24px; flex-wrap:wrap;">
        <div class="role-badge role-admin"><i class="ti ti-key"></i> <?php echo t('perm_admin_full_access_badge'); ?></div>
        <div class="role-badge role-editor"><i class="ti ti-pencil"></i> <?php echo t('perm_editor_badge'); ?></div>
        <div class="role-badge role-read"><i class="ti ti-eye"></i> <?php echo t('perm_reader_badge'); ?></div>
    </div>

    <div style="overflow-x:auto; -webkit-overflow-scrolling:touch;" tabindex="0" role="region" aria-label="<?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?>">
    <table class="perm-table" style="min-width:480px;">
        <thead>
            <tr>
                <th style="width:46%; text-align:left;"><?php echo t('perm_col_action'); ?></th>
                <th style="width:18%;"><i class="ti ti-key"></i> <?php echo t('perm_col_admin'); ?></th>
                <th style="width:18%;"><i class="ti ti-pencil"></i> <?php echo t('perm_col_editor'); ?></th>
                <th style="width:18%;"><i class="ti ti-eye"></i> <?php echo t('perm_col_reader'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($permsBySection as $section => $items): ?>
            <tr class="section-header">
                <td colspan="4">
                    <?php $si = $sectionIcons[$section] ?? null; echo ($si ? $si['icon'] . ' ' . htmlspecialchars(t($si['label'])) : '• ' . htmlspecialchars(strtoupper($section))); ?>
                    <?php // Die Zeilen hier sind fuer Editor/Leser gesperrt (locked_for), weil
                          // requireBackendAccess() nur Admins hineinlaesst. Ohne sichtbaren
                          // Hinweis las sich das als "nicht vergeben" (Meldung 11.2026). ?>
                    <?php if ($section === 'admin'): ?>
                    <span class="perm-section-note"><?php echo htmlspecialchars(t('perm_admin_area_note'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php foreach ($items as $p):
                $lockedArr = array_filter(array_map('trim', explode(',', $p['locked_for'] ?? '')));
                $editLocked = in_array('edit', $lockedArr);
                $readLocked = in_array('read', $lockedArr);
            ?>
            <tr>
                <td>
                    <div class="perm-label">
                        <span class="perm-icon"><?php echo $p['icon']; ?></span>
                        <?php $lk = $actionLabelMap[$p['action_key']] ?? null; echo htmlspecialchars($lk ? t($lk) : $p['label']); ?>
                    </div>
                </td>
                <!-- Admin: immer gesetzt, immer disabled -->
                <td>
                    <?php $permName = $lk ? t($lk) : $p['label']; ?>
                    <?php if ($p['action_key'] === 'admin_users' && hatSuperAdmin()
                              && !getSuperAdminSetting('sa_users_allowed', false)): ?>
                    <?php // backend/users.php laesst nur den SuperAdmin hinein, wenn es auf
                          // der Instanz einen gibt und er Admins nicht freigegeben hat
                          // (darfBenutzerVerwalten(), Schalter in superadmin.php). Bis 4.9.1
                          // stand hier trotzdem ein Haken - die Tabelle versprach, was die
                          // Seite verweigerte. ?>
                    <span class="perm-lockbox"><input type="checkbox" class="perm-check locked" disabled
                           aria-describedby="perm-sa-only"
                           aria-label="<?php echo htmlspecialchars($permName . ' – ' . t('perm_col_admin'), ENT_QUOTES, 'UTF-8'); ?>"><i class="ti ti-lock perm-lock" aria-hidden="true"></i></span>
                    <span id="perm-sa-only" class="perm-cell-note"><?php echo htmlspecialchars(t('perm_admin_superadmin_only'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php else: ?>
                    <span class="perm-lockbox"><input type="checkbox" class="perm-check locked" checked disabled
                           title="<?php echo htmlspecialchars(t('perm_admin_full_access'), ENT_QUOTES, 'UTF-8'); ?>"
                           aria-label="<?php echo htmlspecialchars($permName . ' – ' . t('perm_col_admin'), ENT_QUOTES, 'UTF-8'); ?>"><i class="ti ti-lock perm-lock" aria-hidden="true"></i></span>
                    <?php endif; ?>
                </td>
                <!-- Editor -->
                <td>
                    <?php if ($editLocked): ?><span class="perm-lockbox"><?php endif; ?><input type="checkbox"
                           class="perm-check <?php echo $editLocked ? 'locked' : 'editable'; ?>"
                           data-key="<?php echo htmlspecialchars($p['action_key']); ?>"
                           data-role="edit"
                           aria-label="<?php echo htmlspecialchars($permName . ' – ' . t('perm_col_editor'), ENT_QUOTES, 'UTF-8'); ?>"
                           <?php echo $p['edit_can'] ? 'checked' : ''; ?>
                           <?php echo $editLocked ? 'disabled title="' . htmlspecialchars(t('perm_locked'), ENT_QUOTES, 'UTF-8') . '"' : ''; ?>><?php if ($editLocked): ?><i class="ti ti-lock perm-lock" aria-hidden="true"></i></span><?php endif; ?>
                </td>
                <!-- Leser -->
                <td>
                    <?php if ($readLocked): ?><span class="perm-lockbox"><?php endif; ?><input type="checkbox"
                           class="perm-check <?php echo $readLocked ? 'locked' : 'editable'; ?>"
                           data-key="<?php echo htmlspecialchars($p['action_key']); ?>"
                           data-role="read"
                           aria-label="<?php echo htmlspecialchars($permName . ' – ' . t('perm_col_reader'), ENT_QUOTES, 'UTF-8'); ?>"
                           <?php echo $p['read_can'] ? 'checked' : ''; ?>
                           <?php echo $readLocked ? 'disabled title="' . htmlspecialchars(t('perm_locked'), ENT_QUOTES, 'UTF-8') . '"' : ''; ?>><?php if ($readLocked): ?><i class="ti ti-lock perm-lock" aria-hidden="true"></i></span><?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div><!-- /.overflow-x:auto -->

    <?php endif; ?>

</div>
</main>

<div id="perm-toast" role="status" aria-live="polite"></div>

<script>
const PERM_FEHLER = <?php echo json_encode(array_combine(
    ['perm_err_access', 'perm_err_request', 'perm_err_params', 'perm_err_action', 'perm_err_locked', 'perm_err_db'],
    array_map('t', ['perm_err_access', 'perm_err_request', 'perm_err_params', 'perm_err_action', 'perm_err_locked', 'perm_err_db'])
), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE); ?>;

(function() {
    const CSRF = <?php echo json_encode($csrfToken); ?>;
    const toast = document.getElementById('perm-toast');
    let toastTimer;

    // Symbol per DOM, Text per textContent: bis 4.5.2 kam das <i>-Symbol als
    // HTML-Zeichenkette herein und erschien als Klartext in der Meldung.
    function showToast(msg, isError = false) {
        clearTimeout(toastTimer);
        const icon = document.createElement('i');
        icon.className = 'ti ' + (isError ? 'ti-circle-x' : 'ti-circle-check');
        icon.setAttribute('aria-hidden', 'true');
        toast.replaceChildren(icon, document.createTextNode(' ' + msg));
        toast.className = 'show' + (isError ? ' error' : '');
        toastTimer = setTimeout(() => { toast.className = ''; }, 2500);
    }

    document.querySelectorAll('.perm-check.editable').forEach(cb => {
        cb.addEventListener('change', function() {
            const key   = this.dataset.key;
            const role  = this.dataset.role;
            const value = this.checked ? 1 : 0;
            const orig  = !this.checked; // vorheriger Zustand

            // Visuell: saving-State
            this.classList.add('saving');
            this.disabled = true;

            const fd = new FormData();
            fd.append('csrf_token', CSRF);
            fd.append('action_key', key);
            fd.append('role',       role);
            fd.append('value',      value);

            fetch('../ajax_permissions.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(data => {
                    this.classList.remove('saving');
                    this.disabled = false;
                    if (data.ok) {
                        showToast(<?php echo json_encode(t('perm_toast_saved')); ?>);
                    } else {
                        // Rollback
                        this.checked = orig;
                        this.classList.add('error');
                        setTimeout(() => this.classList.remove('error'), 1200);
                        // Text in der Sprache dieser Seite (6d): die Antwort von ajax_permissions.php
                        // kaeme in der Benutzersprache, die Verwaltung ist bei fr usw. englisch
                        showToast((data.error_key && PERM_FEHLER[data.error_key]) || data.error || <?php echo json_encode(t('perm_toast_error')); ?>, true);
                    }
                })
                .catch(() => {
                    this.classList.remove('saving');
                    this.disabled = false;
                    this.checked = orig;
                    showToast(<?php echo json_encode(t('perm_toast_connection')); ?>, true);
                });
        });
    });
})();
</script>

<?php include 'layout/footer_next_page.php'; ?>
