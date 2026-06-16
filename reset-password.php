<?php
// =====================================================================
// reset-password.php — Neues Passwort setzen via Token
// =====================================================================
declare(strict_types=1);
require __DIR__ . '/db.php';

$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$flash = ''; $flashType = 'error';
$validToken = false;
$email = null;
$resetRow = null;
$reason = '';  // Diagnose-Grund wenn ungültig

// Token validieren — getrennt nach Ursache
if ($token === '') {
    $reason = 'no_token';
} else {
    // 1. Existiert der Token überhaupt?
    $stmt = $pdo->prepare('SELECT * FROM password_resets WHERE token = ? LIMIT 1');
    $stmt->execute([$token]);
    $resetRow = $stmt->fetch();
    if (!$resetRow) {
        $reason = 'unknown';
    } elseif ($resetRow['used_at'] !== null) {
        $reason = 'used';
    } elseif (strtotime((string)$resetRow['expires_at']) < time()) {
        $reason = 'expired';
    } else {
        $validToken = true;
        $email = $resetRow['email'];
    }
}

// POST: neues Passwort speichern
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $validToken) {
    $pw  = (string)($_POST['password'] ?? '');
    $pw2 = (string)($_POST['password_confirm'] ?? '');
    if (strlen($pw) < 8) {
        $flash = 'Passwort muss mindestens 8 Zeichen lang sein.';
    } elseif ($pw !== $pw2) {
        $flash = 'Passwörter stimmen nicht überein.';
    } else {
        $hash = password_hash($pw, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE email = ?')->execute([$hash, $email]);
        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')->execute([(int)$resetRow['id']]);
        // Erfolg → zur Login-Seite
        header('Location: login.php?reset=1');
        exit;
    }
}

// Sicheres Datums-Format: gibt '—' zurück wenn der Wert NULL/leer/ungültig ist
$fmtTs = static function ($val): string {
    if ($val === null || $val === '') return '—';
    $ts = strtotime((string)$val);
    return $ts === false ? '—' : date('d.m.Y · H:i', $ts);
};

// Erklärungs-Texte je nach Grund
$reasonInfo = [
    'no_token' => [
        'title' => 'Kein Reset-Token in der URL',
        'desc'  => 'Sie haben diese Seite direkt aufgerufen, aber es wurde kein Reset-Token übergeben. Bitte fordern Sie zuerst einen Link über „Passwort vergessen?" an.',
    ],
    'unknown' => [
        'title' => 'Reset-Token unbekannt',
        'desc'  => 'Der Token wurde nicht in der Datenbank gefunden. Mögliche Ursache: URL beim Kopieren abgeschnitten, Link aus altem Test-Lauf oder Tippfehler.',
    ],
    'used' => [
        'title' => 'Reset-Link wurde bereits verwendet',
        'desc'  => 'Dieser Link wurde am ' . ($resetRow ? htmlspecialchars($fmtTs($resetRow['used_at']), ENT_QUOTES) : '—') . ' eingelöst. Jeder Reset-Link funktioniert nur einmal. Fordern Sie einen neuen Link an, wenn Sie das Passwort erneut zurücksetzen möchten.',
    ],
    'expired' => [
        'title' => 'Reset-Link abgelaufen',
        'desc'  => 'Der Link war 1 Stunde gültig (erstellt am ' . ($resetRow ? htmlspecialchars($fmtTs($resetRow['created_at']), ENT_QUOTES) : '—') . '). Fordern Sie einen neuen Link an.',
    ],
];
$rInfo = $reasonInfo[$reason] ?? ['title' => 'Link ungültig', 'desc' => 'Der Reset-Link ist nicht mehr gültig.'];
?>
<!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Neues Passwort · BC BildungsCenter Cologne</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    *,*::before,*::after{box-sizing:border-box}
    body{font-family:Inter,system-ui,sans-serif;background:linear-gradient(180deg,#fff 0%,#f1f5f9 100%);min-height:100vh;margin:0;color:#1e293b;display:grid;place-items:center;padding:24px}
    .card{max-width:520px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:36px;box-shadow:0 4px 16px rgba(0,0,0,.06);border-top:4px solid #003874}
    .card.err{border-top-color:#d97706}
    .badge{display:inline-flex;align-items:center;gap:8px;font-size:.7rem;font-weight:700;color:#003874;background:#e8f0f8;padding:6px 12px;border-radius:99px;letter-spacing:.06em;text-transform:uppercase;margin-bottom:18px}
    .badge.warn{color:#92400e;background:#fef3c7}
    h1{font-size:1.4rem;margin:0 0 8px;color:#0f172a;letter-spacing:-.01em}
    p{line-height:1.6;color:#475569;margin:0 0 22px;font-size:.94rem}
    label{display:block;font-size:.82rem;font-weight:600;margin-bottom:6px}
    input{width:100%;padding:12px 14px;border:1px solid #cbd5e1;border-radius:6px;font-size:.94rem;font-family:inherit;margin-bottom:16px}
    input:focus{outline:none;border-color:#003874;box-shadow:0 0 0 3px #d1e1f0}
    button{width:100%;padding:13px 18px;background:#003874;color:#fff;border:0;border-radius:6px;font-weight:700;font-size:.95rem;cursor:pointer;font-family:inherit}
    button:hover{background:#002a5a}
    .flash{padding:12px 16px;border-radius:6px;margin-bottom:18px;font-size:.9rem;background:#fee2e2;color:#7f1d1d;border:1px solid #fecaca}
    .actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:8px}
    .actions a{display:inline-flex;align-items:center;gap:7px;padding:11px 18px;border-radius:6px;font-weight:700;font-size:.9rem;text-decoration:none;transition:transform .15s}
    .actions a.primary{background:#003874;color:#fff}
    .actions a.primary:hover{background:#002a5a;text-decoration:none}
    .actions a.ghost{background:#fff;color:#003874;border:1px solid #cbd5e1}
    .actions a.ghost:hover{border-color:#003874;text-decoration:none}
    .diag{margin-top:18px;padding:14px 16px;background:#f1f5f9;border-radius:8px;font-size:.82rem;color:#475569;line-height:1.55}
    .diag b{color:#1e293b;display:block;margin-bottom:4px;font-size:.84rem}
    .diag code{background:#fff;padding:2px 6px;border-radius:4px;font-size:.78rem;color:#003874;word-break:break-all}
  </style>
</head>
<body>
<div class="card<?= !$validToken ? ' err' : '' ?>">
  <?php if (!$validToken): ?>
    <span class="badge warn">Reset-Link · Problem</span>
    <h1><?= htmlspecialchars($rInfo['title'], ENT_QUOTES) ?></h1>
    <p><?= htmlspecialchars($rInfo['desc'], ENT_QUOTES) ?></p>
    <div class="actions">
      <a class="primary" href="forgot-password.php">→ Neuen Reset-Link anfordern</a>
      <a class="ghost" href="login.php">← Zurück zum Login</a>
    </div>
    <?php if ($token !== ''): ?>
      <div class="diag">
        <b>Diagnose (für Admin/Entwickler)</b>
        Grund: <code><?= htmlspecialchars($reason, ENT_QUOTES) ?></code><br>
        Token (Anfang): <code><?= htmlspecialchars(substr($token, 0, 16), ENT_QUOTES) ?>…</code><br>
        <?php if ($resetRow): ?>
          E-Mail: <code><?= htmlspecialchars($resetRow['email'], ENT_QUOTES) ?></code><br>
          Erstellt: <code><?= htmlspecialchars((string)$resetRow['created_at'], ENT_QUOTES) ?></code><br>
          Läuft ab: <code><?= htmlspecialchars((string)$resetRow['expires_at'], ENT_QUOTES) ?></code><br>
          Verwendet: <code><?= $resetRow['used_at'] ? htmlspecialchars((string)$resetRow['used_at'], ENT_QUOTES) : '—' ?></code><br>
        <?php endif; ?>
        Server-Zeit: <code><?= htmlspecialchars(date('Y-m-d H:i:s'), ENT_QUOTES) ?></code>
      </div>
    <?php endif; ?>
  <?php else: ?>
    <span class="badge">Neues Passwort</span>
    <h1>Neues Passwort setzen</h1>
    <p>Für: <strong><?= htmlspecialchars($email, ENT_QUOTES) ?></strong></p>
    <?php if ($flash): ?>
      <div class="flash"><?= htmlspecialchars($flash, ENT_QUOTES) ?></div>
    <?php endif; ?>
    <form method="post">
      <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES) ?>">
      <label for="password">Neues Passwort (min. 8 Zeichen)</label>
      <input type="password" id="password" name="password" required minlength="8" autofocus autocomplete="new-password">
      <label for="password_confirm">Passwort bestätigen</label>
      <input type="password" id="password_confirm" name="password_confirm" required minlength="8" autocomplete="new-password">
      <button type="submit">Passwort speichern</button>
    </form>
    <div class="actions" style="margin-top:18px">
      <a class="ghost" href="login.php">← Zurück zum Login</a>
    </div>
  <?php endif; ?>
</div>
</body>
</html>
