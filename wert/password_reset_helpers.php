<?php
/**
 * password_reset_helpers.php
 * Gemeinsame Funktionen für Self-Service-Passwort-Reset (ValuSafe / MySQL).
 * Wird von forgot_password.php und reset_password.php genutzt.
 */

if (!function_exists('ensurePasswordResetsTable')) {
    function ensurePasswordResetsTable($db) {
        try {
            $db->execute("
                CREATE TABLE IF NOT EXISTS password_resets (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    token_hash VARCHAR(64) NOT NULL,
                    expires_at DATETIME NOT NULL,
                    used TINYINT(1) NOT NULL DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_token_hash (token_hash),
                    INDEX idx_user_id (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        } catch (Exception $e) {
            if (class_exists('Security')) {
                Security::logSecurityEvent('password_reset_table_error', ['error' => $e->getMessage()]);
            }
        }
    }
}

/**
 * Erzeugt einen neuen Reset-Token für einen Benutzer.
 * Gibt den KLARTEXT-Token zurück (nur einmal sichtbar, wird nur gehasht gespeichert).
 */
if (!function_exists('createPasswordResetToken')) {
    function createPasswordResetToken($db, int $userId, int $lifetimeMinutes = 60): string {
        // Alte, noch gültige Tokens für diesen Nutzer entwerten
        $db->execute("UPDATE password_resets SET used = 1 WHERE user_id = ? AND used = 0", [$userId]);

        $token     = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);

        $db->execute(
            "INSERT INTO password_resets (user_id, token_hash, expires_at)
             VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))",
            [$userId, $tokenHash, $lifetimeMinutes]
        );

        return $token;
    }
}

/**
 * Prüft einen Reset-Token. Gibt die user_id zurück, wenn gültig, sonst null.
 */
if (!function_exists('validatePasswordResetToken')) {
    function validatePasswordResetToken($db, string $token): ?int {
        if ($token === '') return null;
        $tokenHash = hash('sha256', $token);

        $row = $db->selectOne(
            "SELECT user_id FROM password_resets
             WHERE token_hash = ? AND used = 0 AND expires_at > NOW()",
            [$tokenHash]
        );

        return $row ? (int)$row['user_id'] : null;
    }
}

if (!function_exists('consumePasswordResetToken')) {
    function consumePasswordResetToken($db, string $token): void {
        $tokenHash = hash('sha256', $token);
        $db->execute("UPDATE password_resets SET used = 1 WHERE token_hash = ?", [$tokenHash]);
    }
}

/**
 * Sendet die Reset-E-Mail. Gibt true/false zurück (Erfolg von PHP mail()).
 */
/**
 * Feste Basisadresse fuer Reset-Links aus config.php (APP_URL, seit 4.5.2).
 * Bis 4.5.1 kam der Link aus dem Host-Header der Anfrage: wer ihn faelscht,
 * bekommt einen gueltigen Link auf seinen eigenen Server in die echte Mail
 * des Opfers (OWASP-A07-002). Ohne gueltige APP_URL gibt es keinen Link.
 */
if (!function_exists('vsResetBasisAdresse')) {
    function vsResetBasisAdresse(): ?string {
        if (!defined('APP_URL')) return null;
        $url = rtrim((string)APP_URL, '/');
        return preg_match('#^https?://[A-Za-z0-9.-]+(:\d+)?(/[A-Za-z0-9._~/-]*)?$#', $url) ? $url : null;
    }
}

if (!function_exists('sendPasswordResetEmail')) {
    function sendPasswordResetEmail(string $toEmail, string $resetLink, string $appName): bool {
        // Sprache: die der Seite "Passwort vergessen" (Sitzung, Cookie oder Browser), 6d
        // (forgot_password.php laedt helpers.php nicht, daher t() direkt)
        $tx = static function (string $k, string $f, ...$w): string {
            $v = function_exists('t') ? (string)t($k) : $k;
            $text = ($v === '' || $v === $k) ? $f : $v;
            return $w ? sprintf($text, ...$w) : $text;
        };
        $subject = $tx('pwr_mail_subject', '%s: Passwort zurücksetzen', $appName);
        $body  = $tx('pwr_mail_hello', 'Hallo,') . "\n\n";
        $body .= $tx('pwr_mail_requested', 'für dein %s-Konto wurde ein Passwort-Reset angefordert.', $appName) . "\n";
        $body .= $tx('pwr_mail_ignore', 'Falls du das nicht warst, kannst du diese E-Mail ignorieren.') . "\n\n";
        $body .= $tx('pwr_mail_click', 'Zum Zurücksetzen des Passworts hier klicken (1 Stunde gültig):') . "\n";
        $body .= $resetLink . "\n\n";
        $body .= $tx('pwr_mail_regards', 'Viele Grüße') . "\n$appName";

        // Absender aus APP_URL, nicht aus dem Host-Header (OWASP-A07-002)
        $basis = vsResetBasisAdresse();
        $host  = $basis !== null ? (string)parse_url($basis, PHP_URL_HOST) : 'localhost';
        $headers  = "From: noreply@" . $host . "\r\n";
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

        return @mail($toEmail, $subject, $body, $headers);
    }
}
