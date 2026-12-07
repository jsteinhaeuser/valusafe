<?php
/**
 * login_2fa.php — Zweiter Login-Schritt: TOTP-Code eingeben
 */
require_once 'db.php';
require_once 'security.php';
require_once 'RateLimiter.php';
require_once 'TOTP.php';

// Bereits eingeloggt?
if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

// Kein pending 2FA?
if (empty($_SESSION['totp_pending_user_id'])) {
    header('Location: login.php');
    exit;
}

// Timeout: 5 Minuten für 2FA-Eingabe
if (time() - ($_SESSION['totp_pending_time'] ?? 0) > 300) {
    session_unset();
    header('Location: login.php?error=timeout');
    exit;
}

$error = '';

// Versuchsgrenzen (OWASP-A07-001, 4.5.2): je IP wie die Anmeldung (5 in
// 5 Minuten -> 15 Minuten), je Konto 10 in 24 Stunden -> 1 Stunde, danach
// sperrt jeder weitere Fehlversuch erneut. Der Kontozaehler haelt auch bei
// neuer Sitzung oder anderer IP - vorher liess sich der 6-stellige Code
// nach jeder Passwort-Anmeldung beliebig oft durchprobieren.
$clientIP        = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$kontoSchluessel = 'konto:' . (int)$_SESSION['totp_pending_user_id'];
$ipLimiter       = new RateLimiter($db);
$kontoLimiter    = new RateLimiter($db, 10, 3600, 86400);

$vsZweiFaGesperrt = function () use ($ipLimiter, $kontoLimiter, $clientIP, $kontoSchluessel): int {
    $sekunden = 0;
    if ($ipLimiter->isLocked($clientIP, '2fa')) {
        $sekunden = $ipLimiter->getRemainingLockTime($clientIP, '2fa');
    }
    if ($kontoLimiter->isLocked($kontoSchluessel, '2fa')) {
        $sekunden = max($sekunden, $kontoLimiter->getRemainingLockTime($kontoSchluessel, '2fa'));
    }
    return $sekunden;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($sperre = $vsZweiFaGesperrt()) > 0) {
    validateRequest();
    $error = sprintf(t('2fa_locked'), max(1, (int)ceil($sperre / 60)));
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateRequest();
    $code = trim($_POST['totp_code'] ?? '');

    // User laden
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['totp_pending_user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        session_unset();
        header('Location: login.php');
        exit;
    }

    $verified = false;

    // Normaler TOTP-Code
    if (TOTP::verify($user['totp_secret'], $code)) {
        $verified = true;
    }

    // Backup-Code prüfen - seit 4.6 gehasht gespeichert (OWASP-A06-004);
    // Listen von vor 4.6 im Klartext werden dabei umgestellt
    $backupCodes = !empty($user['totp_backup_codes']) ? (json_decode($user['totp_backup_codes'], true) ?: []) : [];
    if (!$verified && $backupCodes) {
        $key = TOTP::findBackupCode($backupCodes, $code);
        if ($key !== false) {
            // Backup-Code einmalig verwenden → aus Liste entfernen
            unset($backupCodes[$key]);
            $pdo->prepare("UPDATE users SET totp_backup_codes = ? WHERE id = ?")
                ->execute([json_encode(TOTP::backupCodesUmstellen($backupCodes)), $user['id']]);
            $verified = true;
        }
    } elseif ($verified && TOTP::brauchtUmstellung($backupCodes)) {
        $pdo->prepare("UPDATE users SET totp_backup_codes = ? WHERE id = ?")
            ->execute([json_encode(TOTP::backupCodesUmstellen($backupCodes)), $user['id']]);
    }

    if ($verified) {
        $ipLimiter->reset($clientIP, '2fa');
        $kontoLimiter->reset($kontoSchluessel, '2fa');
        // Vollständig einloggen
        $pending_id = $_SESSION['totp_pending_user_id'];
        session_regenerate_id(true);
        Security::createSessionFingerprint();
        $_SESSION['user_id']       = $user['id'];
        $_SESSION['username']      = $user['username'];
        $_SESSION['role']          = $user['role'];
        $_SESSION['theme']         = $user['theme'] ?? 'cloud';
        // Im Konto gespeicherte Sprache (wie login.php, seit 4.3.33)
        if (in_array($user['lang'] ?? '', VS_SPRACHEN, true)) {
            $_SESSION['lang'] = $user['lang'];
        }
        $_SESSION['login_time']    = time();
        $_SESSION['pw_kennung']   = vsSitzungKennung((string)$user['password']);   // OWASP-A07-003
        $_SESSION['last_activity'] = time();
        unset($_SESSION['totp_pending_user_id'],
              $_SESSION['totp_pending_username'],
              $_SESSION['totp_pending_time']);

        $pdo->prepare("UPDATE users SET letzter_login = NOW() WHERE id = ?")
            ->execute([$user['id']]);
        logSecurityEvent($pdo, 'login_success_2fa', $user['id'], '2FA: ' . $user['username']);

        header('Location: index.php');
        exit;
    } else {
        logSecurityEvent($pdo, 'login_failed_2fa', $user['id'], '2FA fehlgeschlagen: ' . $user['username']);
        $ipLimiter->recordAttempt($clientIP, '2fa');
        $kontoLimiter->recordAttempt($kontoSchluessel, '2fa');
        $sperre = $vsZweiFaGesperrt();
        $error = $sperre > 0
            ? sprintf(t('2fa_locked'), max(1, (int)ceil($sperre / 60)))
            : t('2fa_error_code_invalid');
    }
}

$username = $_SESSION['totp_pending_username'] ?? '';
$theme    = $_SESSION['theme'] ?? 'navy';
?>
<!DOCTYPE html>
<html lang="<?= preg_match('/^[a-z]{2}$/', $_SESSION['lang'] ?? '') ? $_SESSION['lang'] : (defined('APP_LANG') ? APP_LANG : 'de') ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars(t('2fa_login_title')) ?> — <?= defined('APP_NAME') ? htmlspecialchars(APP_NAME) : 'ValuSafe' ?></title>
<link rel="stylesheet" href="css/tokens.css">
<link rel="stylesheet" href="css/next.css">
<link rel="stylesheet" href="css/<?= htmlspecialchars($theme) ?>.css">
<link rel="stylesheet" href="css/wcag_global.css">
<style>
.login-wrap { min-height:100vh; display:flex; align-items:center; justify-content:center; background:var(--vs-bg); }
.login-card { background:var(--vs-surface); border:1px solid var(--vs-border); border-radius:16px; padding:2.5rem; width:100%; max-width:380px; box-shadow:0 8px 32px rgba(0,0,0,.15); }
.login-icon { font-size:3rem; text-align:center; margin-bottom:1rem; }
h1 { text-align:center; font-size:1.4rem; margin-bottom:.25rem; color:var(--vs-text); }
.sub { text-align:center; color:var(--vs-text-muted); font-size:.9rem; margin-bottom:2rem; }
.form-group { margin-bottom:1.25rem; }
label { display:block; font-size:.85rem; color:var(--vs-text-muted); margin-bottom:.4rem; }
.code-input { width:100%; padding:.75rem 1rem; font-size:2rem; letter-spacing:.4em; text-align:center; border:2px solid var(--vs-border); border-radius:10px; background:var(--vs-bg); color:var(--vs-text); outline:none; transition:border-color .2s; }
.code-input:focus { border-color:var(--vs-accent); }
.btn-primary { width:100%; padding:.75rem; font-size:1rem; background:var(--vs-accent); color: var(--vs-accent-text,#fff); border:none; border-radius:10px; cursor:pointer; font-weight:600; margin-top:.5rem; }
.btn-primary:hover { background:var(--vs-accent-hover); }
.alert-danger { background:var(--vs-danger-light, #fef2f2); border:1px solid var(--vs-danger, #c0392b); color:var(--vs-danger-text, #991b1b); padding:.75rem 1rem; border-radius:8px; margin-bottom:1rem; font-size:.9rem; }
.back { text-align:center; margin-top:1.5rem; }
.back a { color:var(--vs-text-muted); font-size:.85rem; text-decoration:none; }
.back a:hover { color:var(--vs-accent); }
.hint { font-size:.8rem; color:var(--vs-text-muted); margin:0 0 .5rem; }
</style>
</head>
<body>
<main class="login-wrap">
    <div class="login-card">
        <div class="login-icon" aria-hidden="true">🔐</div>
        <h1><?= htmlspecialchars(t('2fa_login_title')) ?></h1>
        <p class="sub"><?= sprintf(htmlspecialchars(t('2fa_login_as')), '<strong>' . htmlspecialchars($username) . '</strong>') ?></p>

        <?php // Fehler wird angesagt und ist mit dem Feld verbunden (WCAG 3.3.1, 4.9.8) ?>
        <?php if ($error): ?>
            <div class="alert-danger" id="f_totp_fehler" role="alert"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <?= Security::getCSRFInput() ?>
            <div class="form-group">
                <label for="f_totp_code"><?= htmlspecialchars(t('2fa_login_code_label')) ?></label>
                <?php // Hinweis auf den Backup-Code steht vor dem Absenden, nicht darunter (WCAG 3.3.2) ?>
                <p class="hint" id="f_totp_hinweis"><?= htmlspecialchars(t('2fa_login_hint')) ?></p>
                <input id="f_totp_code" type="text" name="totp_code" class="code-input"
                       inputmode="text" maxlength="12"
                       aria-describedby="f_totp_hinweis<?= $error ? ' f_totp_fehler' : '' ?>"<?= $error ? ' aria-invalid="true"' : '' ?>
                       autofocus autocomplete="one-time-code" required>
            </div>
            <button type="submit" class="btn-primary"><?= htmlspecialchars(t('2fa_login_submit')) ?></button>
        </form>

        <div class="back">
            <a href="login.php"><span aria-hidden="true">←</span> <?= htmlspecialchars(t('login_back')) ?></a>
        </div>
    </div>
</main>
</body>
</html>
