<?php
/**
 * Restore Management
 * backend/restore.php
 *
 * Stellt ein Backup wieder her:
 * - DB-Restore: SQL-Dump einlesen und einspielen
 * - Dateien-Restore: ZIP entpacken nach /upload/ und /documents/
 *
 * Sicherheit:
 * - Nur Admin-Zugriff
 * - CSRF-Schutz
 * - Nur Dateien aus BACKUP_DIR erlaubt (Path-Traversal-Schutz)
 * - Bestätigungspflicht vor Überschreiben
 */

require_once __DIR__ . '/config.php';
requireBackendAccess();

if (!function_exists('esc')) {
    require_once __DIR__ . '/../helpers.php';
}
require_once __DIR__ . '/../helpers_datenuebernahme.php';
require_once __DIR__ . '/migration_runner.php';

// Restore nur wenn SuperAdmin-Einstellung erlaubt
if (!isSuperAdmin() && !getSuperAdminSetting('sa_restore_allowed', true)) {
    header('Location: /backend/backup.php');
    exit;
}

define('PAGE_TITLE', 'Restore - ValuSafe');

$message = '';
$error   = '';
$step    = 'select'; // 'select' | 'confirm' | 'done'

// ── Hilfsfunktionen ─────────────────────────────────────────────────────────

function validateBackupFile(string $filename): string|false {
    $filename = basename($filename); // Path-Traversal-Schutz
    $filepath = BACKUP_DIR . $filename;
    if (!file_exists($filepath)) return false;
    $real = realpath($filepath);
    $base = realpath(BACKUP_DIR);
    if (!$real || !$base || strpos($real, $base) !== 0) return false;
    return $filepath;
}

function isDbBackup(string $filename): bool {
    return str_starts_with($filename, 'database_') && str_ends_with($filename, '.sql');
}

function isFilesBackup(string $filename): bool {
    return (str_starts_with($filename, 'files_') || str_starts_with($filename, 'php_'))
        && str_ends_with($filename, '.zip');
}

// ── Schritt 2: Bestätigung empfangen → Restore ausführen ────────────────────

if (isset($_POST['do_restore'])) {
    validateRequest();

    $filename = basename($_POST['filename'] ?? '');
    $filepath = validateBackupFile($filename);

    if (!$filepath) {
        $error = esc(t('rs_file_invalid'));
    } elseif (isDbBackup($filename)) {

        // ── DB-Restore ──────────────────────────────────────────────────────
        try {
            $sql = file_get_contents($filepath);
            if ($sql === false) throw new Exception(t('rs_sql_unreadable'));

            // Zerlegen mit helpers_datenuebernahme.php. Der fruehere Zerleger
            // hier kannte kein \' (so quotet PDO ein Hochkomma): Ein Wert wie
            // "Kinder's Rad" verschob alle folgenden Grenzen, mehrere INSERTs
            // scheiterten, der Fehler stand nur im Log (bis 4.4.1).
            // Seit 4.6 vorher pruefen (OWASP-A06-001): nur, was backup.php
            // schreibt, nur bekannte Tabellen; Benutzer, SuperAdmin-
            // Einstellungen und Sicherheitsprotokoll nur als SuperAdmin.
            $pruefung = vsRestorePruefen($sql, isSuperAdmin());
            if (!$pruefung['ok']) {
                Security::logSecurityEvent('db_restore_rejected', [
                    'file'        => $filename,
                    'unzulaessig' => $pruefung['unzulaessig'],
                ]);
                throw new Exception(t('rs_not_valusafe')
                    . ($pruefung['unzulaessig'] ? ' ' . sprintf(t('rs_first'), $pruefung['unzulaessig'][0]) : ''));
            }
            $statements = $pruefung['ausfuehren'];

            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            $pdo->exec('SET NAMES utf8mb4');

            $executed = 0;
            $failed   = 0;
            foreach ($statements as $stmt) {
                try {
                    $pdo->exec($stmt);
                    $executed++;
                } catch (PDOException $e) {
                    // Einzelfehler loggen aber weitermachen - und melden
                    $failed++;
                    error_log('Restore SQL Fehler: ' . $e->getMessage() . ' → ' . substr($stmt, 0, 80));
                }
            }

            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

            // Eine Sicherung von vor dem letzten Update hat das alte Schema.
            // Die Migrationen bringen es auf den Stand dieser Version; was die
            // Sicherung schon hatte, steht in ihrer schema_migrations.
            $lauf = vsMigrationenAusfuehren($pdo, __DIR__ . '/migrations', false);
            $migriert = count(array_filter($lauf['report'], fn($m) => $m['status'] === 'applied'));

            Security::logSecurityEvent('db_restored', [
                'file'     => $filename,
                'executed' => $executed,
                'uebersprungen' => $pruefung['uebersprungen'],
            ]);

            // Texte uebersetzt (WCAG 3.1.2, 4.9.9)
            $message = "<i class='ti ti-circle-check' style='color:var(--vs-success);' aria-hidden='true'></i> "
                     . sprintf(esc(t('rs_db_restored')), '<strong>' . esc($filename) . '</strong>', (int)$executed)
                     . ($failed ? ', <strong>' . esc(sprintf(t('rs_n_failed'), (int)$failed)) . '</strong>' : '')
                     . ($migriert ? ', ' . esc(sprintf(t('rs_n_migrated'), (int)$migriert)) : '') . '.'
                     . ($pruefung['uebersprungen'] ? ' ' . esc(sprintf(t('rs_skipped'), implode(', ', $pruefung['uebersprungen']))) . (isSuperAdmin() ? '' : ' ' . esc(t('rs_skipped_hint'))) : '');
            $step    = 'done';

        } catch (Exception $e) {
            $error = '<i class="ti ti-circle-x" style="color:var(--vs-danger);" aria-hidden="true"></i> ' . esc(sprintf(t('rs_db_failed'), $e->getMessage()));
        }

    } elseif (isFilesBackup($filename)) {

        // ── Dateien-Restore ─────────────────────────────────────────────────
        try {
            $zip = new ZipArchive();
            if ($zip->open($filepath) !== true) throw new Exception(t('rs_zip_unopenable'));

            $baseDir  = realpath(__DIR__ . '/../');
            $extracted = 0;
            $skipped   = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);

                // Nur flach unter upload/, upload/avatars/ und documents/, nur
                // Bild- und Belegendungen. Bis 4.4.1 liess die Pruefung
                // "upload/../../x" durch, wenn der Zielordner noch nicht
                // existierte (realpath war dann false).
                $relativ = vsUebernahmeZipZiel((string)$name);
                if ($relativ === null) {
                    if (!str_ends_with((string)$name, '/')) $skipped++;
                    continue;
                }

                $target = $baseDir . '/' . $relativ;
                $targetDir = dirname($target);

                if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);

                $data = $zip->getFromIndex($i);
                if ($data !== false) {
                    file_put_contents($target, $data);
                    $extracted++;
                }
            }
            $zip->close();

            Security::logSecurityEvent('files_restored', [
                'file'      => $filename,
                'extracted' => $extracted,
            ]);

            $message = "<i class='ti ti-circle-check' style='color:var(--vs-success);' aria-hidden='true'></i> "
                     . sprintf(esc(t('rs_files_restored')), '<strong>' . esc($filename) . '</strong>', (int)$extracted)
                     . ($skipped ? ', ' . esc(sprintf(t('rs_n_skipped'), (int)$skipped)) : '') . '.';
            $step    = 'done';

        } catch (Exception $e) {
            $error = '<i class="ti ti-circle-x" style="color:var(--vs-danger);" aria-hidden="true"></i> ' . esc(sprintf(t('rs_files_failed'), $e->getMessage()));
        }

    } else {
        $error = '<i class="ti ti-circle-x" style="color:var(--vs-danger);" aria-hidden="true"></i> ' . esc(t('rs_unknown_type'));
    }
}

// ── Schritt 1: Bestätigung anfordern ────────────────────────────────────────

if (isset($_POST['request_restore']) && $step === 'select') {
    validateRequest();
    $filename = basename($_POST['filename'] ?? '');
    if (validateBackupFile($filename)) {
        $step = 'confirm';
    } else {
        $error = '<i class="ti ti-circle-x" style="color:var(--vs-danger);" aria-hidden="true"></i> ' . esc(t('rs_file_missing'));
    }
}

// ── Backup-Dateien auflisten ─────────────────────────────────────────────────

$backups = [];
if (is_dir(BACKUP_DIR)) {
    $ignore = ['cron.log', '.htaccess', 'admin_email.txt', 'backup_config.json'];
    foreach (glob(BACKUP_DIR . '*') as $file) {
        if (!is_file($file)) continue;
        $name = basename($file);
        if (in_array($name, $ignore)) continue;
        if (!isDbBackup($name) && !isFilesBackup($name)) continue;
        $backups[] = [
            'filename' => $name,
            'size'     => filesize($file),
            'modified' => filemtime($file),
            'age_days' => (int)floor((time() - filemtime($file)) / 86400),
        ];
    }
}
usort($backups, fn($a, $b) => $b['modified'] - $a['modified']);

$confirmFile = basename($_POST['filename'] ?? '');

$pageTitle = 'Restore';
include 'layout/header_next_page.php';
?>

<style>
.restore-table { width: 100%; border-collapse: collapse; margin-top: 12px; }
.restore-table th { padding: 10px 12px; text-align: left; font-size: 12px; font-weight: 600;
    text-transform: uppercase; letter-spacing: .04em; border-bottom: 2px solid rgba(0,0,0,0.08); color: var(--vs-text-muted); }
.restore-table td { padding: 10px 12px; border-bottom: 1px solid rgba(0,0,0,0.05); font-size: 14px; vertical-align: middle; }
.restore-table tr:last-child td { border-bottom: none; }
.restore-table tr:hover td { background: rgba(0,0,0,0.02); }

.warning-box {
    background: var(--vs-warning-light); border: 2px solid var(--vs-warning); border-radius: 12px;
    padding: 20px 24px; margin-bottom: 24px;
}
.warning-box h3 { margin: 0 0 8px; color: var(--vs-warning-text); }
.warning-box p  { margin: 0; color: var(--vs-warning-text); font-size: 14px; }

.confirm-box {
    background: var(--vs-surface); border: 2px solid var(--vs-danger); border-radius: 16px;
    padding: 32px; max-width: 560px; margin: 0 auto;
    box-shadow: 0 8px 32px rgba(0,0,0,0.12);
}
.confirm-box h3 { margin: 0 0 12px; color: var(--vs-danger); }
.confirm-box .filename {
    background: var(--vs-surface-2); border-radius: 8px; padding: 10px 14px;
    font-family: monospace; font-size: 13px; color: var(--vs-text-muted);
    margin: 12px 0 20px; word-break: break-all;
}
</style>

<main class="backend-main">
<div style="display:flex; align-items:center; gap:12px; margin-bottom:24px;">
    <a href="backup.php" class="vs-btn vs-btn-secondary"><span aria-hidden="true">←</span> <?php echo htmlspecialchars(t('rs_to_backup'), ENT_QUOTES, 'UTF-8'); ?></a>
    <h2 style="margin:0; border:none; padding:0;"><span aria-hidden="true">♻️</span> <?php echo htmlspecialchars(t('rs_title'), ENT_QUOTES, 'UTF-8'); ?></h2>
</div>

<?php if ($message): ?>
<div role="status" style="background:var(--vs-success-light); border:1px solid var(--vs-success); border-radius:12px; padding:16px 20px; margin-bottom:20px; color:var(--vs-success-text); font-size:15px;">
    <?php echo $message; ?>
    <div style="margin-top:12px;">
        <a href="backup.php" class="vs-btn vs-btn-primary"><span aria-hidden="true">←</span> <?php echo htmlspecialchars(t('rs_back_to_backup'), ENT_QUOTES, 'UTF-8'); ?></a>
        <a href="../index.php" class="vs-btn vs-btn-secondary" style="margin-left:8px;"><?php echo htmlspecialchars(t('rs_to_overview'), ENT_QUOTES, 'UTF-8'); ?></a>
    </div>
</div>
<?php endif; ?>

<?php if ($error): ?>
<div role="alert" style="background:#fee2e2; border:1px solid #fca5a5; border-radius:12px; padding:16px 20px; margin-bottom:20px; color:var(--vs-danger); font-size:15px;">
    <?php echo $error; ?>
</div>
<?php endif; ?>

<?php if ($step === 'confirm'): ?>

<!-- ── Bestätigungsdialog ──────────────────────────────────────────────── -->
<div class="confirm-box">
    <h3><i class="ti ti-alert-triangle" style="color:var(--vs-warning);"></i> <?php echo htmlspecialchars(t('rs_confirm_title'), ENT_QUOTES, 'UTF-8'); ?></h3>
    <p style="color: var(--vs-text-muted); font-size:14px; margin:0 0 8px;">
        <?php echo sprintf(htmlspecialchars(t('rs_confirm_text'), ENT_QUOTES, 'UTF-8'), '<strong>' . htmlspecialchars(t('rs_irreversible'), ENT_QUOTES, 'UTF-8') . '</strong>'); ?>
    </p>
    <div class="filename"><?php echo esc($confirmFile); ?></div>

    <?php if (isDbBackup($confirmFile)): ?>
    <div style="background:var(--vs-danger-light); border-radius:8px; padding:12px 14px; margin-bottom:20px; font-size:13px; color:#7f1d1d;">
        <i class="ti ti-alert-triangle" style="color:var(--vs-warning);"></i> <strong><?php echo htmlspecialchars(t('rs_warn_db_title'), ENT_QUOTES, 'UTF-8'); ?></strong> <?php echo htmlspecialchars(t('rs_warn_db_text'), ENT_QUOTES, 'UTF-8'); ?>
    </div>
    <?php elseif (isFilesBackup($confirmFile)): ?>
    <div style="background:var(--vs-danger-light); border-radius:8px; padding:12px 14px; margin-bottom:20px; font-size:13px; color:#7f1d1d;">
        <i class="ti ti-alert-triangle" style="color:var(--vs-warning);"></i> <strong><?php echo htmlspecialchars(t('rs_warn_files_title'), ENT_QUOTES, 'UTF-8'); ?></strong> <?php echo htmlspecialchars(t('rs_warn_files_text'), ENT_QUOTES, 'UTF-8'); ?>
    </div>
    <?php endif; ?>

    <p style="font-size:14px; color: var(--vs-text-muted); margin:0 0 20px;">
        <?php echo htmlspecialchars(t('rs_recommend'), ENT_QUOTES, 'UTF-8'); ?>
    </p>

    <div style="display:flex; gap:12px;">
        <form method="POST">
            <?php echo Security::getCSRFInput(); ?>
            <input type="hidden" name="do_restore" value="1">
            <input type="hidden" name="filename" value="<?php echo esc($confirmFile); ?>">
            <button type="submit" class="vs-btn vs-btn-secondary"
                    style="background:var(--vs-danger); color: #fff; border-color:var(--vs-danger); padding:10px 24px; font-weight:600;">
                <i class="ti ti-alert-triangle" aria-hidden="true"></i> <?php echo htmlspecialchars(t('rs_do_restore'), ENT_QUOTES, 'UTF-8'); ?>
            </button>
        </form>
        <a href="restore.php" class="vs-btn vs-btn-secondary" style="padding:10px 24px;"><?php echo htmlspecialchars(t('btn_cancel'), ENT_QUOTES, 'UTF-8'); ?></a>
    </div>
</div>

<?php elseif ($step === 'select'): ?>

<!-- ── Daten aus einer frueheren Version (4.5) ────────────────────────────── -->
<a href="datenuebernahme.php" class="vs-uebernahme-link"
   style="display:flex; gap:14px; align-items:center; text-decoration:none; background:var(--vs-surface); border:1px solid var(--vs-border-strong); border-radius:16px; padding:18px 22px; margin-bottom:24px; color:var(--vs-text);">
    <i class="ti ti-database-import" aria-hidden="true" style="font-size:28px; color:var(--vs-accent);"></i>
    <span>
        <strong style="display:block; font-size:16px;"><?php echo t('takeover_title'); ?></strong>
        <span style="font-size:14px; color:var(--vs-text-muted);"><?php echo t('takeover_menu_hint'); ?></span>
    </span>
</a>

<!-- ── Warnhinweis ────────────────────────────────────────────────────────── -->
<div class="warning-box">
    <h3><i class="ti ti-alert-triangle" style="color:var(--vs-warning);"></i> <?php echo htmlspecialchars(t('rs_important'), ENT_QUOTES, 'UTF-8'); ?></h3>
    <p><?php echo htmlspecialchars(t('rs_important_text'), ENT_QUOTES, 'UTF-8'); ?></p>
</div>

<!-- ── Backup-Liste ───────────────────────────────────────────────────────── -->
<div style="background: var(--vs-surface); border:1px solid rgba(0,0,0,0.08); border-radius:16px; padding:24px; box-shadow:0 2px 12px rgba(0,0,0,0.05);">
    <h3 style="margin:0 0 16px;"><?php echo htmlspecialchars(t('rs_available'), ENT_QUOTES, 'UTF-8'); ?></h3>

    <?php if (empty($backups)): ?>
    <p style="text-align:center; color:var(--vs-text-muted); padding:30px;">
        <?php echo htmlspecialchars(t('rs_none'), ENT_QUOTES, 'UTF-8'); ?> <a href="backup.php"><?php echo htmlspecialchars(t('rs_create'), ENT_QUOTES, 'UTF-8'); ?> <span aria-hidden="true">→</span></a>
    </p>
    <?php else: ?>
    <table class="restore-table">
        <thead>
            <tr>
                <th scope="col"><?php echo htmlspecialchars(t('rs_col_file'), ENT_QUOTES, 'UTF-8'); ?></th>
                <th scope="col"><?php echo htmlspecialchars(t('rs_col_type'), ENT_QUOTES, 'UTF-8'); ?></th>
                <th scope="col"><?php echo htmlspecialchars(t('rs_col_size'), ENT_QUOTES, 'UTF-8'); ?></th>
                <th scope="col"><?php echo htmlspecialchars(t('rs_col_created'), ENT_QUOTES, 'UTF-8'); ?></th>
                <th scope="col"><?php echo htmlspecialchars(t('rs_col_age'), ENT_QUOTES, 'UTF-8'); ?></th>
                <th scope="col" style="text-align:right;"><?php echo htmlspecialchars(t('rs_col_action'), ENT_QUOTES, 'UTF-8'); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($backups as $b): ?>
            <tr>
                <td style="font-size:12px; font-family:monospace; color: var(--vs-text-muted);">
                    <?php echo esc($b['filename']); ?>
                </td>
                <td>
                    <?php if (isDbBackup($b['filename'])): ?>
                        <span style="background:var(--vs-accent-light); color:var(--vs-accent-on-light); padding:2px 8px; border-radius:4px; font-size:12px; font-weight:600;">🗄️ DB</span>
                    <?php else: ?>
                        <span style="background:var(--vs-success-light); color:var(--vs-success-text); padding:2px 8px; border-radius:4px; font-size:12px; font-weight:600;"><i class="ti ti-photo" aria-hidden="true"></i> <?php echo htmlspecialchars(t('rs_type_files'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                </td>
                <td><?php echo formatBytes($b['size']); ?></td>
                <td><?php echo date('d.m.Y H:i', $b['modified']); ?></td>
                <td style="color:var(--vs-text-muted); font-size:13px;">
                    <?php if ($b['age_days'] === 0): ?>
                        <span style="color:var(--vs-success);"><?php echo htmlspecialchars(t('rs_today'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php elseif ($b['age_days'] === 1): ?>
                        <span style="color:var(--vs-warning);"><?php echo htmlspecialchars(t('rs_yesterday'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php else: ?>
                        <?php echo htmlspecialchars(sprintf(t('rs_n_days'), (int)$b['age_days']), ENT_QUOTES, 'UTF-8'); ?>
                    <?php endif; ?>
                </td>
                <td style="text-align:right;">
                    <form method="POST" style="display:inline;">
                        <?php echo Security::getCSRFInput(); ?>
                        <input type="hidden" name="request_restore" value="1">
                        <input type="hidden" name="filename" value="<?php echo esc($b['filename']); ?>">
                        <button type="submit" class="vs-btn vs-btn-secondary"
                                aria-label="<?php echo htmlspecialchars(t('rs_title') . ': ' . $b['filename'], ENT_QUOTES, 'UTF-8'); ?>"
                                style="padding:6px 14px; font-size:13px; background:var(--vs-danger); color: #fff; border-color:var(--vs-danger);">
                            <span aria-hidden="true">♻️</span> <?php echo htmlspecialchars(t('rs_title'), ENT_QUOTES, 'UTF-8'); ?>
                        </button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php endif; ?>

</main>

<?php include 'layout/footer_next_page.php'; ?>
