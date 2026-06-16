<?php
// =====================================================================
// employees.php — Mitarbeiter-CRUD für Firmenkonto
// Listet alle Mitarbeitenden + ermöglicht Add/Edit/Delete
// =====================================================================
$REQUIRED_USER_TYPE = 'company';
require __DIR__ . '/auth_check.php';
require __DIR__ . '/_helpers.php';

$uid = (int)$currentUser['id'];
$action = $_GET['action'] ?? '';
$editId = (int)($_GET['id'] ?? 0);
$flash = '';
$flashType = 'success';

// ---------- POST: Save ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'employee_save') {
    csrfCheck();
    $id        = (int)($_POST['id'] ?? 0);
    $firstname = trim((string)($_POST['firstname'] ?? ''));
    $lastname  = trim((string)($_POST['lastname']  ?? ''));
    $email     = trim((string)($_POST['email']     ?? ''));
    $role      = trim((string)($_POST['role']      ?? ''));
    $hireDate  = trim((string)($_POST['hire_date'] ?? ''));

    if ($firstname === '' || $lastname === '') {
        $flash = 'Vor- und Nachname sind Pflichtfelder.'; $flashType = 'error';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $flash = 'E-Mail-Adresse ist ungültig.'; $flashType = 'error';
    } else {
        if ($id > 0) {
            // UPDATE
            $stmt = $pdo->prepare('UPDATE employees SET firstname=?, lastname=?, email=?, role=?, hire_date=? WHERE id=? AND company_user_id=?');
            $stmt->execute([$firstname, $lastname, $email ?: null, $role ?: null, $hireDate ?: null, $id, $uid]);
            $flash = 'Mitarbeiter ' . $firstname . ' ' . $lastname . ' aktualisiert.';
        } else {
            // INSERT
            $stmt = $pdo->prepare('INSERT INTO employees (company_user_id, firstname, lastname, email, role, hire_date, is_active) VALUES (?,?,?,?,?,?,1)');
            $stmt->execute([$uid, $firstname, $lastname, $email ?: null, $role ?: null, $hireDate ?: null]);
            $flash = 'Mitarbeiter ' . $firstname . ' ' . $lastname . ' hinzugefügt.';
        }
        header('Location: employees.php?msg=' . urlencode($flash));
        exit;
    }
}

// ---------- GET: Delete ----------
if ($action === 'delete' && $editId > 0) {
    $stmt = $pdo->prepare('SELECT firstname, lastname FROM employees WHERE id=? AND company_user_id=?');
    $stmt->execute([$editId, $uid]);
    $row = $stmt->fetch();
    if ($row) {
        $pdo->prepare('DELETE FROM employees WHERE id=? AND company_user_id=?')->execute([$editId, $uid]);
        header('Location: employees.php?msg=' . urlencode('Mitarbeiter ' . $row['firstname'] . ' ' . $row['lastname'] . ' gelöscht.'));
        exit;
    }
    header('Location: employees.php');
    exit;
}

// Edit-Modus → Bestehenden laden
$editEmployee = null;
if ($action === 'edit' && $editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM employees WHERE id=? AND company_user_id=?');
    $stmt->execute([$editId, $uid]);
    $editEmployee = $stmt->fetch();
    if (!$editEmployee) { header('Location: employees.php'); exit; }
}

// Liste laden
$stmt = $pdo->prepare(
    "SELECT e.*,
            (SELECT en.module_id FROM employee_enrollments en
              WHERE en.employee_id = e.id AND en.status IN ('active','exam')
              ORDER BY (en.status='exam') DESC LIMIT 1) AS active_mod_id
       FROM employees e
      WHERE e.company_user_id = ?
      ORDER BY e.lastname, e.firstname"
);
$stmt->execute([$uid]);
$employees = $stmt->fetchAll();

$flashMsg = $_GET['msg'] ?? '';

// CSRF-Token initialisieren
$csrf = csrfToken();
?>
<!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="theme-color" content="#003874" />
  <meta name="robots" content="noindex, nofollow" />
  <title>Mitarbeiter verwalten · BC BildungsCenter Cologne</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <style>
    *,*::before,*::after{box-sizing:border-box}
    :root{
      --primary:#003874;--primary-700:#002a5a;--primary-50:#e8f0f8;--primary-100:#d1e1f0;
      --accent:#d97706;--accent-600:#b45309;--accent-50:#fef3e2;
      --success:#16a34a;
      --slate-900:#0f172a;--slate-800:#1e293b;--slate-700:#334155;--slate-600:#475569;--slate-500:#64748b;--slate-400:#94a3b8;--slate-300:#cbd5e1;--slate-200:#e2e8f0;--slate-100:#f1f5f9;--slate-50:#f8fafc;
      --tone:#f1f5f9;--rule:#e2e8f0;
      --r:10px;--r-sm:6px;--r-xs:4px;
      --shadow-1:0 1px 2px rgba(15,23,42,.04),0 1px 3px rgba(15,23,42,.06);
      --shadow-2:0 2px 8px rgba(15,23,42,.08);
      --ease:cubic-bezier(.4,0,.2,1);
    }
    body{font-family:Inter,system-ui,-apple-system,BlinkMacSystemFont,sans-serif;background:var(--tone);color:var(--slate-900);margin:0;font-size:.95rem;line-height:1.5}
    .topbar{background:#fff;border-bottom:1px solid var(--rule);padding:14px 24px;display:flex;align-items:center;justify-content:space-between;gap:16px}
    .topbar a.back{display:inline-flex;align-items:center;gap:8px;color:var(--slate-700);text-decoration:none;font-weight:600;font-size:.9rem}
    .topbar a.back:hover{color:var(--primary)}
    .topbar a.back svg{width:14px;height:14px}
    .brand{font-weight:700;color:var(--slate-900);font-size:1rem}
    .logout{padding:7px 13px;background:#fff;border:1px solid var(--rule);border-radius:var(--r-sm);color:var(--slate-700);text-decoration:none;font-weight:600;font-size:.82rem}
    .logout:hover{border-color:var(--primary);color:var(--primary)}
    .wrap{max-width:1100px;margin:0 auto;padding:32px 24px 64px}
    h1{font-size:1.6rem;margin:0 0 6px;letter-spacing:-.01em}
    .lead{color:var(--slate-600);margin:0 0 28px}
    .flash{padding:14px 18px;border-radius:var(--r-sm);margin-bottom:24px;display:flex;align-items:center;gap:11px;font-size:.92rem;line-height:1.5}
    .flash.success{background:#dcfce7;color:#14532d;border:1px solid #bbf7d0}
    .flash.error{background:#fee2e2;color:#7f1d1d;border:1px solid #fecaca}
    .card{background:#fff;border:1px solid var(--rule);border-radius:var(--r);box-shadow:var(--shadow-1);margin-bottom:24px}
    .card-head{padding:18px 24px;border-bottom:1px solid var(--rule);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
    .card-head h2{margin:0;font-size:1.05rem;font-weight:700}
    .card-body{padding:22px 24px}
    .btn{display:inline-flex;align-items:center;gap:7px;padding:10px 16px;background:var(--primary);color:#fff;border:0;border-radius:var(--r-sm);font-family:inherit;font-size:.88rem;font-weight:600;text-decoration:none;cursor:pointer;transition:background .15s var(--ease)}
    .btn:hover{background:var(--primary-700);color:#fff}
    .btn svg{width:14px;height:14px}
    .btn-ghost{background:#fff;color:var(--primary);border:1px solid var(--primary)}
    .btn-ghost:hover{background:var(--primary-50)}
    .btn-danger{background:#fff;color:#b91c1c;border:1px solid #fecaca}
    .btn-danger:hover{background:#fee2e2}
    .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}
    @media (max-width:640px){.form-grid{grid-template-columns:1fr}}
    .form-row{display:flex;flex-direction:column;gap:7px}
    .form-row.full{grid-column:1/-1}
    label{font-size:.82rem;font-weight:600;color:var(--slate-800)}
    input[type=text],input[type=email],input[type=date]{width:100%;padding:11px 14px;font-family:inherit;font-size:.92rem;border:1px solid var(--slate-300);border-radius:var(--r-sm);background:#fff;color:var(--slate-900);transition:border-color .15s var(--ease),box-shadow .15s var(--ease)}
    input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px var(--primary-100)}
    .form-actions{display:flex;gap:10px;margin-top:18px;justify-content:flex-end;flex-wrap:wrap}
    table.emp-list{width:100%;border-collapse:collapse;font-size:.9rem}
    table.emp-list th{text-align:left;padding:11px 16px;font-size:.7rem;letter-spacing:.08em;text-transform:uppercase;font-weight:700;color:var(--slate-500);background:var(--slate-50);border-bottom:1px solid var(--rule)}
    table.emp-list td{padding:14px 16px;border-bottom:1px solid var(--rule);vertical-align:middle}
    table.emp-list tr:last-child td{border-bottom:0}
    table.emp-list tr:hover{background:var(--slate-50)}
    .ename{display:flex;align-items:center;gap:11px}
    .avatar{display:grid;place-items:center;width:36px;height:36px;border-radius:50%;background:var(--primary-50);color:var(--primary);font-weight:700;font-size:.78rem;border:1px solid var(--primary-100)}
    .ename b{font-size:.9rem;color:var(--slate-900);font-weight:700;display:block}
    .ename small{font-size:.74rem;color:var(--slate-500)}
    .actions{display:inline-flex;gap:6px}
    .a-edit,.a-del{display:inline-flex;align-items:center;gap:5px;padding:6px 10px;border-radius:var(--r-xs);font-size:.78rem;font-weight:600;text-decoration:none;border:1px solid transparent}
    .a-edit{color:var(--primary);background:var(--primary-50)}
    .a-edit:hover{background:var(--primary-100)}
    .a-del{color:#b91c1c;background:#fee2e2}
    .a-del:hover{background:#fecaca}
    .a-edit svg,.a-del svg{width:13px;height:13px}
    .empty{padding:48px 24px;text-align:center;color:var(--slate-500)}
    .empty svg{width:54px;height:54px;color:var(--slate-300);margin-bottom:12px}
    .empty b{display:block;color:var(--slate-700);font-size:1.05rem;margin-bottom:6px}
  </style>
</head>
<body>

<div class="topbar">
  <a class="back" href="dashboard-unternehmen.php">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
    Zurück zum Dashboard
  </a>
  <span class="brand"><?= e($currentUser['display_name']) ?></span>
  <a class="logout" href="logout.php">Abmelden</a>
</div>

<div class="wrap">
  <h1>Mitarbeiter verwalten</h1>
  <p class="lead">Erfassen, bearbeiten und löschen Sie Mitarbeitende Ihres Firmenkontos.</p>

  <?php if ($flashMsg): ?>
    <div class="flash success">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" style="width:18px;height:18px;flex:none"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
      <?= e($flashMsg) ?>
    </div>
  <?php endif; ?>
  <?php if ($flash): ?>
    <div class="flash <?= e($flashType) ?>"><?= e($flash) ?></div>
  <?php endif; ?>

  <!-- Form: Add/Edit -->
  <div class="card">
    <div class="card-head">
      <h2><?= $editEmployee ? 'Mitarbeiter bearbeiten' : 'Neuen Mitarbeiter hinzufügen' ?></h2>
      <?php if ($editEmployee): ?><a class="btn btn-ghost" href="employees.php">Abbrechen</a><?php endif; ?>
    </div>
    <div class="card-body">
      <form method="post" action="employees.php">
        <input type="hidden" name="form" value="employee_save">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="id" value="<?= (int)($editEmployee['id'] ?? 0) ?>">
        <div class="form-grid">
          <div class="form-row">
            <label for="firstname">Vorname *</label>
            <input type="text" id="firstname" name="firstname" required autocomplete="given-name" value="<?= e($editEmployee['firstname'] ?? '') ?>">
          </div>
          <div class="form-row">
            <label for="lastname">Nachname *</label>
            <input type="text" id="lastname" name="lastname" required autocomplete="family-name" value="<?= e($editEmployee['lastname'] ?? '') ?>">
          </div>
          <div class="form-row">
            <label for="email">E-Mail (optional)</label>
            <input type="email" id="email" name="email" autocomplete="email" value="<?= e($editEmployee['email'] ?? '') ?>" placeholder="mitarbeiter@firma.de">
          </div>
          <div class="form-row">
            <label for="role">Rolle / Position</label>
            <input type="text" id="role" name="role" value="<?= e($editEmployee['role'] ?? '') ?>" placeholder="z. B. Schweißer · seit 2020">
          </div>
          <div class="form-row">
            <label for="hire_date">Einstellungsdatum</label>
            <input type="date" id="hire_date" name="hire_date" value="<?= e($editEmployee['hire_date'] ?? '') ?>">
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn">
            <?= $editEmployee ? 'Änderungen speichern' : 'Mitarbeiter hinzufügen' ?>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- Liste -->
  <div class="card">
    <div class="card-head">
      <h2><?= count($employees) ?> Mitarbeitende</h2>
    </div>
    <?php if (empty($employees)): ?>
      <div class="empty">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
        <b>Noch keine Mitarbeitenden</b>
        <span>Tragen Sie oben den ersten Mitarbeitenden ein.</span>
      </div>
    <?php else: ?>
      <table class="emp-list">
        <thead>
          <tr>
            <th>Mitarbeitende/r</th>
            <th>E-Mail</th>
            <th>Aktives Modul</th>
            <th>Einstellung</th>
            <th style="text-align:right">Aktion</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($employees as $e): ?>
          <tr>
            <td>
              <div class="ename">
                <span class="avatar"><?= e(initials($e['firstname'], $e['lastname'])) ?></span>
                <div>
                  <b><?= e($e['firstname'].' '.$e['lastname']) ?></b>
                  <small><?= e($e['role'] ?? '—') ?></small>
                </div>
              </div>
            </td>
            <td><?= e($e['email'] ?: '—') ?></td>
            <td><?= e($e['active_mod_id'] ?: '—') ?></td>
            <td><?= e($e['hire_date'] ? fmtDate($e['hire_date']) : '—') ?></td>
            <td style="text-align:right">
              <span class="actions">
                <a class="a-edit" href="employees.php?action=edit&id=<?= (int)$e['id'] ?>">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                  Bearbeiten
                </a>
                <a class="a-del" href="employees.php?action=delete&id=<?= (int)$e['id'] ?>" onclick="return confirm('Mitarbeiter \'<?= e(addslashes($e['firstname'].' '.$e['lastname'])) ?>\' wirklich löschen?');">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 01-2 2H8a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>
                  Löschen
                </a>
              </span>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>

</body>
</html>
