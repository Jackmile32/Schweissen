<?php
// =====================================================================
// setup.php — Einmaliger Setup-Wizard
//
// Erstellt den ersten Admin-Account, wenn die users-Tabelle leer ist.
// Sobald mindestens ein User existiert, ist dieser Wizard automatisch
// gesperrt — kein Risiko, dass ein Fremder Admin werden kann.
//
// → Aufruf nach DB-Import: https://deine-domain.de/setup.php
// → Danach: setup.php in FTP umbenennen oder löschen (optional)
// =====================================================================
declare(strict_types=1);
require __DIR__ . '/db.php';
session_start();

// ---------- Sperr-Check: gibt es schon User? ----------
$userCount = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE user_type = 'admin'")->fetchColumn();
$isLocked = $userCount > 0;

// ---------- CSRF ----------
if (empty($_SESSION['csrf_setup'])) {
    $_SESSION['csrf_setup'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_setup'];

// ---------- POST verarbeiten ----------
$flash = ''; $flashType = 'error'; $done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
            throw new RuntimeException('Sicherheitstoken ungültig — bitte Seite neu laden.');
        }
        if ($isLocked) {
            throw new RuntimeException('Setup wurde bereits durchgeführt. Es existieren schon Benutzer-Konten.');
        }
        $firstname = trim((string)($_POST['firstname'] ?? ''));
        $lastname  = trim((string)($_POST['lastname'] ?? ''));
        $email     = trim((string)($_POST['email'] ?? ''));
        $pw1       = (string)($_POST['password'] ?? '');
        $pw2       = (string)($_POST['password_confirm'] ?? '');
        if ($firstname === '' || $lastname === '') throw new RuntimeException('Vor- und Nachname sind Pflicht.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL))   throw new RuntimeException('Bitte gültige E-Mail eingeben.');
        if (strlen($pw1) < 8)                              throw new RuntimeException('Passwort muss mindestens 8 Zeichen lang sein.');
        if ($pw1 !== $pw2)                                  throw new RuntimeException('Die Passwörter stimmen nicht überein.');
        // Doppelt-sicher: erneuter Count direkt vor INSERT (Race-Condition vermeiden)
        $cnt = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($cnt > 0) throw new RuntimeException('Inzwischen wurde bereits ein Konto angelegt. Setup gesperrt.');

        $hash = password_hash($pw1, PASSWORD_DEFAULT);
        $pdo->prepare(
            'INSERT INTO users (user_type, email, password_hash, firstname, lastname, is_active, agb_accepted, agb_accepted_at) ' .
            'VALUES (?, ?, ?, ?, ?, 1, 1, NOW())'
        )->execute(['admin', $email, $hash, $firstname, $lastname]);

        $done = true;
        $flashType = 'ok';
        $flash = 'Admin-Konto erstellt — Sie können sich jetzt einloggen.';
        // CSRF rotieren
        $_SESSION['csrf_setup'] = bin2hex(random_bytes(32));
    } catch (Throwable $e) {
        $flash = $e->getMessage();
        $flashType = 'error';
    }
}
?>
<!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#003874">
  <meta name="robots" content="noindex, nofollow">
  <title>Setup · BC BildungsCenter Cologne</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    *,*::before,*::after{box-sizing:border-box}
    body{font-family:Inter,system-ui,sans-serif;background:linear-gradient(180deg,#fff 0%,#f1f5f9 100%);min-height:100vh;margin:0;color:#1e293b;display:grid;place-items:center;padding:24px}
    .card{max-width:560px;width:100%;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:36px;box-shadow:0 4px 20px rgba(0,0,0,.06);border-top:4px solid #003874}
    .card.lock{border-top-color:#b45309}
    .card.ok{border-top-color:#15803d}
    .badge{display:inline-flex;align-items:center;gap:8px;font-size:.7rem;font-weight:700;color:#003874;background:#e8f0f8;padding:6px 12px;border-radius:99px;letter-spacing:.08em;text-transform:uppercase;margin-bottom:16px}
    .badge.warn{color:#92400e;background:#fef3c7}
    .badge.ok{color:#14532d;background:#dcfce7}
    h1{font-size:1.5rem;margin:0 0 8px;color:#0f172a;letter-spacing:-.01em}
    .lead{margin:0 0 22px;color:#475569;line-height:1.6;font-size:.94rem}
    .row{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:14px}
    @media(max-width:520px){.row{grid-template-columns:1fr}}
    label{display:block;font-size:.84rem;font-weight:600;margin-bottom:5px;color:#1e293b}
    input{width:100%;padding:11px 14px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;font-size:.94rem}
    input:focus{outline:none;border-color:#003874;box-shadow:0 0 0 3px #d1e1f0}
    .field{margin-bottom:14px}
    button{width:100%;padding:13px 18px;background:#003874;color:#fff;border:0;border-radius:99px;font:inherit;font-weight:700;font-size:.95rem;cursor:pointer;margin-top:8px}
    button:hover{background:#002a5a}
    .flash{padding:13px 16px;border-radius:8px;margin-bottom:18px;font-size:.9rem;line-height:1.5}
    .flash.error{background:#fee2e2;color:#7f1d1d;border:1px solid #fecaca}
    .flash.ok{background:#dcfce7;color:#14532d;border:1px solid #bbf7d0}
    .info{margin-top:18px;padding:14px 16px;background:#f1f5f9;border-radius:8px;font-size:.84rem;color:#475569;line-height:1.55}
    .info b{color:#1e293b;display:block;margin-bottom:4px}
    .actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:14px}
    .actions a{display:inline-flex;align-items:center;gap:7px;padding:11px 18px;border-radius:99px;font-weight:700;font-size:.9rem;text-decoration:none}
    .actions a.primary{background:#003874;color:#fff}
    .actions a.primary:hover{background:#002a5a}
    .actions a.ghost{background:#fff;color:#003874;border:1px solid #cbd5e1}
    .step-list{margin:0;padding-left:20px;color:#475569;line-height:1.7;font-size:.92rem}
    .step-list li{margin-bottom:4px}
    code{background:#fff;padding:2px 6px;border-radius:4px;font-size:.84rem;color:#003874;border:1px solid #e2e8f0}
  </style>
</head>
<body>

<?php if ($done): ?>
  <!-- ============ ERFOLG ============ -->
  <div class="card ok">
    <span class="badge ok">Setup abgeschlossen</span>
    <h1>Admin-Konto erstellt</h1>
    <p class="lead">Sie können sich jetzt mit Ihren neuen Login-Daten anmelden und beginnen, das System zu konfigurieren.</p>

    <div class="actions">
      <a class="primary" href="login.php">→ Jetzt einloggen</a>
    </div>

    <div class="info">
      <b>Wichtig — diese Datei löschen oder umbenennen!</b>
      Aus Sicherheitsgründen sollten Sie <code>setup.php</code> per FTP vom Server entfernen oder z. B. in <code>setup.php.bak</code> umbenennen.
      Der Wizard ist zwar automatisch gesperrt (weil schon ein User existiert), aber besser ist die Datei ganz weg.
    </div>
  </div>

<?php elseif ($isLocked): ?>
  <!-- ============ GESPERRT ============ -->
  <div class="card lock">
    <span class="badge warn">Setup gesperrt</span>
    <h1>Setup wurde bereits durchgeführt</h1>
    <p class="lead">
      In der Datenbank existieren bereits <b><?= $userCount ?></b> Benutzer-Konten<?= $adminCount > 0 ? ' (davon ' . $adminCount . ' Admin' . ($adminCount === 1 ? '' : 's') . ')' : '' ?>.
      Aus Sicherheitsgründen kann dieser Wizard nur auf einer komplett leeren Datenbank ausgeführt werden.
    </p>

    <div class="info">
      <b>Sie kommen nicht ins Admin-Backend?</b>
      <ul class="step-list" style="margin-top:8px">
        <?php if ($adminCount > 0): ?>
          <li>Login auf <a href="login.php">/login.php</a> mit Ihrer Admin-E-Mail</li>
          <li>Passwort vergessen? → <a href="forgot-password.php">/forgot-password.php</a></li>
        <?php else: ?>
          <li>Es existieren User, aber keine Admins. Sie müssen einen User in phpMyAdmin zum Admin befördern:<br>
            <code>UPDATE users SET user_type = 'admin' WHERE email = '…';</code>
          </li>
        <?php endif; ?>
        <li>Im Notfall: alle User in phpMyAdmin löschen → diese Seite wieder aufrufen → neuer Admin anlegen</li>
      </ul>
    </div>

    <div class="actions">
      <a class="primary" href="login.php">← Zum Login</a>
    </div>

    <div class="info">
      <b>Tipp:</b> Aus Sicherheitsgründen <code>setup.php</code> komplett vom Server entfernen, sobald nicht mehr benötigt.
    </div>
  </div>

<?php else: ?>
  <!-- ============ FORMULAR ============ -->
  <div class="card">
    <span class="badge">Erst-Einrichtung</span>
    <h1>Ersten Admin anlegen</h1>
    <p class="lead">
      Die Datenbank ist leer. Erstellen Sie hier den ersten Admin-Account — danach läuft alles über das normale Backend, und dieser Wizard sperrt sich automatisch.
    </p>

    <?php if ($flash): ?>
      <div class="flash <?= htmlspecialchars($flashType, ENT_QUOTES) ?>"><?= htmlspecialchars($flash, ENT_QUOTES) ?></div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">

      <div class="row">
        <div class="field">
          <label for="firstname">Vorname *</label>
          <input type="text" id="firstname" name="firstname" required autofocus value="<?= htmlspecialchars($_POST['firstname'] ?? '', ENT_QUOTES) ?>">
        </div>
        <div class="field">
          <label for="lastname">Nachname *</label>
          <input type="text" id="lastname" name="lastname" required value="<?= htmlspecialchars($_POST['lastname'] ?? '', ENT_QUOTES) ?>">
        </div>
      </div>

      <div class="field">
        <label for="email">E-Mail-Adresse *</label>
        <input type="email" id="email" name="email" required placeholder="admin@bumondo.de" value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES) ?>">
      </div>

      <div class="row">
        <div class="field">
          <label for="password">Passwort * (min. 8)</label>
          <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
        </div>
        <div class="field">
          <label for="password_confirm">Passwort bestätigen *</label>
          <input type="password" id="password_confirm" name="password_confirm" required minlength="8" autocomplete="new-password">
        </div>
      </div>

      <button type="submit">Admin-Konto anlegen &amp; Setup abschließen</button>
    </form>

    <div class="info">
      <b>Was passiert beim Klick?</b>
      <ul class="step-list" style="margin-top:8px">
        <li>Ein User-Eintrag mit Rolle <code>admin</code> wird in der Datenbank angelegt</li>
        <li>Sie können sich danach auf <code>/login.php</code> einloggen</li>
        <li>Dieser Wizard sperrt sich automatisch — kein zweiter Aufruf möglich</li>
      </ul>
    </div>
  </div>
<?php endif; ?>

</body>
</html>
