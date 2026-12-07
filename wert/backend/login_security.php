<?php
/**
 * Login-Security Verwaltung - ANGEPASST FÜR NEUES LAYOUT
 * Übersicht gesperrter Accounts und Login-Statistiken
 */

require_once __DIR__ . '/config.php';
requireBackendAccess();

require_once __DIR__ . '/../LoginAttempts.php';

$pageTitle = 'Login-Security';

$loginAttempts = new LoginAttempts($pdo);
$message = '';
$error = '';

// Account entsperren
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unlock_account'])) {
    validateRequest();  // OWASP-A01-005, 4.5.2
    $username = $_POST['username'] ?? '';
    if (!empty($username)) {
        try {
            $loginAttempts->clearAttempts($username, '');
            $message = sprintf(t('ls_unlocked'), $username);
        } catch (Exception $e) {
            error_log('login_security entsperren: ' . $e->getMessage());
            $error = t('ls_unlock_failed');
        }
    }
}

// Statistiken abrufen - VERWENDE NEUE FUNKTION!
try {
    $stats = $loginAttempts->getSecurityStats();
    $lockedAccounts = $stats['locked_list'] ?? [];
} catch (Exception $e) {
    $stats = [
        'locked_accounts' => 0,
        'locked_list' => [],
        'failed_24h' => 0,
        'success_24h' => 0,
        'top_ips' => [],
        'top_users' => []
    ];
    $lockedAccounts = [];
    error_log('login_security Statistik: ' . $e->getMessage());
    $error = t('ls_stats_failed');
}

// Erfolgsrate berechnen
$total_attempts = ($stats['failed_24h'] ?? 0) + ($stats['success_24h'] ?? 0);
$success_rate = $total_attempts > 0 ? round((($stats['success_24h'] ?? 0) / $total_attempts) * 100) : 100;

// Layout laden
include 'layout/header_next_page.php';
?>

<!-- Main Content -->
<main class="backend-main">
    
    <?php if ($message): ?>
        <div class="alert alert-success" role="status">
            <strong><i class="ti ti-circle-check" style="color:var(--vs-success);"></i> <?php echo htmlspecialchars(t('ls_success'), ENT_QUOTES, 'UTF-8'); ?></strong> <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <div class="alert alert-danger" role="alert">
            <strong><i class="ti ti-circle-x" style="color:var(--vs-danger);"></i> <?php echo htmlspecialchars(t('ls_error'), ENT_QUOTES, 'UTF-8'); ?></strong> <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>
    
    <!-- Statistik-Karten -->
    <div class="dashboard-grid" style="margin-bottom: 30px;">
        <div class="widget-card">
            <div class="widget-header">
                <div>
                    <div class="widget-value" style="color: var(--vs-danger);"><?php echo $stats['locked_accounts'] ?? 0; ?></div>
                    <div class="widget-label"><i class="ti ti-lock"></i> <?php echo htmlspecialchars(t('ls_locked_accounts'), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="widget-icon"><i class="ti ti-lock"></i></div>
            </div>
        </div>
        
        <div class="widget-card">
            <div class="widget-header">
                <div>
                    <div class="widget-value" style="color: var(--vs-danger);"><?php echo number_format($stats['failed_24h'] ?? 0, 0, ',', '.'); ?></div>
                    <div class="widget-label"><i class="ti ti-circle-x" style="color:var(--vs-danger);"></i> <?php echo htmlspecialchars(t('ls_failed_24h'), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="widget-icon"><i class="ti ti-circle-x" style="color:var(--vs-danger);"></i></div>
            </div>
        </div>
        
        <div class="widget-card">
            <div class="widget-header">
                <div>
                    <div class="widget-value" style="color: var(--vs-success);"><?php echo number_format($stats['success_24h'] ?? 0, 0, ',', '.'); ?></div>
                    <div class="widget-label"><i class="ti ti-circle-check" style="color:var(--vs-success);"></i> <?php echo htmlspecialchars(t('ls_success_24h'), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="widget-icon"><i class="ti ti-circle-check" style="color:var(--vs-success);"></i></div>
            </div>
        </div>
        
        <div class="widget-card">
            <div class="widget-header">
                <div>
                    <div class="widget-value" style="color: <?php echo $success_rate >= 90 ? 'var(--vs-success)' : ($success_rate >= 70 ? 'var(--vs-warning)' : 'var(--vs-danger)'); ?>;">
                        <?php echo $success_rate; ?>%
                    </div>
                    <div class="widget-label"><i class="ti ti-chart-bar"></i> <?php echo htmlspecialchars(t('ls_success_rate_24h'), ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
                <div class="widget-icon"><i class="ti ti-chart-bar"></i></div>
            </div>
        </div>
    </div>
    
    <!-- Gesperrte Accounts -->
    <div class="activity-timeline" style="margin-bottom: 30px;">
        <h2><i class="ti ti-lock"></i> <?php echo htmlspecialchars(t('ls_locked_accounts'), ENT_QUOTES, 'UTF-8'); ?></h2>
        
        <?php if (count($lockedAccounts) > 0): ?>
            <table class="backend-table">
                <thead>
                    <tr>
                        <th><?php echo htmlspecialchars(t('ls_username'), ENT_QUOTES, 'UTF-8'); ?></th>
                        <th style="width: 150px;"><?php echo htmlspecialchars(t('ls_ip'), ENT_QUOTES, 'UTF-8'); ?></th>
                        <th style="width: 120px;"><?php echo htmlspecialchars(t('ls_failed'), ENT_QUOTES, 'UTF-8'); ?></th>
                        <th style="width: 180px;"><?php echo htmlspecialchars(t('ls_last_attempt'), ENT_QUOTES, 'UTF-8'); ?></th>
                        <th style="width: 150px;"><?php echo htmlspecialchars(t('ls_actions'), ENT_QUOTES, 'UTF-8'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lockedAccounts as $account): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($account['username']); ?></strong>
                            </td>
                            <td>
                                <code style="background: var(--vs-surface-2); padding: 2px 6px; border-radius: 3px; font-size: 12px;">
                                    <?php echo htmlspecialchars($account['ip_address']); ?>
                                </code>
                            </td>
                            <td>
                                <span class="badge badge-danger" style="font-size: 13px; padding: 6px 12px;">
                                    <?php echo $account['attempt_count']; ?>x
                                </span>
                            </td>
                            <td>
                                <span style="font-size: 13px;">
                                    <?php echo date('d.m.Y H:i', strtotime($account['last_attempt'])); ?>
                                </span>
                            </td>
                            <td>
                                <form method="POST" style="display: inline;">
                                    <?php echo Security::getCSRFInput(); ?>
                                    <input type="hidden" name="username" value="<?php echo htmlspecialchars($account['username']); ?>">
                                    <button type="submit" name="unlock_account" class="vs-btn vs-btn-sm vs-btn-primary">
                                        <i class="ti ti-lock-open"></i> <?php echo htmlspecialchars(t('ls_unlock'), ENT_QUOTES, 'UTF-8'); ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div style="text-align: center; padding: 40px; color: #999;">
                <div style="font-size: 48px; margin-bottom: 15px;"><i class="ti ti-circle-check" style="color:var(--vs-success);"></i></div>
                <p><?php echo htmlspecialchars(t('ls_none_locked'), ENT_QUOTES, 'UTF-8'); ?></p>
                <p style="font-size: 13px; color: #999; margin-top: 5px;">
                    <?php echo htmlspecialchars(t('ls_all_active'), ENT_QUOTES, 'UTF-8'); ?>
                </p>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Top IPs mit Fehlversuchen -->
    <?php if (isset($stats['top_ips']) && count($stats['top_ips']) > 0): ?>
        <div class="activity-timeline" style="margin-bottom: 30px;">
            <h2><i class="ti ti-world"></i> <?php echo htmlspecialchars(t('ls_top_ips'), ENT_QUOTES, 'UTF-8'); ?></h2>
            
            <table class="backend-table">
                <thead>
                    <tr>
                        <th><?php echo htmlspecialchars(t('ls_ip'), ENT_QUOTES, 'UTF-8'); ?></th>
                        <th style="width: 150px;"><?php echo htmlspecialchars(t('ls_failed'), ENT_QUOTES, 'UTF-8'); ?></th>
                        <th style="width: 180px;"><?php echo htmlspecialchars(t('ls_last_attempt'), ENT_QUOTES, 'UTF-8'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($stats['top_ips'] as $ip): ?>
                        <tr>
                            <td>
                                <code style="background: var(--vs-surface-2); padding: 4px 8px; border-radius: 3px; font-family: 'Courier New', monospace;">
                                    <?php echo htmlspecialchars($ip['ip_address']); ?>
                                </code>
                            </td>
                            <td>
                                <span class="badge badge-danger" style="font-size: 13px; padding: 6px 12px;">
                                    <?php echo $ip['attempt_count']; ?>x
                                </span>
                            </td>
                            <td>
                                <span style="font-size: 13px;">
                                    <?php echo date('d.m.Y H:i', strtotime($ip['last_attempt'])); ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    
    <!-- Sicherheits-Einstellungen -->
    <div class="activity-timeline">
        <h2><span aria-hidden="true">ℹ️</span> <?php echo htmlspecialchars(t('ls_settings'), ENT_QUOTES, 'UTF-8'); ?></h2>
        
        <div style="padding: 20px 0;">
            <table class="settings-table">
                <tr>
                    <td style="width: 300px; padding: 12px 0; border-bottom: 1px solid var(--border-color);">
                        <strong><?php echo htmlspecialchars(t('ls_max_attempts'), ENT_QUOTES, 'UTF-8'); ?></strong>
                    </td>
                    <td style="padding: 12px 0; border-bottom: 1px solid var(--border-color);">
                        <span class="badge badge-info"><?php echo htmlspecialchars(sprintf(t('ls_n_attempts'), 5), ENT_QUOTES, 'UTF-8'); ?></span>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 12px 0; border-bottom: 1px solid var(--border-color);">
                        <strong><?php echo htmlspecialchars(t('ls_lock_duration'), ENT_QUOTES, 'UTF-8'); ?></strong>
                    </td>
                    <td style="padding: 12px 0; border-bottom: 1px solid var(--border-color);">
                        <span class="badge badge-info"><?php echo htmlspecialchars(sprintf(t('ls_n_minutes'), 15), ENT_QUOTES, 'UTF-8'); ?></span>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 12px 0; border-bottom: 1px solid var(--border-color);">
                        <strong><?php echo htmlspecialchars(t('ls_session_timeout'), ENT_QUOTES, 'UTF-8'); ?></strong>
                    </td>
                    <td style="padding: 12px 0; border-bottom: 1px solid var(--border-color);">
                        <span class="badge badge-info"><?php echo htmlspecialchars(sprintf(t('ls_n_minutes_idle'), (int)round(SESSION_LIFETIME / 60)), ENT_QUOTES, 'UTF-8'); ?></span>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 12px 0; border-bottom: 1px solid var(--border-color);">
                        <strong><?php echo htmlspecialchars(t('ls_session_warning'), ENT_QUOTES, 'UTF-8'); ?></strong>
                    </td>
                    <td style="padding: 12px 0; border-bottom: 1px solid var(--border-color);">
                        <span class="badge badge-info"><?php echo htmlspecialchars(sprintf(t('ls_n_minutes_before'), 5), ENT_QUOTES, 'UTF-8'); ?></span>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 12px 0;">
                        <strong><?php echo htmlspecialchars(t('ls_auto_cleanup'), ENT_QUOTES, 'UTF-8'); ?></strong>
                    </td>
                    <td style="padding: 12px 0;">
                        <span class="badge badge-info"><?php echo htmlspecialchars(t('ls_cleanup_24h'), ENT_QUOTES, 'UTF-8'); ?></span>
                    </td>
                </tr>
            </table>
        </div>
    </div>
    
</main>

<style>
/* Alert Styles */
.alert {
    padding: 15px 20px;
    border-radius: 8px;
    margin-bottom: 20px;
    border-left: 4px solid;
}

.alert-success {
    background: var(--vs-success-light);
    border-color: var(--vs-success);
    color: var(--vs-success-text);
}

.alert-danger {
    background: var(--vs-danger-light);
    border-color: var(--vs-danger);
    color: var(--vs-danger-text);
}

/* Table Styles */
.backend-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 15px;
}

.backend-table thead tr {
    background: var(--bg-color);
    border-bottom: 2px solid var(--border-color);
}

.backend-table th,
.backend-table td {
    padding: 12px;
    text-align: left;
}

.backend-table tbody tr {
    border-bottom: 1px solid var(--border-color);
    transition: background 0.2s;
}

.backend-table tbody tr:hover {
    background: var(--bg-color);
}

.settings-table {
    width: 100%;
}

/* Button Styles */
.btn-small {
    padding: 6px 12px;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    font-size: 12px;
    transition: var(--transition);
    background: none;
}

.btn-success {
    background: var(--vs-success);
    color: var(--vs-surface);
}

.btn-success:hover {
    background: var(--vs-success);
}

/* Badge Styles */
.badge {
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
    display: inline-block;
}

.badge-success {
    background: var(--vs-success-light);
    color: var(--vs-success-text);
}

.badge-danger {
    background: var(--vs-danger-light);
    color: var(--vs-danger-text);
}

.badge-info {
    background: var(--vs-accent-light);
    color: var(--vs-accent);
}
</style>

<?php include 'layout/footer_next_page.php'; ?>
