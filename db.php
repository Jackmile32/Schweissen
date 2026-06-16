<?php
// =====================================================================
// db.php — Zentrale Datenbank-Verbindung (PDO)
// Konfiguriert für Laragon (lokal) + Strato (Produktion)
// =====================================================================
declare(strict_types=1);

// Zeitzone — Europe/Berlin für konsistente Zeitstempel
date_default_timezone_set('Europe/Berlin');

// ---------------------------------------------------------------------
// Umgebungs-Erkennung: lokal (Laragon) vs. Produktion (Strato)
// ---------------------------------------------------------------------
$host = $_SERVER['HTTP_HOST'] ?? '';
$isLocal = in_array($host, ['localhost', '127.0.0.1', 'bildungscenter.test', 'bc-schweiss.test'], true)
        || str_contains($host, '.test')
        || str_contains($host, '.localhost')
        || str_contains($host, 'laragon');

if ($isLocal) {
    // -------- LARAGON / LOKAL --------
    // Laragon-Standard: root-User OHNE Passwort
    define('DB_HOST', '127.0.0.1');
    define('DB_PORT', 3306);
    define('DB_NAME', 'bc_schweiss');
    define('DB_USER', 'root');
    define('DB_PASS', '');           // ← Laragon-Standard = leer
} else {
    // -------- STRATO / PRODUKTION (bumondo.de) --------
    define('DB_HOST', 'database-5020549857.webspace-host.com');
    define('DB_PORT', 3306);
    define('DB_NAME', 'dbs15721274');
    define('DB_USER', 'dbu1691777');
    define('DB_PASS', 'Mondeogt25'); // ← dein Strato-DB-Passwort
}

// ---------------------------------------------------------------------
// PDO-Verbindung aufbauen
// ---------------------------------------------------------------------
try {
    $pdo = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME),
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            // MySQL-Server auf Europe/Berlin stellen + UTF-8
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+01:00', NAMES utf8mb4",
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    if ($isLocal) {
        // Lokal: Fehlerdetails zeigen (zum Debuggen)
        die(
            '<div style="font-family:system-ui,sans-serif;max-width:560px;margin:60px auto;padding:30px;background:#fff;border:1px solid #fecaca;border-left:4px solid #b91c1c;border-radius:10px">'
          . '<h2 style="color:#7f1d1d;margin:0 0 10px">Datenbankverbindung fehlgeschlagen</h2>'
          . '<p style="color:#475569;margin:0 0 14px;line-height:1.5">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>'
          . '<details style="font-size:.88rem;color:#64748b"><summary style="cursor:pointer;font-weight:600;color:#1e293b">Mögliche Ursachen</summary>'
          . '<ul style="line-height:1.7;margin:10px 0 0">'
          . '<li>MySQL-Dienst läuft nicht (Laragon → Start All)</li>'
          . '<li>Datenbank <code>' . DB_NAME . '</code> existiert noch nicht (in phpMyAdmin anlegen)</li>'
          . '<li>root-Passwort stimmt nicht (Laragon-Standard ist leer)</li>'
          . '<li>SQL-Schema (database.sql) noch nicht importiert</li>'
          . '</ul></details></div>'
        );
    } else {
        // Produktion: nur generische Meldung
        error_log('[DB] ' . $e->getMessage());
        die('Datenbankverbindung aktuell nicht möglich. Bitte versuchen Sie es in wenigen Minuten erneut.');
    }
}

// =====================================================================
// Helfer-Funktion: Fehlerseite im Site-Design anzeigen
// =====================================================================
function showErrorPage(string $title, string $message, string $backUrl, string $backLabel = 'Zurück'): void {
    http_response_code(400);
    $t = htmlspecialchars($title,    ENT_QUOTES, 'UTF-8');
    $m = htmlspecialchars($message,  ENT_QUOTES, 'UTF-8');
    $u = htmlspecialchars($backUrl,  ENT_QUOTES, 'UTF-8');
    $l = htmlspecialchars($backLabel,ENT_QUOTES, 'UTF-8');
    echo <<<HTML
<!doctype html>
<html lang="de"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>$t · BC BildungsCenter Cologne</title>
<style>
  *,*::before,*::after{box-sizing:border-box}
  body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:#f8fafc;color:#1e293b;margin:0;min-height:100vh;display:grid;place-items:center;padding:24px}
  .card{max-width:520px;width:100%;background:#fff;border:1px solid #e2e8f0;border-top:4px solid #d97706;border-radius:10px;padding:36px;box-shadow:0 4px 16px rgba(0,0,0,.06)}
  .badge{display:inline-flex;align-items:center;gap:8px;font-size:.72rem;font-weight:700;color:#92400e;background:#fef3c7;padding:6px 12px;border-radius:99px;letter-spacing:.06em;text-transform:uppercase;margin-bottom:14px}
  h1{font-size:1.35rem;color:#1e293b;margin:0 0 10px;letter-spacing:-.01em}
  p{line-height:1.6;margin:0 0 28px;color:#475569;font-size:.95rem}
  a{display:inline-flex;align-items:center;gap:8px;padding:11px 20px;background:#003874;color:#fff;text-decoration:none;border-radius:6px;font-weight:600;font-size:.9rem;transition:background .15s}
  a:hover{background:#002a5a}
</style></head><body>
<div class="card">
  <span class="badge">Fehler</span>
  <h1>$t</h1>
  <p>$m</p>
  <a href="$u">← $l</a>
</div></body></html>
HTML;
    exit;
}
