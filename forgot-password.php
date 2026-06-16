<?php
// =====================================================================
// forgot-password.php — Passwort vergessen
//
// Lokal (Laragon): Reset-Link wird direkt auf der Seite angezeigt
//                  (kein Mail-Server konfiguriert)
// Produktion:      Reset-Link wird per E-Mail an den User gesendet,
//                  Link wird NICHT auf der Seite angezeigt (Sicherheit)
// =====================================================================
declare(strict_types=1);
require __DIR__ . '/db.php';
// $isLocal kommt aus db.php

$step = 'form';   // form | sent
$flash = '';
$flashType = 'error';
$resetUrl = '';
$mailSent = false;
$mailError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $flash = 'Bitte geben Sie eine gültige E-Mail-Adresse ein.';
    } else {
        // Existiert der User? — egal, immer "Success" zeigen (Privacy)
        $stmt = $pdo->prepare('SELECT id, firstname, lastname, company_name FROM users WHERE email = ? AND is_active = 1');
        $stmt->execute([$email]);
        $u = $stmt->fetch();

        if ($u) {
            // Alte Tokens dieses Users invalidieren
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE email = ? AND used_at IS NULL')->execute([$email]);

            // Neues Token erzeugen
            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', time() + 60 * 60); // 1 Stunde gültig
            $stmt = $pdo->prepare('INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)');
            $stmt->execute([$email, $token, $expires]);

            // Reset-URL aufbauen
            $base = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://'
                  . $_SERVER['HTTP_HOST']
                  . str_replace('forgot-password.php', '', $_SERVER['PHP_SELF']);
            $resetUrl = $base . 'reset-password.php?token=' . urlencode($token);

            // ---- Produktion: E-Mail wirklich versenden ----
            if (!$isLocal) {
                $greeting = $u['company_name']
                    ? 'Sehr geehrte Damen und Herren'
                    : ('Hallo' . ($u['firstname'] ? ' ' . $u['firstname'] : ''));

                $fromHost = $_SERVER['HTTP_HOST'] ?? 'bumondo.de';
                $fromMail = 'noreply@' . preg_replace('/^www\./', '', $fromHost);

                $subject = 'Passwort zurücksetzen · BC BildungsCenter Cologne';
                $body =
                    $greeting . ",\r\n\r\n" .
                    "Sie haben einen Link zum Zurücksetzen Ihres Passworts angefordert.\r\n\r\n" .
                    "Klicken Sie auf folgenden Link, um ein neues Passwort zu vergeben:\r\n\r\n" .
                    $resetUrl . "\r\n\r\n" .
                    "Der Link ist 1 Stunde gültig.\r\n\r\n" .
                    "Falls Sie keine Passwort-Änderung angefordert haben, ignorieren Sie diese E-Mail einfach. Ihr aktuelles Passwort bleibt unverändert.\r\n\r\n" .
                    "Mit freundlichen Grüßen\r\n" .
                    "BC BildungsCenter Cologne\r\n" .
                    "https://" . $fromHost;

                // Encoded Subject + From für UTF-8 Umlaute
                $subjectEnc = '=?UTF-8?B?' . base64_encode($subject) . '?=';
                $headers =
                    'From: BC BildungsCenter Cologne <' . $fromMail . ">\r\n" .
                    'Reply-To: ' . $fromMail . "\r\n" .
                    "MIME-Version: 1.0\r\n" .
                    "Content-Type: text/plain; charset=UTF-8\r\n" .
                    "Content-Transfer-Encoding: 8bit\r\n" .
                    "X-Mailer: PHP/" . phpversion();

                $ok = @mail($email, $subjectEnc, $body, $headers, '-f' . $fromMail);
                if ($ok) {
                    $mailSent = true;
                } else {
                    $mailError = true;
                    error_log('[forgot-password] mail() failed for ' . $email);
                }
                // Reset-URL NICHT auf der Seite zeigen in Produktion
                $resetUrl = '';
            }
        }
        $step = 'sent';
    }
}
?>
<!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="theme-color" content="#003874" />
  <meta name="robots" content="noindex, nofollow" />
  <title>Passwort zurücksetzen · BC BildungsCenter Cologne</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <style>
    *,*::before,*::after{box-sizing:border-box}
    body{font-family:Inter,system-ui,sans-serif;background:linear-gradient(180deg,#fff 0%,#f1f5f9 100%);min-height:100vh;margin:0;color:#1e293b;display:grid;place-items:center;padding:24px}
    .card{max-width:480px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:36px;box-shadow:0 4px 16px rgba(0,0,0,.06);border-top:4px solid #003874}
    .badge{display:inline-flex;align-items:center;gap:8px;font-size:.7rem;font-weight:700;color:#92400e;background:#fef3c7;padding:6px 12px;border-radius:99px;letter-spacing:.06em;text-transform:uppercase;margin-bottom:18px}
    h1{font-size:1.5rem;margin:0 0 8px;color:#0f172a}
    p{line-height:1.6;color:#475569;margin:0 0 20px}
    label{display:block;font-size:.82rem;font-weight:600;margin-bottom:6px;color:#1e293b}
    input{width:100%;padding:12px 14px;border:1px solid #cbd5e1;border-radius:6px;font-size:.94rem;font-family:inherit;margin-bottom:18px}
    input:focus{outline:none;border-color:#003874;box-shadow:0 0 0 3px #d1e1f0}
    button{width:100%;padding:13px 18px;background:#003874;color:#fff;border:0;border-radius:6px;font-weight:700;font-size:.95rem;cursor:pointer;font-family:inherit}
    button:hover{background:#002a5a}
    .flash{padding:12px 16px;border-radius:6px;margin-bottom:18px;font-size:.9rem}
    .flash.error{background:#fee2e2;color:#7f1d1d;border:1px solid #fecaca}
    .flash.success{background:#dcfce7;color:#14532d;border:1px solid #bbf7d0}
    .back{display:inline-block;margin-top:18px;color:#003874;font-weight:600;text-decoration:none;font-size:.88rem}
    .back:hover{text-decoration:underline}
    .reset-link{background:#e8f0f8;padding:14px 16px;border-radius:6px;font-family:monospace;font-size:.78rem;word-break:break-all;margin:14px 0 20px;border:1px solid #d1e1f0;color:#003874}
    .info{font-size:.82rem;color:#64748b;line-height:1.6;border-top:1px dashed #e2e8f0;padding-top:14px;margin-top:14px}
    .info b{color:#1e293b;display:block;margin-bottom:4px}
  </style>
</head>
<body>
<div class="card">
  <span class="badge">Passwort zurücksetzen</span>

  <?php if ($step === 'form'): ?>
    <h1>Passwort vergessen?</h1>
    <p>Geben Sie Ihre E-Mail-Adresse ein — wir senden Ihnen einen Link, mit dem Sie ein neues Passwort vergeben können.</p>

    <?php if ($flash): ?>
      <div class="flash <?= htmlspecialchars($flashType, ENT_QUOTES) ?>"><?= htmlspecialchars($flash, ENT_QUOTES) ?></div>
    <?php endif; ?>

    <form method="post">
      <label for="email">E-Mail-Adresse</label>
      <input type="email" id="email" name="email" required autofocus placeholder="ihre@adresse.de">
      <button type="submit">Reset-Link anfordern</button>
    </form>

    <a class="back" href="login.php">← Zurück zum Login</a>

  <?php else: ?>
    <?php if ($isLocal): ?>
      <!-- ============ LOKAL: Link direkt anzeigen ============ -->
      <h1>Reset-Link erstellt</h1>
      <p>Falls die E-Mail-Adresse registriert ist, wurde ein Reset-Link erzeugt. Die Gültigkeit beträgt 1 Stunde.</p>
      <?php if ($resetUrl): ?>
        <div class="flash success" style="margin-bottom:8px">
          <strong>Lokaler Test-Modus:</strong> Auf Laragon zeigen wir den Link direkt an, damit du den Flow testen kannst. In Produktion wird er per E-Mail versendet.
        </div>
        <div class="reset-link"><?= htmlspecialchars($resetUrl, ENT_QUOTES) ?></div>
        <a class="back" href="<?= htmlspecialchars($resetUrl, ENT_QUOTES) ?>" style="display:inline-block;padding:10px 16px;background:#003874;color:#fff;border-radius:6px;text-decoration:none">Link öffnen →</a>
      <?php endif; ?>
      <a class="back" href="login.php">← Zurück zum Login</a>
    <?php else: ?>
      <!-- ============ PRODUKTION: Mail-Status ============ -->
      <?php if ($mailError): ?>
        <h1>E-Mail-Versand fehlgeschlagen</h1>
        <p>Beim Versand des Reset-Links ist ein Fehler aufgetreten. Bitte versuchen Sie es in wenigen Minuten erneut oder kontaktieren Sie uns direkt.</p>
        <div class="flash error">
          <strong>Bitte erneut versuchen.</strong> Falls das Problem bestehen bleibt, melden Sie sich unter <a href="mailto:info@bumondo.de" style="color:#7f1d1d;font-weight:700">info@bumondo.de</a>.
        </div>
        <a class="back" href="forgot-password.php">→ Erneut versuchen</a>
      <?php else: ?>
        <h1>E-Mail wurde versendet</h1>
        <p>Falls die E-Mail-Adresse bei uns registriert ist, haben wir Ihnen einen Reset-Link an <strong style="color:#0f172a"><?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES) ?></strong> gesendet.</p>
        <div class="flash success">
          <strong>📧 Prüfen Sie Ihr Postfach</strong> — der Link ist <strong>1 Stunde gültig</strong>. Schauen Sie auch im <strong>Spam-Ordner</strong> nach, falls die E-Mail nicht ankommt.
        </div>
      <?php endif; ?>

      <div class="info">
        <b>Keine E-Mail bekommen?</b>
        <ul style="margin:6px 0 0;padding-left:20px;line-height:1.7">
          <li>Spam-/Junk-Ordner prüfen</li>
          <li>Korrekte E-Mail-Adresse eingegeben? (genau die, mit der Sie sich registriert haben)</li>
          <li>Nach 5 Minuten erneut anfordern, falls nichts kam</li>
        </ul>
      </div>

      <a class="back" href="login.php">← Zurück zum Login</a>
    <?php endif; ?>
  <?php endif; ?>
</div>
</body>
</html>
