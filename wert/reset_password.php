<?php
// reset_password.php - Self-Service Passwort-Reset (neues Passwort setzen), ValuSafe
require_once 'db.php';
require_once 'security.php';
require_once 'password_reset_helpers.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

ensurePasswordResetsTable($db);

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$error = '';
$success = false;

$userId = validatePasswordResetToken($db, $token);

if (!$userId) {
    $error = t('pwreset_link_invalid');
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted_token = $_POST['csrf_token'] ?? '';
    $password1 = $_POST['password1'] ?? '';
    $password2 = $_POST['password2'] ?? '';

    if (!Security::validateCSRFToken($submitted_token)) {
        $error = t('pwreset_csrf');
    } elseif (strlen($password1) < 8) {
        $error = t('pwreset_min_length');
    } elseif ($password1 !== $password2) {
        $error = t('pwreset_mismatch');
    } else {
        try {
            $hash = Security::hashPassword($password1);
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hash, $userId]);
            consumePasswordResetToken($db, $token);
            Security::logSecurityEvent('password_reset_completed', ['user_id' => $userId]);
            $success = true;
        } catch (PDOException $e) {
            error_log("reset_password error: " . $e->getMessage());
            $error = t('pwreset_save_failed');
        }
    }
}

$appName = defined('APP_NAME') ? APP_NAME : 'ValuSafe';
?>
<!DOCTYPE html>
<html lang="<?php echo preg_match('/^[a-z]{2}$/', $_SESSION['lang'] ?? '') ? $_SESSION['lang'] : (defined('APP_LANG') ? APP_LANG : 'de'); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo htmlspecialchars(t('pwreset_new_title')); ?> – <?php echo htmlspecialchars($appName); ?></title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body {
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    min-height: 100vh; display: flex; align-items: center; justify-content: center;
    background: linear-gradient(135deg, #0c1f3d 0%, #1a3d6b 50%, #2a5f9e 100%);
    padding: 1rem;
}
.box { max-width: 420px; width: 100%; background: #fff; padding: 32px; border-radius: 16px; box-shadow: 0 20px 60px rgba(0,0,0,0.35); }
h1 { font-size: 18px; margin-bottom: 4px; color: #0c1f3d; font-weight: 500; }
.subtitle { color: #5f5e5a; font-size: 12px; margin-bottom: 24px; }
label { display: block; font-size: 12px; font-weight: 500; color: #444441; margin-bottom: 5px; }
input {
    width: 100%; padding: 10px 12px; border: 1.5px solid #d3d1c7; border-radius: 8px;
    font-size: 13px; color: #2c2c2a; background: #f8f7f5; margin-bottom: 16px; outline: none;
}
input:focus { border-color: #185fa5; outline: 2px solid #185fa5; outline-offset: 1px; background: #fff; }  /* sichtbarer Fokus (WCAG 2.4.7) */
button {
    width: 100%; padding: 11px; background: #185fa5; color: #fff; border: none; border-radius: 8px;
    font-size: 14px; font-weight: 500; cursor: pointer;
}
button:hover { background: #1a6bbf; }
.msg-success { background: #f0fdf4; border-left: 3px solid #27ae60; color: #166534; padding: 9px 12px; border-radius: 6px; margin-bottom: 16px; font-size: 12px; line-height: 1.4; }
.msg-error { background: #fef2f2; border-left: 3px solid #dc2626; color: #991b1b; padding: 9px 12px; border-radius: 6px; margin-bottom: 16px; font-size: 12px; line-height: 1.4; }
.back-link { display: block; text-align: center; margin-top: 16px; color: #5f5e5a; font-size: 12px; text-decoration: underline; }
.hint { font-size: 11px; color: #5f5e5a; margin: -10px 0 16px 0; }
</style>
</head>
<body>
<main class="box">
    <?php // Uebersetzt, h1 und main (WCAG 3.1.2, 1.3.1; 4.9.9) ?>
    <h1><span aria-hidden="true">🔑</span> <?php echo htmlspecialchars(t('pwreset_new_title')); ?></h1>
    <p class="subtitle"><?php echo htmlspecialchars($appName); ?></p>

    <?php if ($error): ?><div class="msg-error" role="alert"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

    <?php if ($success): ?>
        <div class="msg-success" role="status"><?php echo htmlspecialchars(t('pwreset_done')); ?></div>
        <a href="login.php" class="back-link"><span aria-hidden="true">→</span> <?php echo htmlspecialchars(t('pwreset_to_login')); ?></a>
    <?php elseif ($userId): ?>
        <form method="POST" action="">
            <?php echo Security::getCSRFInput(); ?>
            <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
            <label for="password1"><?php echo htmlspecialchars(t('pwreset_new_pw')); ?></label>
            <input type="password" id="password1" name="password1" required autofocus autocomplete="new-password" aria-describedby="pwHinweis">
            <p class="hint" id="pwHinweis"><?php echo htmlspecialchars(t('pwreset_min_hint')); ?></p>
            <label for="password2"><?php echo htmlspecialchars(t('pwreset_new_pw2')); ?></label>
            <input type="password" id="password2" name="password2" required autocomplete="new-password">
            <button type="submit"><?php echo htmlspecialchars(t('pwreset_save')); ?></button>
        </form>
    <?php else: ?>
        <a href="forgot_password.php" class="back-link"><span aria-hidden="true">→</span> <?php echo htmlspecialchars(t('pwreset_request_new')); ?></a>
    <?php endif; ?>

    <?php if (!$success): ?>
    <a href="login.php" class="back-link"><span aria-hidden="true">←</span> <?php echo htmlspecialchars(t('login_back')); ?></a>
    <?php endif; ?>
</main>
</body>
</html>
