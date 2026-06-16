<?php
// =====================================================================
// admin-user.php — Kunden-Detail mit Tab-Layout
//
// Tabs:
//   · Übersicht (Stammdaten + Interne Notiz)
//   · Module (für Teilnehmer: Enrollments | für Firma: Mitarbeitende)
//   · Termine (für Teilnehmer)
//   · Zertifikate (für Teilnehmer)
//   · Rechnungen (für Firma)
//   · Buchungen (für Firma)
//   · Dateien (alle Uploads)
//   · Aktivität (zeitliche Timeline)
// =====================================================================
$REQUIRED_USER_TYPE = 'admin';
require __DIR__ . '/auth_check.php';
require __DIR__ . '/_helpers.php';

// ---------- Auto-Migration: internal_note Spalte ----------
require_once __DIR__ . '/db.php';
try {
    $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'internal_note'")->fetch();
    if (!$col) $pdo->exec("ALTER TABLE users ADD COLUMN internal_note TEXT NULL");
} catch (Throwable $e) { /* ignore */ }

require __DIR__ . '/_admin_actions.php';

$uid = (int)($_GET['id'] ?? 0);
if ($uid <= 0) { header('Location: admin.php'); exit; }

// User laden
$stmt = $pdo->prepare(
    'SELECT id, user_type, email, firstname, lastname, company_name, contact_person, phone, language,
            is_active, created_at, last_login_at, internal_note
       FROM users WHERE id = ?'
);
$stmt->execute([$uid]);
$user = $stmt->fetch();
if (!$user) {
    $_SESSION['admin_flash'] = 'Benutzer nicht gefunden.';
    $_SESSION['admin_flash_type'] = 'error';
    header('Location: admin.php');
    exit;
}

$csrf = csrfToken();
$selfUrl = 'admin-user.php?id=' . $uid;
$isCompany = $user['user_type'] === 'company';
$isAdmin   = $user['user_type'] === 'admin';
$displayName = $isCompany ? ($user['company_name'] ?: $user['email']) : trim(($user['firstname'] ?? '') . ' ' . ($user['lastname'] ?? ''));
if (!$displayName) $displayName = $user['email'];
$initials = strtoupper(mb_substr($displayName, 0, 2));
$customerNo = 'K-' . str_pad((string)$user['id'], 5, '0', STR_PAD_LEFT);

// Module-Lookup
$moduleList  = $pdo->query('SELECT id, name_de, iso_code FROM modules ORDER BY sort_order')->fetchAll();
$moduleNames = [];
foreach ($moduleList as $m) $moduleNames[$m['id']] = $m['name_de'];

// Daten dieses Users
$enrollments = []; $events = []; $certs = []; $uploads = [];
$employees = []; $bookings = []; $invoices = [];

if (!$isCompany && !$isAdmin) {
    $stmt = $pdo->prepare('SELECT * FROM enrollments WHERE user_id = ? ORDER BY module_id');
    $stmt->execute([$uid]); $enrollments = $stmt->fetchAll();
    $stmt = $pdo->prepare('SELECT * FROM events WHERE user_id = ? ORDER BY event_date DESC, start_time DESC LIMIT 50');
    $stmt->execute([$uid]); $events = $stmt->fetchAll();
    $stmt = $pdo->prepare('SELECT * FROM certificates WHERE user_id = ? ORDER BY status, issued_date DESC');
    $stmt->execute([$uid]); $certs = $stmt->fetchAll();
    $stmt = $pdo->prepare("SELECT 'cert' AS source, id, title, file_path, created_at FROM certificates WHERE user_id = ? AND file_path IS NOT NULL ORDER BY created_at DESC");
    $stmt->execute([$uid]); $uploads = $stmt->fetchAll();
}
$companyCerts = [];          // employee_certificates
$companyKpi = [];            // KPI-Werte
$compliancePct = 0;          // % der MA mit gültiger TÜV-Prüfung
$empWithValidCert = 0;
$modDist = [];               // Modul-Verteilung pro Modul
$modDistMax = 0;

if ($isCompany) {
    // Mitarbeitende + aktive Modul-Info per Sub-Select
    $stmt = $pdo->prepare(
        "SELECT e.*,
                (SELECT en.module_id FROM employee_enrollments en
                  WHERE en.employee_id = e.id AND en.status IN ('active','exam')
                  ORDER BY (en.status='exam') DESC LIMIT 1) AS active_mod_id,
                (SELECT en.status FROM employee_enrollments en
                  WHERE en.employee_id = e.id AND en.status IN ('active','exam','completed','planned')
                  ORDER BY (en.status='exam') DESC, (en.status='active') DESC LIMIT 1) AS active_mod_status,
                (SELECT en.progress_percent FROM employee_enrollments en
                  WHERE en.employee_id = e.id AND en.status IN ('active','exam')
                  ORDER BY (en.status='exam') DESC LIMIT 1) AS active_mod_pct,
                (SELECT en.expected_end_date FROM employee_enrollments en
                  WHERE en.employee_id = e.id AND en.status IN ('active','exam')
                  ORDER BY (en.status='exam') DESC LIMIT 1) AS active_mod_end
           FROM employees e
          WHERE e.company_user_id = ? AND e.is_active = 1
          ORDER BY e.lastname, e.firstname"
    );
    $stmt->execute([$uid]); $employees = $stmt->fetchAll();

    // Buchungen mit Fortschritts-Aggregat
    $stmt = $pdo->prepare(
        "SELECT b.*, m.name_de AS module_name,
                (SELECT ROUND(AVG(en.progress_percent)) FROM employee_enrollments en
                  JOIN employees emp ON emp.id = en.employee_id
                 WHERE emp.company_user_id = ? AND en.module_id = b.module_id AND en.status IN ('active','exam')
                ) AS avg_progress
           FROM bookings b JOIN modules m ON m.id = b.module_id
          WHERE b.company_user_id = ?
          ORDER BY (b.status='requested') DESC, b.created_at DESC"
    );
    $stmt->execute([$uid, $uid]); $bookings = $stmt->fetchAll();

    // Rechnungen
    $stmt = $pdo->prepare('SELECT * FROM invoices WHERE company_user_id = ? ORDER BY issue_date DESC');
    $stmt->execute([$uid]); $invoices = $stmt->fetchAll();

    // Mitarbeiter-Zertifikate (employee_certificates)
    $stmt = $pdo->prepare(
        "SELECT ec.*, e.firstname, e.lastname
           FROM employee_certificates ec
           JOIN employees e ON e.id = ec.employee_id
          WHERE e.company_user_id = ?
          ORDER BY ec.valid_until IS NULL, ec.valid_until ASC"
    );
    $stmt->execute([$uid]); $companyCerts = $stmt->fetchAll();

    // Cert-Statistik berechnen (live aus valid_until)
    $certValid = $certExpiring = $certExpired = 0;
    foreach ($companyCerts as &$cc) {
        $cc['_status_calc'] = $cc['status'] === 'valid' ? calcCertStatus($cc['valid_until']) : $cc['status'];
        if ($cc['_status_calc'] === 'valid') $certValid++;
        elseif ($cc['_status_calc'] === 'expiring') $certExpiring++;
        elseif ($cc['_status_calc'] === 'expired') $certExpired++;
    }
    unset($cc);

    // Compliance: wieviel % der MA haben min. 1 gültiges TÜV-Zertifikat?
    foreach ($employees as $emp) {
        foreach ($companyCerts as $cc) {
            if ((int)$cc['employee_id'] === (int)$emp['id']
                && $cc['cert_type'] === 'tuv'
                && in_array($cc['_status_calc'], ['valid','expiring'], true)) {
                $empWithValidCert++; break;
            }
        }
    }
    $employeesCount = count($employees);
    $compliancePct = $employeesCount > 0 ? (int)round($empWithValidCert * 100 / $employeesCount) : 0;

    // Modul-Verteilung
    $stmt = $pdo->prepare(
        "SELECT en.module_id, COUNT(*) AS cnt
           FROM employee_enrollments en
           JOIN employees e ON e.id = en.employee_id
          WHERE e.company_user_id = ? AND en.status IN ('active','exam')
          GROUP BY en.module_id"
    );
    $stmt->execute([$uid]);
    $modDistRaw = [];
    foreach ($stmt as $row) $modDistRaw[$row['module_id']] = (int)$row['cnt'];
    $modDistMax = $modDistRaw ? max($modDistRaw) : 0;
    foreach ($moduleList as $m) {
        if (!empty($modDistRaw[$m['id']])) $modDist[$m['id']] = $modDistRaw[$m['id']];
    }

    // Rechnungs-Summen
    $sumOpenStmt = $pdo->prepare("SELECT COALESCE(SUM(amount_eur),0) FROM invoices WHERE company_user_id=? AND status IN ('open','overdue')");
    $sumOpenStmt->execute([$uid]);
    $sumOpen = (float)$sumOpenStmt->fetchColumn();

    $sumYearStmt = $pdo->prepare("SELECT COALESCE(SUM(amount_eur),0) FROM invoices WHERE company_user_id=? AND YEAR(issue_date)=?");
    $sumYearStmt->execute([$uid, (int)date('Y')]);
    $sumYear = (float)$sumYearStmt->fetchColumn();

    // KPI-Aggregate
    $employeesInQual = 0;
    foreach ($employees as $emp) {
        if (in_array($emp['active_mod_status'], ['active','exam'], true)) $employeesInQual++;
    }
    $activeBookingsRun = count(array_filter($bookings, fn($b) => $b['status'] === 'running'));
    $bookingsPlanned   = count(array_filter($bookings, fn($b) => in_array($b['status'], ['confirmed','requested'], true)));

    $companyKpi = [
        'employees'       => $employeesCount,
        'in_qual'         => $employeesInQual,
        'bookings_run'    => $activeBookingsRun,
        'bookings_pen'    => $bookingsPlanned,
        'certs_valid'     => $certValid + $certExpiring,
        'certs_expiring'  => $certExpiring,
        'sum_open'        => $sumOpen,
        'sum_year'        => $sumYear,
    ];
}

// Aktivitäts-Timeline aggregieren
$activity = [];
foreach ($events as $ev) {
    $activity[] = [
        'ts' => $ev['event_date'] . ' ' . ($ev['start_time'] ?: '00:00:00'),
        'icon' => '📅',
        'type' => 'Termin',
        'title' => $ev['title'],
        'sub' => ucfirst($ev['event_type']) . ($ev['location'] ? ' · ' . $ev['location'] : ''),
    ];
}
foreach ($certs as $c) {
    $activity[] = [
        'ts' => ($c['issued_date'] ?? $c['created_at']) . ' 00:00:00',
        'icon' => '🏆',
        'type' => $c['status'] === 'issued' ? 'Zertifikat ausgestellt' : 'Zertifikat ' . $c['status'],
        'title' => $c['title'],
        'sub' => $c['norm_ref'] ?: '',
    ];
}
foreach ($enrollments as $en) {
    $activity[] = [
        'ts' => ($en['start_date'] ?? $en['created_at']) . ' 00:00:00',
        'icon' => '📚',
        'type' => 'Modul-Belegung',
        'title' => $en['module_id'] . ' · ' . ($moduleNames[$en['module_id']] ?? ''),
        'sub' => 'Status: ' . $en['status'] . ' · ' . (int)$en['progress_percent'] . '%',
    ];
}
foreach ($bookings as $b) {
    $activity[] = [
        'ts' => $b['created_at'],
        'icon' => '📋',
        'type' => 'Buchung ' . $b['status'],
        'title' => 'Modul ' . $b['module_id'] . ' · ' . $b['module_name'],
        'sub' => (int)$b['participant_count'] . ' Teilnehmer' . ($b['notes'] ? ' · ' . mb_substr($b['notes'], 0, 60) : ''),
    ];
}
foreach ($invoices as $i) {
    $activity[] = [
        'ts' => $i['issue_date'] . ' 00:00:00',
        'icon' => '💶',
        'type' => 'Rechnung ' . $i['status'],
        'title' => $i['invoice_number'] . ' · ' . fmtEur((float)$i['amount_eur']),
        'sub' => $i['description'],
    ];
}
if ($user['last_login_at']) {
    $activity[] = [
        'ts' => $user['last_login_at'],
        'icon' => '🔑',
        'type' => 'Letzter Login',
        'title' => 'Anmeldung im Portal',
        'sub' => '',
    ];
}
$activity[] = [
    'ts' => $user['created_at'],
    'icon' => '✨',
    'type' => 'Konto angelegt',
    'title' => 'Registrierung',
    'sub' => '',
];
usort($activity, fn($a, $b) => strcmp($b['ts'], $a['ts']));
$activity = array_slice($activity, 0, 30);
$activityCount = count($activity);

// Edit-Modi
$editEvent = null;
if (isset($_GET['edit_event'])) {
    $s = $pdo->prepare('SELECT * FROM events WHERE id = ? AND user_id = ?');
    $s->execute([(int)$_GET['edit_event'], $uid]); $editEvent = $s->fetch() ?: null;
}
$editCert = null;
if (isset($_GET['edit_cert'])) {
    $s = $pdo->prepare('SELECT * FROM certificates WHERE id = ? AND user_id = ?');
    $s->execute([(int)$_GET['edit_cert'], $uid]); $editCert = $s->fetch() ?: null;
}
$editEnrollment = null;
if (isset($_GET['edit_enrollment'])) {
    $s = $pdo->prepare('SELECT * FROM enrollments WHERE id = ? AND user_id = ?');
    $s->execute([(int)$_GET['edit_enrollment'], $uid]); $editEnrollment = $s->fetch() ?: null;
}

// Tab-Bestimmung (URL ?tab=X oder Edit-Mode)
$activeTab = $_GET['tab'] ?? 'overview';
if ($editEvent)       $activeTab = 'events';
if ($editCert)        $activeTab = 'certs';
if ($editEnrollment)  $activeTab = 'modules';
$allowedTabs = ['overview','modules','events','certs','uploads','employees','bookings','company-certs','invoices','activity'];
if (!in_array($activeTab, $allowedTabs, true)) $activeTab = 'overview';

require __DIR__ . '/_dashboard_shell.php';
dash_head($displayName . ' · Admin');
?>
<style>
  /* Action-Bar */
  .action-bar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:18px}
  .back-link{display:inline-flex;align-items:center;gap:6px;color:var(--slate-600);text-decoration:none;font-size:.9rem;font-weight:600;padding:8px 12px;border-radius:99px;transition:background .15s var(--ease),color .15s var(--ease)}
  .back-link:hover{background:var(--slate-100);color:var(--slate-900)}
  .back-link svg{width:14px;height:14px}
  .action-bar .spacer{flex:1}
  .action-btn{display:inline-flex;align-items:center;gap:7px;padding:9px 14px;background:#fff;border:1px solid var(--slate-200);border-radius:99px;color:var(--slate-700);text-decoration:none;font-size:.86rem;font-weight:600;cursor:pointer;font-family:inherit;transition:all .15s var(--ease)}
  .action-btn:hover{border-color:var(--slate-300);background:var(--slate-50);text-decoration:none}
  .action-btn.btn-warn:hover{border-color:var(--warn);color:var(--warn);background:var(--warn-50)}
  .action-btn.btn-danger:hover{border-color:var(--danger);color:var(--danger);background:var(--danger-50)}
  .action-btn svg{width:13px;height:13px}

  /* Rollen-Dropdown in der Action-Bar */
  .role-form{
    display:inline-flex;align-items:center;gap:6px;
    padding:4px 6px 4px 12px;
    background:#fff;border:1px solid var(--slate-200);border-radius:99px;
  }
  .role-form .rf-label{
    display:inline-flex;align-items:center;gap:6px;
    color:var(--slate-600);font-size:.84rem;font-weight:600;white-space:nowrap;
  }
  .role-form .rf-label svg{width:14px;height:14px;color:var(--slate-500)}
  .role-form select{
    appearance:none;-webkit-appearance:none;
    padding:6px 28px 6px 12px;
    background:var(--slate-50) url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2.4' stroke-linecap='round' stroke-linejoin='round'><polyline points='6 9 12 15 18 9'/></svg>") no-repeat right 10px center;
    border:1px solid var(--slate-200);border-radius:99px;
    font:inherit;font-size:.84rem;font-weight:600;color:var(--slate-800);
    cursor:pointer;line-height:1.2;
  }
  .role-form select:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(0,56,116,.1)}
  .role-form .rf-save{
    padding:6px 13px;background:var(--primary);color:#fff;border:0;border-radius:99px;
    font:inherit;font-size:.82rem;font-weight:700;cursor:pointer;
    transition:background .15s var(--ease);
  }
  .role-form .rf-save:hover{background:var(--primary-700)}

  /* Profil-Card */
  .profile-card{background:#fff;border:1px solid var(--rule);border-radius:var(--r);padding:22px 26px;display:flex;align-items:center;gap:20px;flex-wrap:wrap;margin-bottom:24px;box-shadow:var(--shadow-1)}
  .profile-card .pc-avatar{display:grid;place-items:center;width:64px;height:64px;border-radius:50%;color:#fff;font-weight:800;font-size:1.4rem;letter-spacing:-.02em;flex:none}
  .profile-card .pc-avatar.t-p{background:linear-gradient(135deg,#3b82f6,#06b6d4)}
  .profile-card .pc-avatar.t-c{background:linear-gradient(135deg,#0f172a,#475569)}
  .profile-card .pc-avatar.t-a{background:linear-gradient(135deg,#d97706,#dc2626)}
  .profile-card .pc-info{flex:1;min-width:200px}
  .profile-card .pc-info h2{margin:0 0 4px;font-size:1.4rem;color:var(--slate-900);font-weight:700;letter-spacing:-.01em}
  .profile-card .pc-info .meta{color:var(--slate-600);font-size:.9rem;display:flex;flex-wrap:wrap;gap:4px 18px}
  .profile-card .pc-info .meta b{color:var(--slate-700)}
  .profile-card .pc-right{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
  .kunden-nr-box{background:#fff;border:2px solid var(--primary);border-radius:10px;padding:10px 16px;text-align:center;display:flex;flex-direction:column;gap:2px;line-height:1}
  .kunden-nr-box .kn-label{font-size:.62rem;color:var(--slate-500);letter-spacing:.12em;text-transform:uppercase;font-weight:700}
  .kunden-nr-box .kn-val{font-size:1.25rem;color:var(--primary);font-weight:800;letter-spacing:-.02em;font-family:'JetBrains Mono','Menlo','Consolas',monospace}
  .status-badge{display:inline-flex;align-items:center;padding:7px 16px;border-radius:99px;font-size:.86rem;font-weight:700}
  .status-badge.s-ok{background:#dcfce7;color:#15803d}
  .status-badge.s-bad{background:#fee2e2;color:#b91c1c}

  /* Tabs */
  .tabs-bar{display:flex;align-items:center;gap:4px;border-bottom:1px solid var(--rule);margin-bottom:24px;overflow-x:auto;-webkit-overflow-scrolling:touch}
  .tab-link{display:inline-flex;align-items:center;gap:8px;padding:14px 18px;color:var(--slate-600);text-decoration:none;font-size:.95rem;font-weight:600;border-bottom:2px solid transparent;margin-bottom:-1px;white-space:nowrap;background:transparent;border-left:0;border-right:0;border-top:0;cursor:pointer;font-family:inherit;transition:color .15s var(--ease),border-color .15s var(--ease)}
  .tab-link:hover{color:var(--slate-900);text-decoration:none}
  .tab-link.active{color:var(--slate-900);border-bottom-color:var(--slate-900);font-weight:700}
  .tab-link .tab-count{display:inline-grid;place-items:center;min-width:20px;height:20px;padding:0 6px;background:var(--slate-100);color:var(--slate-600);border-radius:99px;font-size:.7rem;font-weight:700}
  .tab-link.active .tab-count{background:var(--slate-900);color:#fff}
  .tab-link svg{width:16px;height:16px;color:var(--slate-500);transition:color .15s var(--ease)}
  .tab-link.active svg{color:var(--slate-900)}

  /* Tab-Inhalte — flex-column für vertikales Spacing zwischen Sektionen */
  .tab-pane{display:none}
  .tab-pane.active{display:flex;flex-direction:column;gap:20px}

  /* Section-Card — einheitlicher Container für Form/Liste pro Sektion */
  .section-card{background:#fff;border:1px solid var(--rule);border-radius:var(--r);box-shadow:var(--shadow-1);overflow:hidden}
  .section-card .sc-head{
    padding:14px 22px;
    border-bottom:1px solid var(--rule);
    background:var(--slate-50);
    display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;
  }
  .section-card .sc-head h3{
    margin:0;font-size:.95rem;color:var(--slate-900);font-weight:700;
    display:flex;align-items:center;gap:9px;letter-spacing:-.005em;
  }
  .section-card .sc-head h3 svg{width:18px;height:18px;color:var(--primary);flex:none}
  .section-card .sc-head .sc-meta{
    display:flex;align-items:center;gap:8px;
    font-size:.82rem;color:var(--slate-500);font-weight:600;
  }
  .section-card .sc-head .sc-count{
    display:inline-grid;place-items:center;min-width:24px;height:22px;padding:0 8px;
    background:#fff;border:1px solid var(--rule);border-radius:99px;
    font-size:.74rem;color:var(--slate-700);font-weight:700;
  }
  .section-card .sc-head .sc-cancel{
    color:var(--slate-600);text-decoration:none;font-size:.84rem;font-weight:600;
    padding:5px 12px;border-radius:99px;border:1px solid transparent;transition:all .15s var(--ease);
  }
  .section-card .sc-head .sc-cancel:hover{background:#fff;border-color:var(--slate-200);color:var(--slate-900)}
  .section-card .sc-body{padding:22px 24px}
  .section-card .sc-body.tight{padding:0;overflow-x:auto;-webkit-overflow-scrolling:touch}
  .section-card .sc-body.empty{padding:38px 24px;text-align:center;color:var(--slate-500)}

  /* Form-Sektion: leichte primäre Akzent-Linie oben */
  .section-card.form-section{border-top:3px solid var(--primary)}
  .section-card.form-section .sc-head{background:#fff}
  .section-card.form-section .sc-head h3 svg{color:var(--primary)}

  /* Edit-Modus: Akzent-Linie in oranger Farbe */
  .section-card.edit-mode{border-top:3px solid var(--accent);box-shadow:0 0 0 3px rgba(217,119,6,.1), var(--shadow-2)}
  .section-card.edit-mode .sc-head{background:var(--accent-50)}
  .section-card.edit-mode .sc-head h3{color:var(--accent-600)}
  .section-card.edit-mode .sc-head h3 svg{color:var(--accent-600)}

  /* List-Sektion: kein extra Top-Akzent (neutral) */
  .section-card.list-section{}

  /* Innerhalb List-Section: Tabelle randlos darstellen */
  .section-card .a-table{min-width:540px}
  .section-card .a-table thead th{background:transparent;border-bottom:1px solid var(--rule)}
  .section-card .a-table tbody tr:last-child td{border-bottom:0}

  /* Detail-Karte (Übersicht: Konto-Daten + Notiz) — als section-card */
  .detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px}
  @media (max-width:840px){.detail-grid{grid-template-columns:1fr}}
  .kv-table{width:100%;border-collapse:collapse}
  .kv-table tr{border-bottom:1px solid var(--rule)}
  .kv-table tr:last-child{border-bottom:0}
  .kv-table td{padding:11px 0;font-size:.92rem;vertical-align:top;border:0}
  .kv-table td:first-child{color:var(--slate-500);width:38%;font-weight:500}
  .kv-table td:last-child{color:var(--slate-900);font-weight:600}
  .kv-table .v-mono{font-family:'JetBrains Mono','Menlo','Consolas',monospace;color:var(--primary)}

  /* Notiz-Form */
  .note-form textarea{width:100%;min-height:130px;padding:12px 14px;border:1px solid var(--slate-300);border-radius:var(--r-sm);font-family:inherit;font-size:.95rem;color:var(--slate-900);resize:vertical;line-height:1.5}
  .note-form textarea::placeholder{color:var(--slate-400)}
  .note-form textarea:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(0,56,116,.1)}
  .note-form button{margin-top:10px;padding:8px 16px;background:#fff;border:1px solid var(--slate-200);border-radius:99px;color:var(--slate-700);font-weight:600;font-size:.88rem;cursor:pointer;font-family:inherit;transition:all .15s var(--ease)}
  .note-form button:hover{border-color:var(--primary);color:var(--primary);background:var(--slate-50)}

  /* Existing styles */
  .a-table{width:100%;border-collapse:collapse;font-size:.88rem;min-width:560px}
  .a-table th{text-align:left;padding:11px 18px;font-size:.68rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--slate-500);background:var(--slate-50);border-bottom:1px solid var(--rule);white-space:nowrap}
  .a-table td{padding:12px 18px;border-bottom:1px solid var(--rule);color:var(--slate-700);vertical-align:middle}
  .a-table tr:last-child td{border-bottom:0}
  .a-table tr:hover{background:var(--slate-50)}
  .pill{display:inline-flex;align-items:center;padding:3px 10px;border-radius:99px;font-size:.66rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;white-space:nowrap}
  .pill.p-ok{background:var(--success-50);color:var(--success)}
  .pill.p-warn{background:var(--warn-50);color:var(--warn)}
  .pill.p-bad{background:var(--danger-50);color:var(--danger)}
  .pill.p-neut{background:var(--slate-100);color:var(--slate-600)}
  .pill.p-info{background:var(--primary-50);color:var(--primary)}
  .pill.p-acc{background:var(--accent-50);color:var(--accent-600)}
  .row-actions{display:flex;gap:5px;flex-wrap:wrap}
  .btn-mini{display:inline-flex;align-items:center;gap:5px;padding:6px 10px;background:#fff;border:1px solid var(--rule);border-radius:99px;color:var(--slate-700);text-decoration:none;font-size:.74rem;font-weight:700;cursor:pointer;font-family:inherit;transition:all .15s var(--ease)}
  .btn-mini:hover{border-color:var(--primary);color:var(--primary);text-decoration:none}
  .btn-mini.b-ok{background:var(--success);color:#fff;border-color:var(--success)} .btn-mini.b-ok:hover{background:#166534;border-color:#166534;color:#fff}
  .btn-mini.b-bad{color:var(--danger);border-color:var(--danger-100)} .btn-mini.b-bad:hover{background:var(--danger);border-color:var(--danger);color:#fff}

  /* Inline-Forms */
  details.inline-form{background:var(--slate-50);border:1px dashed var(--slate-300);border-radius:var(--r-sm);margin-top:14px;overflow:hidden}
  details.inline-form > summary{padding:12px 18px;cursor:pointer;font-weight:700;font-size:.92rem;color:var(--slate-700);list-style:none;display:flex;align-items:center;gap:10px}
  details.inline-form > summary::-webkit-details-marker{display:none}
  details.inline-form > summary::before{content:"＋";display:inline-grid;place-items:center;width:22px;height:22px;background:var(--primary);color:#fff;border-radius:50%;font-weight:700;font-size:.84rem}
  details.inline-form[open] > summary::before{content:"−"}
  details.inline-form .if-body{padding:18px;border-top:1px solid var(--slate-200);background:#fff}

  .empty-soft{padding:36px 22px;color:var(--slate-500);font-size:.92rem;text-align:center;background:#fff;border:1px dashed var(--rule);border-radius:var(--r-sm)}
  .file-link{display:inline-flex;align-items:center;gap:5px;color:var(--primary);font-weight:700;text-decoration:none;font-size:.84rem}
  .file-link:hover{text-decoration:underline}
  .file-mute{color:var(--slate-400);font-size:.82rem;font-style:italic}

  /* Edit-Box (für Termin-/Cert-Edit) */
  .edit-box{background:var(--primary-50);border:1px solid var(--primary-100);border-radius:var(--r-sm);padding:18px;margin-bottom:18px}
  .edit-box h3{margin:0 0 12px;font-size:1rem;color:var(--primary);font-weight:700;display:flex;align-items:center;gap:8px}
  .edit-box h3 svg{width:18px;height:18px}
  .edit-box .cancel-link{margin-left:auto;font-size:.82rem;color:var(--slate-600);text-decoration:none;font-weight:600}
  .edit-box .cancel-link:hover{color:var(--primary)}

  /* Aktivität-Timeline */
  .activity-list{display:flex;flex-direction:column;gap:0}
  .activity-item{display:grid;grid-template-columns:42px 1fr auto;gap:14px;align-items:start;padding:14px 0;border-bottom:1px solid var(--rule)}
  .activity-item:last-child{border-bottom:0}
  .activity-icon{display:grid;place-items:center;width:36px;height:36px;background:var(--slate-100);border-radius:50%;font-size:1.1rem}
  .activity-content b{display:block;color:var(--slate-900);font-size:.94rem;font-weight:700;line-height:1.3}
  .activity-content small{display:block;color:var(--slate-500);font-size:.82rem;margin-top:2px}
  .activity-time{color:var(--slate-500);font-size:.82rem;white-space:nowrap;font-variant-numeric:tabular-nums}

  .form-grid{display:grid;gap:16px}
  .form-row{display:grid;grid-template-columns:1fr 1fr;gap:16px}
  @media (max-width:680px){.form-row{grid-template-columns:1fr}}
  .field{display:flex;flex-direction:column;gap:6px}
  .field label{font-weight:600;color:var(--slate-800);font-size:.9rem}
  .field label .req{color:var(--accent-600);margin-left:3px}
  .field .hint{font-size:.82rem;color:var(--slate-500);line-height:1.5}
  .field input[type=text],.field input[type=email],.field input[type=number],.field input[type=date],.field input[type=password],.field input[type=time],.field select,.field textarea{
    width:100%;padding:11px 14px;background:#fff;border:1px solid var(--slate-300);border-radius:var(--r-sm);
    font-size:.95rem;color:var(--slate-900);min-height:42px;
  }
  .field input:focus,.field select:focus,.field textarea:focus{
    outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(0,56,116,.1);
  }
  .field textarea{min-height:110px;resize:vertical;line-height:1.55}
  .btn{display:inline-flex;align-items:center;gap:8px;padding:10px 18px;background:#fff;color:var(--slate-700);border:1px solid var(--slate-200);border-radius:99px;font-size:.92rem;font-weight:700;cursor:pointer;text-decoration:none;transition:all .15s var(--ease)}
  .btn.btn-primary{background:var(--primary);color:#fff;border-color:var(--primary)}
  .btn.btn-primary:hover{background:var(--primary-700);border-color:var(--primary-700);color:#fff}

  /* ===== Passwort-Bestätigungs-Modal ===== */
  .pw-modal{position:fixed;inset:0;z-index:9999;display:none;align-items:center;justify-content:center;padding:20px}
  .pw-modal.open{display:flex}
  .pw-modal-bg{position:absolute;inset:0;background:rgba(15,23,42,.6);backdrop-filter:blur(2px)}
  .pw-modal-card{position:relative;background:#fff;border-radius:14px;max-width:440px;width:100%;padding:28px;box-shadow:0 20px 60px rgba(0,0,0,.3);border-top:4px solid var(--danger);animation:pwModalIn .18s cubic-bezier(.4,0,.2,1)}
  @keyframes pwModalIn{from{opacity:0;transform:translateY(8px) scale(.98)}to{opacity:1;transform:none}}
  .pw-modal .pm-icon{display:grid;place-items:center;width:48px;height:48px;background:var(--danger-50);color:var(--danger);border-radius:50%;margin-bottom:14px}
  .pw-modal .pm-icon svg{width:24px;height:24px}
  .pw-modal h3{margin:0 0 8px;font-size:1.15rem;color:var(--slate-900);font-weight:700;letter-spacing:-.01em}
  .pw-modal p{margin:0 0 18px;color:var(--slate-600);font-size:.92rem;line-height:1.55}
  .pw-modal p b{color:var(--slate-900);font-weight:700}
  .pw-modal input[type="password"]{width:100%;padding:12px 14px;border:1px solid var(--slate-300);border-radius:8px;font:inherit;font-size:.95rem;margin-bottom:14px}
  .pw-modal input[type="password"]:focus{outline:none;border-color:var(--danger);box-shadow:0 0 0 3px rgba(185,28,28,.12)}
  .pw-modal .pm-actions{display:flex;gap:10px;justify-content:flex-end}
  .pw-modal .pm-cancel{padding:10px 18px;background:#fff;border:1px solid var(--slate-300);border-radius:99px;color:var(--slate-700);font:inherit;font-size:.9rem;font-weight:600;cursor:pointer}
  .pw-modal .pm-cancel:hover{border-color:var(--slate-500);color:var(--slate-900)}
  .pw-modal .pm-confirm{padding:10px 18px;background:var(--danger);border:0;border-radius:99px;color:#fff;font:inherit;font-size:.9rem;font-weight:700;cursor:pointer}
  .pw-modal .pm-confirm:hover{background:#991b1b}
  .pw-modal .pm-error{display:none;padding:10px 14px;background:var(--danger-50);color:#7f1d1d;border-radius:8px;font-size:.86rem;margin-bottom:12px;border:1px solid var(--danger-100)}
  .pw-modal .pm-error.show{display:block}
</style>
<?php
// Page-Titel + Kontext werden jetzt im Topbar angezeigt
dash_topbar($currentUser, $displayName, 'Admin › Kunden · ' . $customerNo);
dash_sidebar_open($currentUser, 'home');
?>

<!-- Action-Bar oben -->
<div class="action-bar">
  <a class="back-link" href="admin.php">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
    Alle Kunden
  </a>
  <div class="spacer"></div>
  <?php if ((int)$user['id'] !== (int)$currentUser['id']): ?>
    <form method="post" style="display:inline" onsubmit="return confirm('<?= $user['is_active'] ? 'Kunde sperren?' : 'Kunde aktivieren?' ?>')">
      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="user_toggle">
      <input type="hidden" name="id" value="<?= (int)$user['id'] ?>">
      <input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>">
      <button type="submit" class="action-btn btn-warn">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
        <?= $user['is_active'] ? 'Sperren' : 'Entsperren' ?>
      </button>
    </form>
    <form method="post" class="role-form" onsubmit="return confirm('Rolle wirklich ändern? Der Kunde wird beim nächsten Login zum neuen Bereich weitergeleitet.')">
      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="user_promote">
      <input type="hidden" name="id" value="<?= (int)$user['id'] ?>">
      <input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>">
      <label class="rf-label">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 11-2.83 2.83l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 11-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 11-2.83-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 110-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 112.83-2.83l.06.06a1.65 1.65 0 001.82.33H9a1.65 1.65 0 001-1.51V3a2 2 0 114 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 112.83 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 110 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>
        Rolle:
      </label>
      <select name="new_type">
        <option value="participant" <?= $user['user_type'] === 'participant' ? 'selected' : '' ?>>Teilnehmer</option>
        <option value="company"     <?= $user['user_type'] === 'company' ? 'selected' : '' ?>>Firma</option>
        <option value="admin"       <?= $user['user_type'] === 'admin' ? 'selected' : '' ?>>Admin</option>
      </select>
      <button type="submit" class="rf-save">Speichern</button>
    </form>
    <form method="post" style="display:inline" onsubmit="return confirm('Kunde dauerhaft löschen? Alle zugehörigen Daten gehen verloren!')">
      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="user_delete">
      <input type="hidden" name="id" value="<?= (int)$user['id'] ?>">
      <input type="hidden" name="back_to_url" value="admin.php">
      <button type="submit" class="action-btn btn-danger">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-2 14a2 2 0 01-2 2H9a2 2 0 01-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>
        Löschen
      </button>
    </form>
  <?php endif; ?>
</div>

<?php if ($flash): ?>
  <div class="notice <?= $flashType === 'ok' ? 'n-ok' : 'n-error' ?>" role="status" style="margin-bottom:18px">
    <?php if ($flashType === 'ok'): ?>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
    <?php else: ?>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <?php endif; ?>
    <div><b><?= $flashType === 'ok' ? 'Aktion erfolgreich' : 'Fehler' ?></b><span><?= e($flash) ?></span></div>
  </div>
<?php endif; ?>

<!-- Profil-Card -->
<div class="profile-card">
  <span class="pc-avatar <?= $isAdmin ? 't-a' : ($isCompany ? 't-c' : 't-p') ?>"><?= e($initials) ?></span>
  <div class="pc-info">
    <h2><?= e($displayName) ?></h2>
    <div class="meta">
      <span><?= e($user['email']) ?></span>
      <?php if ($isCompany && $user['contact_person']): ?><span>·</span><span><?= e($user['contact_person']) ?></span><?php endif; ?>
      <?php if ($user['phone']): ?><span>·</span><span><?= e($user['phone']) ?></span><?php endif; ?>
    </div>
  </div>
  <div class="pc-right">
    <div class="kunden-nr-box">
      <span class="kn-label">Kunden-Nr.</span>
      <span class="kn-val"><?= e($customerNo) ?></span>
    </div>
    <span class="status-badge <?= $user['is_active'] ? 's-ok' : 's-bad' ?>"><?= $user['is_active'] ? 'Aktiv' : 'Gesperrt' ?></span>
  </div>
</div>

<!-- TABS -->
<?php
// Tab-Definitionen abhängig vom User-Typ
$tabs = [
    ['id'=>'overview','icon'=>'📋','label'=>'Übersicht','count'=>null],
];
if (!$isCompany && !$isAdmin) {
    $tabs[] = ['id'=>'modules','icon'=>'📚','label'=>'Module','count'=>count($enrollments)];
    $tabs[] = ['id'=>'events','icon'=>'📅','label'=>'Termine','count'=>count($events)];
    $tabs[] = ['id'=>'certs','icon'=>'🏆','label'=>'Zertifikate','count'=>count($certs)];
    $tabs[] = ['id'=>'uploads','icon'=>'📤','label'=>'Dateien','count'=>count($uploads)];
}
if ($isCompany) {
    $tabs[] = ['id'=>'employees','icon'=>'👥','label'=>'Mitarbeiter','count'=>count($employees)];
    $tabs[] = ['id'=>'bookings','icon'=>'📋','label'=>'Buchungen','count'=>count($bookings)];
    $tabs[] = ['id'=>'company-certs','icon'=>'🏆','label'=>'Zertifikate','count'=>count($companyCerts)];
    $tabs[] = ['id'=>'invoices','icon'=>'💶','label'=>'Rechnungen','count'=>count($invoices)];
}
$tabs[] = ['id'=>'activity','icon'=>'⚡','label'=>'Aktivität','count'=>$activityCount];
?>
<nav class="tabs-bar" role="tablist">
  <?php foreach ($tabs as $t): ?>
    <button type="button" class="tab-link <?= $activeTab === $t['id'] ? 'active' : '' ?>" data-tab="<?= e($t['id']) ?>" role="tab">
      <span><?= $t['icon'] ?></span>
      <span><?= e($t['label']) ?></span>
      <?php if ($t['count'] !== null && $t['count'] > 0): ?><span class="tab-count"><?= $t['count'] ?></span><?php endif; ?>
    </button>
  <?php endforeach; ?>
</nav>

<!-- ============== TAB: ÜBERSICHT ============== -->
<div class="tab-pane <?= $activeTab === 'overview' ? 'active' : '' ?>" id="tab-overview">

  <?php if ($isCompany): ?>
  <!-- KPI-Cards für Firma -->
  <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:20px">
    <div class="section-card" style="padding:16px 18px">
      <div style="font-size:.66rem;letter-spacing:.08em;text-transform:uppercase;color:var(--slate-500);font-weight:700;margin-bottom:4px;display:flex;align-items:center;gap:6px">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px;color:var(--primary)"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        Aktive Schulungen
      </div>
      <div style="font-size:1.5rem;font-weight:700;color:var(--primary);letter-spacing:-.015em;line-height:1.15"><?= (int)$companyKpi['bookings_run'] ?></div>
      <div style="font-size:.76rem;color:var(--slate-500)"><?= $companyKpi['bookings_run'] === 0 ? ($companyKpi['bookings_pen'] > 0 ? $companyKpi['bookings_pen'].' geplant' : 'keine laufenden') : $companyKpi['bookings_pen'].' weitere geplant' ?></div>
    </div>
    <div class="section-card" style="padding:16px 18px">
      <div style="font-size:.66rem;letter-spacing:.08em;text-transform:uppercase;color:var(--slate-500);font-weight:700;margin-bottom:4px;display:flex;align-items:center;gap:6px">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px;color:var(--slate-500)"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
        In Qualifizierung
      </div>
      <div style="font-size:1.5rem;font-weight:700;color:var(--slate-900);letter-spacing:-.015em;line-height:1.15"><?= (int)$companyKpi['in_qual'] ?></div>
      <div style="font-size:.76rem;color:var(--slate-500)">von <?= (int)$companyKpi['employees'] ?> Mitarbeitenden</div>
    </div>
    <div class="section-card" style="padding:16px 18px">
      <div style="font-size:.66rem;letter-spacing:.08em;text-transform:uppercase;color:var(--slate-500);font-weight:700;margin-bottom:4px;display:flex;align-items:center;gap:6px">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px;color:var(--success)"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
        Zertifikate gültig
      </div>
      <div style="font-size:1.5rem;font-weight:700;color:var(--success);letter-spacing:-.015em;line-height:1.15"><?= (int)$companyKpi['certs_valid'] ?></div>
      <div style="font-size:.76rem;color:var(--slate-500)"><?= $companyKpi['certs_expiring'] > 0 ? $companyKpi['certs_expiring'].' laufen bald ab' : 'TÜV-Prüfungen aktiv' ?></div>
    </div>
    <div class="section-card" style="padding:16px 18px">
      <div style="font-size:.66rem;letter-spacing:.08em;text-transform:uppercase;color:var(--slate-500);font-weight:700;margin-bottom:4px;display:flex;align-items:center;gap:6px">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="width:14px;height:14px;color:<?= $companyKpi['sum_open'] > 0 ? 'var(--warn)' : 'var(--slate-500)' ?>"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
        Offene Rechnungen
      </div>
      <div style="font-size:1.5rem;font-weight:700;color:<?= $companyKpi['sum_open'] > 0 ? 'var(--warn)' : 'var(--slate-900)' ?>;letter-spacing:-.015em;line-height:1.15"><?= e(fmtEur((float)$companyKpi['sum_open'])) ?></div>
      <div style="font-size:.76rem;color:var(--slate-500)"><?= $companyKpi['sum_open'] > 0 ? 'noch zu begleichen' : 'alles bezahlt · '.fmtEur((float)$companyKpi['sum_year']).' '.date('Y') ?></div>
    </div>
  </div>

  <!-- Compliance-Block + Modul-Verteilung im 2-Spalten-Grid -->
  <div class="detail-grid" style="margin-bottom:20px">

    <!-- Compliance-Card mit SVG-Ring -->
    <section class="section-card">
      <header class="sc-head">
        <h3>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
          Compliance · TÜV-Schweißerprüfung
        </h3>
        <div class="sc-meta"><span class="sc-count"><?= $empWithValidCert ?>/<?= (int)$companyKpi['employees'] ?></span></div>
      </header>
      <div class="sc-body">
        <div style="display:grid;grid-template-columns:140px 1fr;gap:18px;align-items:center">
          <?php
            $r = 55;
            $circ = 2 * M_PI * $r;
            $off = $circ * (1 - $compliancePct / 100);
          ?>
          <div style="display:grid;place-items:center;position:relative">
            <svg viewBox="0 0 140 140" style="width:130px;height:130px;transform:rotate(-90deg)">
              <circle cx="70" cy="70" r="<?= $r ?>" fill="none" stroke="var(--slate-100)" stroke-width="12"></circle>
              <circle cx="70" cy="70" r="<?= $r ?>" fill="none" stroke="var(--primary)" stroke-width="12" stroke-linecap="round" stroke-dasharray="<?= $circ ?>" stroke-dashoffset="<?= $off ?>"></circle>
            </svg>
            <div style="position:absolute;text-align:center;line-height:1.1">
              <div style="font-size:1.6rem;font-weight:700;color:var(--slate-900);letter-spacing:-.02em"><?= $compliancePct ?>%</div>
              <div style="font-size:.62rem;color:var(--slate-500);letter-spacing:.06em;text-transform:uppercase;font-weight:700;margin-top:2px">Abdeckung</div>
            </div>
          </div>
          <div>
            <h4 style="margin:0 0 6px;font-size:.96rem;color:var(--slate-900);font-weight:700;line-height:1.3">
              <?php if ($companyKpi['employees'] === 0): ?>
                Noch keine Mitarbeitenden erfasst
              <?php elseif ($compliancePct === 100): ?>
                Sehr gut — vollständig abgesichert
              <?php elseif ($compliancePct >= 70): ?>
                Gute Quote — einzelne Lücken
              <?php elseif ($compliancePct >= 30): ?>
                Ausbaufähig
              <?php else: ?>
                Handlungsbedarf — Prüfungen jetzt planen
              <?php endif; ?>
            </h4>
            <p style="margin:0;color:var(--slate-600);font-size:.84rem;line-height:1.5">
              <?php if ($companyKpi['employees'] === 0): ?>
                Sobald Mitarbeitende im Tab „Mitarbeiter" angelegt sind, kann hier die Compliance-Quote berechnet werden.
              <?php else: ?>
                <b><?= $empWithValidCert ?> von <?= (int)$companyKpi['employees'] ?></b> Mitarbeitenden haben aktuell mindestens eine gültige TÜV-Schweißerprüfung (EN ISO 9606).
                <?php if ($companyKpi['certs_expiring'] > 0): ?> Davon laufen <b><?= $companyKpi['certs_expiring'] ?></b> in den nächsten 90 Tagen ab.<?php endif; ?>
              <?php endif; ?>
            </p>
          </div>
        </div>
      </div>
    </section>

    <!-- Modul-Verteilung -->
    <section class="section-card">
      <header class="sc-head">
        <h3>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
          Modul-Verteilung
        </h3>
        <div class="sc-meta"><span class="sc-count"><?= array_sum($modDist) ?></span> aktive Belegungen</div>
      </header>
      <div class="sc-body">
        <?php if (empty($modDist)): ?>
          <div style="padding:24px 0;text-align:center;color:var(--slate-500);font-size:.88rem">
            Noch keine aktiven Modul-Belegungen.<br>
            <small>Erscheint sobald Mitarbeitende einem Modul zugewiesen sind.</small>
          </div>
        <?php else: ?>
        <div style="display:flex;flex-direction:column;gap:11px">
          <?php foreach ($modDist as $mid => $cnt):
            $w = $modDistMax > 0 ? (int)round($cnt * 100 / $modDistMax) : 0;
          ?>
          <div style="display:grid;grid-template-columns:60px 1fr 28px;gap:10px;align-items:center">
            <span style="display:inline-grid;place-items:center;height:26px;background:var(--primary-50);color:var(--primary);border-radius:6px;font-size:.74rem;font-weight:700"><?= e($mid) ?></span>
            <div>
              <div style="font-size:.82rem;color:var(--slate-700);font-weight:600;margin-bottom:4px;line-height:1.2;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($moduleNames[$mid] ?? $mid) ?></div>
              <div style="height:6px;background:var(--slate-100);border-radius:99px;overflow:hidden"><i style="display:block;height:100%;background:linear-gradient(90deg,var(--primary),#2563eb);width:<?= $w ?>%"></i></div>
            </div>
            <span style="font-size:.86rem;font-weight:700;color:var(--slate-900);text-align:right"><?= $cnt ?></span>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </section>

  </div>
  <?php endif; ?>

  <div class="detail-grid">
    <section class="section-card">
      <header class="sc-head">
        <h3>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          Konto-Daten
        </h3>
      </header>
      <div class="sc-body">
        <table class="kv-table">
          <tr><td>Kunden-Nr.</td><td class="v-mono"><?= e($customerNo) ?></td></tr>
          <tr><td>Interne ID</td><td>#<?= (int)$user['id'] ?></td></tr>
          <tr><td>E-Mail</td><td><?= e($user['email']) ?></td></tr>
          <?php if ($isCompany): ?>
            <tr><td>Firma</td><td><?= e($user['company_name'] ?? '—') ?></td></tr>
            <tr><td>Ansprechpartner</td><td><?= e($user['contact_person'] ?? '—') ?></td></tr>
          <?php else: ?>
            <tr><td>Vorname</td><td><?= e($user['firstname'] ?? '—') ?></td></tr>
            <tr><td>Nachname</td><td><?= e($user['lastname'] ?? '—') ?></td></tr>
          <?php endif; ?>
          <tr><td>Telefon</td><td><?= e($user['phone'] ?? '—') ?></td></tr>
          <tr><td>Status</td><td><span class="pill <?= $user['is_active'] ? 'p-ok' : 'p-bad' ?>"><?= $user['is_active'] ? 'aktiv' : 'gesperrt' ?></span></td></tr>
          <tr><td>Rolle</td><td><?= $isAdmin ? 'Administrator' : ($isCompany ? 'Firmenkonto' : 'Teilnehmer') ?></td></tr>
          <tr><td>Sprache</td><td><?= e(strtoupper($user['language'] ?? 'DE')) ?></td></tr>
          <tr><td>Konto seit</td><td><?= e(date('d.m.Y · H:i', strtotime((string)$user['created_at']))) ?></td></tr>
          <tr><td>Letzter Login</td><td><?= $user['last_login_at'] ? e(date('d.m.Y · H:i', strtotime((string)$user['last_login_at']))) : '<span class="file-mute">nie</span>' ?></td></tr>
        </table>
      </div>
    </section>

    <section class="section-card">
      <header class="sc-head">
        <h3>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
          Interne Notiz
        </h3>
        <div class="sc-meta">nur Admin</div>
      </header>
      <div class="sc-body">
        <form method="post" class="note-form">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <input type="hidden" name="action" value="note_save">
          <input type="hidden" name="id" value="<?= (int)$user['id'] ?>">
          <input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=overview">
          <textarea name="internal_note" placeholder="z. B. Telefonnotiz, Sonderkonditionen, …"><?= e($user['internal_note'] ?? '') ?></textarea>
          <button type="submit">Notiz speichern</button>
        </form>
      </div>
    </section>
  </div>

  <!-- ============== Passwort zurücksetzen ============== -->
  <section class="section-card" style="margin-top:18px;border-top:3px solid var(--accent)">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
        Passwort zurücksetzen
      </h3>
      <div class="sc-meta">überschreibt das alte Passwort</div>
    </header>
    <div class="sc-body">
      <p style="margin:0 0 14px;color:var(--slate-600);font-size:.92rem;line-height:1.55">
        Setzt das Passwort von <b style="color:var(--slate-900)"><?= e($displayName) ?></b> (<?= e($user['email']) ?>) sofort neu.
        Teilen Sie das neue Passwort sicher mit dem Nutzer — er kann sich danach mit <b>E-Mail + neuem Passwort</b> einloggen.
        <?php if ($isAdmin && (int)$user['id'] === (int)$currentUser['id']): ?>
          <br><span style="color:var(--accent-600);font-weight:600">Hinweis: Sie ändern gerade Ihr eigenes Passwort.</span>
        <?php endif; ?>
      </p>
      <form method="post" autocomplete="off" onsubmit="return confirm('Passwort wirklich neu setzen? Das alte Passwort wird sofort ungültig.')" style="display:grid;grid-template-columns:1fr 1fr auto;gap:12px;align-items:end">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="user_password_reset">
        <input type="hidden" name="id" value="<?= (int)$user['id'] ?>">
        <input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=overview">

        <label style="display:flex;flex-direction:column;gap:5px">
          <span style="font-weight:700;color:var(--slate-800);font-size:.86rem">Neues Passwort <span style="color:var(--accent-600)">*</span></span>
          <input type="text" name="new_password" required minlength="8" placeholder="min. 8 Zeichen" autocomplete="new-password" style="padding:10px 13px;border:1px solid var(--slate-300);border-radius:8px;font:inherit;font-size:.94rem">
        </label>
        <label style="display:flex;flex-direction:column;gap:5px">
          <span style="font-weight:700;color:var(--slate-800);font-size:.86rem">Bestätigen <span style="color:var(--accent-600)">*</span></span>
          <input type="text" name="new_password_confirm" required minlength="8" placeholder="nochmal eingeben" autocomplete="new-password" style="padding:10px 13px;border:1px solid var(--slate-300);border-radius:8px;font:inherit;font-size:.94rem">
        </label>
        <button type="submit" style="padding:10px 20px;background:var(--accent);color:#fff;border:0;border-radius:99px;font:inherit;font-size:.92rem;font-weight:700;cursor:pointer;height:42px;white-space:nowrap">
          Passwort setzen
        </button>
      </form>
      <details style="margin-top:14px">
        <summary style="cursor:pointer;font-size:.84rem;color:var(--slate-500);font-weight:600">Sicheres Passwort generieren</summary>
        <div style="margin-top:10px;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
          <code id="pw-suggestion" style="background:var(--slate-100);padding:8px 14px;border-radius:6px;font-size:.94rem;color:var(--slate-900);font-weight:600;letter-spacing:.5px;user-select:all">—</code>
          <button type="button" id="pw-gen-btn" style="padding:7px 14px;background:#fff;border:1px solid var(--slate-300);border-radius:99px;font:inherit;font-size:.82rem;font-weight:600;cursor:pointer;color:var(--slate-700)">Neu generieren</button>
          <button type="button" id="pw-use-btn" style="padding:7px 14px;background:var(--primary);color:#fff;border:0;border-radius:99px;font:inherit;font-size:.82rem;font-weight:600;cursor:pointer">In Formular übernehmen</button>
        </div>
      </details>
    </div>
  </section>
</div>

<?php if (!$isCompany && !$isAdmin): ?>
<!-- ============== TAB: MODULE (Teilnehmer) ============== -->
<div class="tab-pane <?= $activeTab === 'modules' ? 'active' : '' ?>" id="tab-modules">

  <?php
    // Bereits belegte Module-IDs ermitteln (für Filter im Dropdown)
    $enrolledModuleIds = array_column($enrollments, 'module_id');
    $availableModules = array_filter($moduleList, fn($m) => !in_array($m['id'], $enrolledModuleIds, true));
    $allModulesAssigned = !$editEnrollment && empty($availableModules);
  ?>

  <!-- Form-Sektion -->
  <section class="section-card <?= $editEnrollment ? 'edit-mode' : 'form-section' ?>">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <?= $editEnrollment ? 'Modul bearbeiten' : 'Neues Modul zuweisen' ?>
      </h3>
      <?php if ($editEnrollment): ?>
        <a class="sc-cancel" href="<?= e($selfUrl) ?>&tab=modules">✕ Abbrechen</a>
      <?php elseif (!$allModulesAssigned): ?>
        <div class="sc-meta"><span class="sc-count"><?= count($availableModules) ?></span> noch verfügbar</div>
      <?php endif; ?>
    </header>
    <div class="sc-body">
      <?php if ($allModulesAssigned): ?>
        <div style="display:flex;align-items:flex-start;gap:12px;padding:12px 14px;background:var(--success-50);border:1px solid var(--success-100);border-left:3px solid var(--success);border-radius:var(--r-sm);font-size:.92rem;color:#14532d;line-height:1.5">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="width:20px;height:20px;color:var(--success);flex:none;margin-top:1px"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
          <span><b style="color:#14532d;display:block;margin-bottom:2px">Alle <?= count($moduleList) ?> Module sind bereits zugewiesen.</b>
          Um ein Modul neu zuzuweisen, müssen Sie zuerst ein vorhandenes in der Liste unten bearbeiten oder löschen.</span>
        </div>
      <?php else: ?>
      <form method="post" class="form-grid">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="<?= $editEnrollment ? 'enrollment_update' : 'enrollment_create' ?>">
        <input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=modules">
        <?php if ($editEnrollment): ?><input type="hidden" name="id" value="<?= (int)$editEnrollment['id'] ?>"><?php else: ?><input type="hidden" name="user_id" value="<?= $uid ?>"><?php endif; ?>
        <div class="form-row">
          <?php if (!$editEnrollment): ?>
          <div class="field"><label>Modul <span class="req">*</span></label>
            <select name="module_id" required><option value="">— wählen —</option>
              <?php foreach ($availableModules as $m): ?><option value="<?= e($m['id']) ?>"><?= e($m['id'].' · '.$m['name_de']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>
          <div class="field"><label>Status</label>
            <select name="status">
              <?php foreach (['planned'=>'geplant','active'=>'aktiv','completed'=>'abgeschlossen','cancelled'=>'storniert'] as $val=>$lab): ?>
                <option value="<?= $val ?>" <?= ($editEnrollment['status'] ?? 'planned') === $val ? 'selected' : '' ?>><?= $lab ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field"><label>Fortschritt (%)</label><input type="number" name="progress_percent" min="0" max="100" value="<?= (int)($editEnrollment['progress_percent'] ?? 0) ?>"></div>
        </div>
        <div class="form-row">
          <div class="field"><label>Start-Datum</label><input type="date" name="start_date" value="<?= e($editEnrollment['start_date'] ?? '') ?>"></div>
          <div class="field"><label>Voraus. Abschluss</label><input type="date" name="expected_end_date" value="<?= e($editEnrollment['expected_end_date'] ?? '') ?>"></div>
          <?php if ($editEnrollment): ?><div class="field"><label>Abgeschlossen</label><input type="date" name="completed_date" value="<?= e($editEnrollment['completed_date'] ?? '') ?>"></div><?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary" style="justify-self:start"><?= $editEnrollment ? 'Speichern' : 'Modul zuweisen' ?></button>
      </form>
      <?php endif; ?>
    </div>
  </section>

  <!-- Liste-Sektion -->
  <section class="section-card list-section">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
        Belegte Module
      </h3>
      <div class="sc-meta"><span class="sc-count"><?= count($enrollments) ?></span> Einträge</div>
    </header>
    <?php if (empty($enrollments)): ?>
      <div class="sc-body empty">Noch kein Modul zugewiesen — nutzen Sie oben das Formular.</div>
    <?php else: ?>
    <div class="sc-body tight"><table class="a-table">
      <thead><tr><th>Modul</th><th>Fortschritt</th><th>Zeitraum</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($enrollments as $en):
          $stMap = ['planned'=>['p-neut','geplant'],'active'=>['p-info','aktiv'],'completed'=>['p-ok','fertig'],'cancelled'=>['p-bad','storniert']];
          $st = $stMap[$en['status']] ?? ['p-neut',$en['status']];
        ?>
        <tr>
          <td><b><?= e($en['module_id']) ?></b> · <small style="color:var(--slate-600)"><?= e(preg_replace('/\s*\(.*?\)/','',$moduleNames[$en['module_id']] ?? '')) ?></small></td>
          <td style="min-width:140px"><div style="display:flex;align-items:center;gap:8px"><div style="flex:1;height:6px;background:var(--slate-100);border-radius:99px;overflow:hidden;max-width:100px"><i style="display:block;height:100%;background:var(--primary);width:<?= (int)$en['progress_percent'] ?>%"></i></div><span style="font-size:.78rem;font-weight:700"><?= (int)$en['progress_percent'] ?>%</span></div></td>
          <td style="font-size:.82rem;color:var(--slate-600)"><?= $en['start_date'] ? e(fmtDate($en['start_date'])) : '—' ?><?php if ($en['expected_end_date']): ?>→ <?= e(fmtDate($en['expected_end_date'])) ?><?php endif; ?></td>
          <td><span class="pill <?= $st[0] ?>"><?= $st[1] ?></span></td>
          <td><div class="row-actions">
            <a class="btn-mini" href="<?= e($selfUrl) ?>&tab=modules&edit_enrollment=<?= (int)$en['id'] ?>">Bearbeiten</a>
            <form method="post" style="display:inline" onsubmit="return confirm('Enrollment löschen?')">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="enrollment_delete"><input type="hidden" name="id" value="<?= (int)$en['id'] ?>"><input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=modules">
              <button type="submit" class="btn-mini b-bad">Löschen</button>
            </form>
          </div></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>

<!-- ============== TAB: TERMINE (Teilnehmer) ============== -->
<div class="tab-pane <?= $activeTab === 'events' ? 'active' : '' ?>" id="tab-events">

  <!-- Form-Sektion -->
  <section class="section-card <?= $editEvent ? 'edit-mode' : 'form-section' ?>">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        <?= $editEvent ? 'Termin bearbeiten' : 'Neuen Termin / Prüfung anlegen' ?>
      </h3>
      <?php if ($editEvent): ?>
        <a class="sc-cancel" href="<?= e($selfUrl) ?>&tab=events">✕ Abbrechen</a>
      <?php endif; ?>
    </header>
    <div class="sc-body">
      <form method="post" class="form-grid">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="<?= $editEvent ? 'event_update' : 'event_create' ?>">
        <input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=events">
        <?php if ($editEvent): ?><input type="hidden" name="id" value="<?= (int)$editEvent['id'] ?>"><?php else: ?><input type="hidden" name="user_id" value="<?= $uid ?>"><?php endif; ?>
        <div class="form-row">
          <div class="field"><label>Datum <span class="req">*</span></label><input type="date" name="event_date" required value="<?= e($editEvent['event_date'] ?? '') ?>"></div>
          <div class="field"><label>Termin-Typ</label>
            <select name="event_type">
              <option value="theory" <?= ($editEvent['event_type'] ?? '') === 'theory' ? 'selected' : '' ?>>Theorie</option>
              <option value="practice" <?= ($editEvent['event_type'] ?? '') === 'practice' ? 'selected' : '' ?>>Praxis</option>
              <option value="exam" <?= ($editEvent['event_type'] ?? 'exam') === 'exam' ? 'selected' : '' ?>>★ Prüfung</option>
            </select>
          </div>
        </div>
        <div class="form-row">
          <div class="field"><label>Beginn</label><input type="time" name="start_time" value="<?= e(substr($editEvent['start_time'] ?? '', 0, 5)) ?>"></div>
          <div class="field"><label>Ende</label><input type="time" name="end_time" value="<?= e(substr($editEvent['end_time'] ?? '', 0, 5)) ?>"></div>
        </div>
        <div class="form-row">
          <div class="field"><label>Modul</label>
            <select name="module_id"><option value="">— keines —</option>
              <?php foreach ($moduleList as $m): ?><option value="<?= e($m['id']) ?>" <?= ($editEvent['module_id'] ?? '') === $m['id'] ? 'selected' : '' ?>><?= e($m['id'].' · '.$m['name_de']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="field"><label>Ort</label><input type="text" name="location" value="<?= e($editEvent['location'] ?? '') ?>"></div>
        </div>
        <div class="field"><label>Titel <span class="req">*</span></label><input type="text" name="title" required value="<?= e($editEvent['title'] ?? '') ?>"></div>
        <div class="field"><label>Untertitel / Notiz</label><input type="text" name="subtitle" value="<?= e($editEvent['subtitle'] ?? '') ?>"></div>
        <button type="submit" class="btn btn-primary" style="justify-self:start"><?= $editEvent ? 'Speichern' : 'Termin anlegen' ?></button>
      </form>
    </div>
  </section>

  <!-- Liste-Sektion -->
  <section class="section-card list-section">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        Termine &amp; Prüfungen
      </h3>
      <div class="sc-meta"><span class="sc-count"><?= count($events) ?></span> insgesamt</div>
    </header>
    <?php if (empty($events)): ?>
      <div class="sc-body empty">Noch keine Termine für diesen Teilnehmer.</div>
    <?php else: ?>
    <div class="sc-body tight"><table class="a-table">
      <thead><tr><th>Datum</th><th>Titel</th><th>Typ</th><th>Ort</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($events as $ev):
          $typeMap = ['theory'=>['p-info','Theorie'],'practice'=>['p-acc','Praxis'],'exam'=>['p-ok','Prüfung']];
          $tag = $typeMap[$ev['event_type']] ?? ['p-neut',$ev['event_type']];
          $past = $ev['event_date'] < date('Y-m-d');
        ?>
        <tr style="<?= $past ? 'opacity:.6' : '' ?>">
          <td style="font-size:.84rem"><b style="color:var(--slate-900)"><?= e(fmtDate($ev['event_date'])) ?></b><?php if ($ev['start_time']): ?><br><small style="color:var(--slate-500)"><?= e(fmtTimeRange($ev['start_time'], $ev['end_time'])) ?></small><?php endif; ?></td>
          <td><b style="font-size:.9rem"><?= e($ev['title']) ?></b><?php if ($ev['module_id']): ?> · <small style="color:var(--slate-500)">M-<?= e($ev['module_id']) ?></small><?php endif; ?><?php if ($ev['subtitle']): ?><br><small style="color:var(--slate-500);font-size:.78rem"><?= e($ev['subtitle']) ?></small><?php endif; ?></td>
          <td><span class="pill <?= $tag[0] ?>"><?= $tag[1] ?></span></td>
          <td style="font-size:.84rem;color:var(--slate-600)"><?= e($ev['location'] ?? '—') ?></td>
          <td><div class="row-actions">
            <a class="btn-mini" href="<?= e($selfUrl) ?>&tab=events&edit_event=<?= (int)$ev['id'] ?>">Bearbeiten</a>
            <form method="post" style="display:inline" onsubmit="return confirm('Termin löschen?')">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="event_delete"><input type="hidden" name="id" value="<?= (int)$ev['id'] ?>"><input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=events">
              <button type="submit" class="btn-mini b-bad">Löschen</button>
            </form>
          </div></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>

<!-- ============== TAB: ZERTIFIKATE (Teilnehmer) ============== -->
<div class="tab-pane <?= $activeTab === 'certs' ? 'active' : '' ?>" id="tab-certs">

  <!-- Form-Sektion -->
  <section class="section-card <?= $editCert ? 'edit-mode' : 'form-section' ?>">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
        <?= $editCert ? 'Zertifikat bearbeiten' : 'Zertifikat ausstellen (mit PDF)' ?>
      </h3>
      <?php if ($editCert): ?>
        <a class="sc-cancel" href="<?= e($selfUrl) ?>&tab=certs">✕ Abbrechen</a>
      <?php endif; ?>
    </header>
    <div class="sc-body">
      <form method="post" class="form-grid" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="<?= $editCert ? 'cert_edit' : 'cert_issue' ?>">
        <input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=certs">
        <?php if ($editCert): ?><input type="hidden" name="id" value="<?= (int)$editCert['id'] ?>"><?php else: ?><input type="hidden" name="user_id" value="<?= $uid ?>"><?php endif; ?>
        <?php if (!$editCert): ?>
        <div class="field"><label>Modul</label>
          <select name="module_id"><option value="">— keines —</option>
            <?php foreach ($moduleList as $m): ?><option value="<?= e($m['id']) ?>"><?= e($m['id'].' · '.$m['name_de']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <?php endif; ?>
        <div class="field"><label>Titel <span class="req">*</span></label><input type="text" name="title" required value="<?= e($editCert['title'] ?? '') ?>"></div>
        <div class="form-row">
          <div class="field"><label>Norm-Referenz</label><input type="text" name="norm_ref" value="<?= e($editCert['norm_ref'] ?? '') ?>"></div>
          <?php if ($editCert): ?>
          <div class="field"><label>Status</label><select name="status">
            <?php foreach (['issued'=>'ausgestellt','pending'=>'ausstehend','expired'=>'abgelaufen'] as $val=>$lab): ?>
              <option value="<?= $val ?>" <?= ($editCert['status'] ?? 'issued') === $val ? 'selected' : '' ?>><?= $lab ?></option>
            <?php endforeach; ?>
          </select></div>
          <?php endif; ?>
        </div>
        <div class="form-row">
          <div class="field"><label>Ausgestellt am</label><input type="date" name="issued_date" value="<?= e($editCert['issued_date'] ?? date('Y-m-d')) ?>"></div>
          <div class="field"><label>Gültig bis</label><input type="date" name="valid_until" value="<?= e($editCert['valid_until'] ?? '') ?>"></div>
        </div>
        <div class="field"><label>PDF (max. 10 MB)</label><input type="file" name="file" accept=".pdf,application/pdf">
          <?php if ($editCert && $editCert['file_path']): ?><span class="hint">Aktuelle Datei: <a class="file-link" href="<?= e($editCert['file_path']) ?>" target="_blank">öffnen</a> — neue Datei ersetzt die alte.</span><?php endif; ?>
        </div>
        <button type="submit" class="btn btn-primary" style="justify-self:start"><?= $editCert ? 'Speichern' : 'Zertifikat ausstellen' ?></button>
      </form>
    </div>
  </section>

  <!-- Liste-Sektion -->
  <section class="section-card list-section">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
        Vorhandene Zertifikate
      </h3>
      <div class="sc-meta"><span class="sc-count"><?= count($certs) ?></span> insgesamt</div>
    </header>
    <?php if (empty($certs)): ?>
      <div class="sc-body empty">Noch keine Zertifikate ausgestellt.</div>
    <?php else: ?>
    <div class="sc-body tight"><table class="a-table">
      <thead><tr><th>Titel / Norm</th><th>Ausgestellt</th><th>Gültig bis</th><th>Status</th><th>PDF</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($certs as $c):
          $stMap = ['issued'=>['p-ok','ausgestellt'],'pending'=>['p-warn','ausstehend'],'expired'=>['p-bad','abgelaufen']];
          $st = $stMap[$c['status']] ?? ['p-neut',$c['status']];
        ?>
        <tr>
          <td><b style="font-size:.88rem"><?= e($c['title']) ?></b><?php if ($c['norm_ref']): ?><br><small style="color:var(--slate-500);font-size:.76rem"><?= e($c['norm_ref']) ?></small><?php endif; ?></td>
          <td style="font-size:.84rem"><?= $c['issued_date'] ? e(fmtDate($c['issued_date'])) : '<span class="file-mute">—</span>' ?></td>
          <td style="font-size:.84rem"><?= $c['valid_until'] ? e(fmtDate($c['valid_until'])) : '<span class="file-mute">unbegrenzt</span>' ?></td>
          <td><span class="pill <?= $st[0] ?>"><?= $st[1] ?></span></td>
          <td><?php if ($c['file_path']): ?><a class="file-link" href="<?= e($c['file_path']) ?>" target="_blank">PDF öffnen</a><?php else: ?><span class="file-mute">keine</span><?php endif; ?></td>
          <td><div class="row-actions">
            <a class="btn-mini" href="<?= e($selfUrl) ?>&tab=certs&edit_cert=<?= (int)$c['id'] ?>">Bearbeiten</a>
            <form method="post" style="display:inline" onsubmit="return confirm('Zertifikat löschen?')">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="cert_delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=certs">
              <button type="submit" class="btn-mini b-bad">Löschen</button>
            </form>
          </div></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>

<!-- ============== TAB: DATEIEN (Teilnehmer) ============== -->
<div class="tab-pane <?= $activeTab === 'uploads' ? 'active' : '' ?>" id="tab-uploads">
  <section class="section-card list-section">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M17 8l-5-5-5 5M12 3v12"/></svg>
        Hochgeladene Dateien
      </h3>
      <div class="sc-meta"><span class="sc-count"><?= count($uploads) ?></span> PDF<?= count($uploads) === 1 ? '' : 's' ?></div>
    </header>
    <?php if (empty($uploads)): ?>
      <div class="sc-body empty">Noch keine PDFs für diesen Teilnehmer.</div>
    <?php else: ?>
    <div class="sc-body tight"><table class="a-table">
      <thead><tr><th>Typ</th><th>Titel</th><th>Datum</th><th>Datei</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($uploads as $f): ?>
        <tr>
          <td><span class="pill p-acc">Zertifikat</span></td>
          <td><b style="font-size:.88rem"><?= e($f['title']) ?></b></td>
          <td style="font-size:.84rem"><?= e(fmtDate(substr((string)$f['created_at'],0,10))) ?></td>
          <td><a class="file-link" href="<?= e($f['file_path']) ?>" target="_blank">PDF öffnen</a></td>
          <td>
            <form method="post" style="display:inline" onsubmit="return confirm('Datei und Eintrag löschen?')">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="cert_delete"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=uploads">
              <button type="submit" class="btn-mini b-bad">Löschen</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>
<?php endif; /* end Teilnehmer */ ?>


<?php if ($isCompany): ?>
<!-- ============== TAB: MITARBEITENDE (Firma) ============== -->
<div class="tab-pane <?= $activeTab === 'employees' ? 'active' : '' ?>" id="tab-employees">

  <section class="section-card form-section">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Neuen Mitarbeiter anlegen
      </h3>
    </header>
    <div class="sc-body">
      <form method="post" class="form-grid">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="employee_create">
        <input type="hidden" name="company_user_id" value="<?= $uid ?>">
        <input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=employees">
        <div class="form-row">
          <div class="field"><label>Vorname <span class="req">*</span></label><input type="text" name="firstname" required></div>
          <div class="field"><label>Nachname <span class="req">*</span></label><input type="text" name="lastname" required></div>
        </div>
        <div class="form-row">
          <div class="field"><label>E-Mail</label><input type="email" name="email"></div>
          <div class="field"><label>Rolle</label><input type="text" name="role"></div>
        </div>
        <button type="submit" class="btn btn-primary" style="justify-self:start">Mitarbeiter anlegen</button>
      </form>
    </div>
  </section>

  <section class="section-card list-section">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
        Mitarbeitende
      </h3>
      <div class="sc-meta"><span class="sc-count"><?= count($employees) ?></span> insgesamt</div>
    </header>
    <?php if (empty($employees)): ?>
      <div class="sc-body empty">Noch keine Mitarbeitenden — nutzen Sie oben das Formular.</div>
    <?php else: ?>
    <div class="sc-body tight"><table class="a-table">
      <thead><tr><th>Name</th><th>Rolle</th><th>E-Mail</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($employees as $emp): ?>
        <tr>
          <td><b><?= e($emp['firstname'] . ' ' . $emp['lastname']) ?></b></td>
          <td style="font-size:.86rem;color:var(--slate-600)"><?= e($emp['role'] ?? '—') ?></td>
          <td style="font-size:.84rem"><?= e($emp['email'] ?? '—') ?></td>
          <td><span class="pill <?= $emp['is_active'] ? 'p-ok' : 'p-bad' ?>"><?= $emp['is_active'] ? 'aktiv' : 'inaktiv' ?></span></td>
          <td>
            <form method="post" style="display:inline" onsubmit="return confirm('Mitarbeiter löschen?')">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="employee_delete"><input type="hidden" name="id" value="<?= (int)$emp['id'] ?>"><input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=employees">
              <button type="submit" class="btn-mini b-bad">Löschen</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>

<!-- ============== TAB: BUCHUNGEN (Firma) ============== -->
<div class="tab-pane <?= $activeTab === 'bookings' ? 'active' : '' ?>" id="tab-bookings">
  <section class="section-card list-section">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 4 12 14.01 9 11.01"/><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/></svg>
        Buchungen
      </h3>
      <div class="sc-meta"><span class="sc-count"><?= count($bookings) ?></span> insgesamt</div>
    </header>
    <?php if (empty($bookings)): ?>
      <div class="sc-body empty">Keine Buchungen vorhanden.</div>
    <?php else: ?>
    <div class="sc-body tight"><table class="a-table">
      <thead><tr><th>Modul</th><th>Zeitraum</th><th>TN</th><th>Status</th><th>Aktionen</th></tr></thead>
      <tbody>
        <?php foreach ($bookings as $b):
          $stMap = ['requested'=>['p-warn','angefragt'],'confirmed'=>['p-info','bestätigt'],'running'=>['p-ok','läuft'],'completed'=>['p-neut','fertig'],'cancelled'=>['p-bad','storniert']];
          $st = $stMap[$b['status']] ?? ['p-neut',$b['status']];
        ?>
        <tr>
          <td><b><?= e($b['module_id']) ?></b> · <small style="color:var(--slate-600)"><?= e($b['module_name']) ?></small></td>
          <td style="font-size:.84rem"><?= $b['start_date'] ? e(fmtDate($b['start_date'])) : '<span class="file-mute">offen</span>' ?><?php if ($b['end_date']): ?><br><small style="color:var(--slate-500)">bis <?= e(fmtDate($b['end_date'])) ?></small><?php endif; ?></td>
          <td style="text-align:center;font-weight:700"><?= (int)$b['participant_count'] ?></td>
          <td><span class="pill <?= $st[0] ?>"><?= $st[1] ?></span></td>
          <td><div class="row-actions">
            <?php if ($b['status'] === 'requested'): ?>
            <form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="booking_confirm"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=bookings"><button type="submit" class="btn-mini b-ok">Bestätigen</button></form>
            <?php endif; ?>
            <?php if (in_array($b['status'], ['confirmed','requested'], true)): ?>
            <form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="booking_running"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=bookings"><button type="submit" class="btn-mini">läuft</button></form>
            <?php endif; ?>
            <?php if (!in_array($b['status'], ['completed','cancelled'], true)): ?>
            <form method="post" style="display:inline" onsubmit="return confirm('Buchung stornieren?')"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="booking_cancel"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=bookings"><button type="submit" class="btn-mini b-bad">Stornieren</button></form>
            <?php endif; ?>
          </div></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>

<!-- ============== TAB: ZERTIFIKATE (Firma · employee_certificates) ============== -->
<div class="tab-pane <?= $activeTab === 'company-certs' ? 'active' : '' ?>" id="tab-company-certs">
  <section class="section-card list-section">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
        Mitarbeiter-Zertifikate
      </h3>
      <div class="sc-meta">
        <span class="sc-count"><?= count($companyCerts) ?></span> insgesamt
        <?php if (($companyKpi['certs_expiring'] ?? 0) > 0): ?>
          · <span style="color:var(--warn);font-weight:700"><?= (int)$companyKpi['certs_expiring'] ?> laufen bald ab</span>
        <?php endif; ?>
      </div>
    </header>
    <?php if (empty($companyCerts)): ?>
      <div class="sc-body empty">
        Noch keine Zertifikate für die Mitarbeitenden dieser Firma hinterlegt.<br>
        <small style="color:var(--slate-400)">Zertifikate werden nach erfolgreicher TÜV-Prüfung eingetragen.</small>
      </div>
    <?php else: ?>
    <div class="sc-body tight"><table class="a-table">
      <thead><tr><th>Mitarbeiter</th><th>Zertifikat / Norm</th><th>Ausgestellt</th><th>Gültig bis</th><th>Status</th><th>PDF</th></tr></thead>
      <tbody>
        <?php foreach ($companyCerts as $cc):
          $stMap = ['valid'=>['p-ok','gültig'],'expiring'=>['p-warn','läuft bald ab'],'expired'=>['p-bad','abgelaufen']];
          $st = $stMap[$cc['_status_calc']] ?? ['p-neut',$cc['_status_calc']];
          if ($cc['_status_calc'] === 'expiring' && $cc['valid_until']) {
              $d = daysUntil($cc['valid_until']);
              if ($d !== null && $d > 0) $st[1] = "in $d Tagen ablaufend";
          }
        ?>
        <tr>
          <td><b style="font-size:.88rem;color:var(--slate-900)"><?= e($cc['firstname'] . ' ' . $cc['lastname']) ?></b></td>
          <td>
            <b style="font-size:.88rem"><?= e($cc['title']) ?></b>
            <?php if ($cc['norm_ref']): ?><br><small style="color:var(--slate-500);font-size:.76rem"><?= e($cc['norm_ref']) ?></small><?php endif; ?>
          </td>
          <td style="font-size:.82rem"><?= $cc['issued_date'] ? e(fmtDate($cc['issued_date'])) : '<span class="file-mute">—</span>' ?></td>
          <td style="font-size:.82rem"><?= $cc['valid_until'] ? e(fmtDate($cc['valid_until'])) : '<span class="file-mute">unbegrenzt</span>' ?></td>
          <td><span class="pill <?= $st[0] ?>"><?= e($st[1]) ?></span></td>
          <td><?php if ($cc['file_path']): ?><a class="file-link" href="<?= e($cc['file_path']) ?>" target="_blank">PDF</a><?php else: ?><span class="file-mute">—</span><?php endif; ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>

<!-- ============== TAB: RECHNUNGEN (Firma) ============== -->
<div class="tab-pane <?= $activeTab === 'invoices' ? 'active' : '' ?>" id="tab-invoices">

  <section class="section-card form-section">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Neue Rechnung erstellen
      </h3>
    </header>
    <div class="sc-body">
      <form method="post" class="form-grid">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="invoice_create">
        <input type="hidden" name="company_user_id" value="<?= $uid ?>">
        <input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=invoices">
        <div class="form-row">
          <div class="field"><label>Rechnungs-Nr. <span class="req">*</span></label><input type="text" name="invoice_number" required placeholder="RE-<?= date('Y') ?>-0001"></div>
          <div class="field"><label>Betrag (€) <span class="req">*</span></label><input type="text" name="amount_eur" required placeholder="1240,00"></div>
        </div>
        <div class="field"><label>Beschreibung <span class="req">*</span></label><input type="text" name="description" required></div>
        <div class="form-row">
          <div class="field"><label>Datum</label><input type="date" name="issue_date" value="<?= e(date('Y-m-d')) ?>"></div>
          <div class="field"><label>Fällig</label><input type="date" name="due_date" value="<?= e(date('Y-m-d', strtotime('+30 days'))) ?>"></div>
        </div>
        <button type="submit" class="btn btn-primary" style="justify-self:start">Rechnung anlegen</button>
      </form>
    </div>
  </section>

  <section class="section-card list-section">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="13" x2="15" y2="13"/><line x1="9" y1="17" x2="15" y2="17"/></svg>
        Rechnungsverlauf
      </h3>
      <div class="sc-meta"><span class="sc-count"><?= count($invoices) ?></span> insgesamt</div>
    </header>
    <?php if (empty($invoices)): ?>
      <div class="sc-body empty">Noch keine Rechnungen erstellt.</div>
    <?php else: ?>
    <div class="sc-body tight"><table class="a-table">
      <thead><tr><th>Nr.</th><th>Beschreibung</th><th>Betrag</th><th>Datum</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($invoices as $i):
          $overdue = $i['status'] === 'open' && $i['due_date'] && strtotime((string)$i['due_date']) < strtotime('today');
          $stMap = ['paid'=>['p-ok','bezahlt'],'open'=>['p-warn','offen'],'overdue'=>['p-bad','überfällig'],'cancelled'=>['p-neut','storniert']];
          $st = $overdue ? $stMap['overdue'] : ($stMap[$i['status']] ?? ['p-neut',$i['status']]);
        ?>
        <tr>
          <td style="font-family:'JetBrains Mono','Menlo','Consolas',monospace;font-size:.82rem;font-weight:700"><?= e($i['invoice_number']) ?></td>
          <td style="font-size:.86rem"><?= e($i['description']) ?></td>
          <td style="font-weight:700;text-align:right;font-variant-numeric:tabular-nums"><?= e(fmtEur((float)$i['amount_eur'])) ?></td>
          <td style="font-size:.82rem"><?= e(fmtDate($i['issue_date'])) ?><?php if ($i['due_date']): ?><br><small style="color:var(--slate-500)">fällig <?= e(fmtDate($i['due_date'])) ?></small><?php endif; ?></td>
          <td><span class="pill <?= $st[0] ?>"><?= $st[1] ?></span></td>
          <td><div class="row-actions" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
            <form method="post" class="inv-status-form" style="display:inline-flex;align-items:center;gap:4px">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
              <input type="hidden" name="action" value="invoice_status">
              <input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
              <input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=invoices">
              <select name="status" class="inv-status-select" data-current="<?= e($i['status']) ?>" data-invoice="<?= e($i['invoice_number']) ?>" title="Status ändern" style="padding:5px 22px 5px 10px;border:1px solid var(--slate-300);border-radius:99px;font:inherit;font-size:.78rem;font-weight:600;background:#fff;cursor:pointer;color:var(--slate-700);min-width:130px">
                <option value="open"      <?= $i['status'] === 'open'      ? 'selected' : '' ?>>In Bearbeitung</option>
                <option value="paid"      <?= $i['status'] === 'paid'      ? 'selected' : '' ?>>Bezahlt</option>
                <option value="overdue"   <?= $i['status'] === 'overdue'   ? 'selected' : '' ?>>Überfällig</option>
                <option value="cancelled" <?= $i['status'] === 'cancelled' ? 'selected' : '' ?>>Storniert</option>
              </select>
              <button type="submit" class="btn-mini inv-status-save" style="display:none">Setzen</button>
            </form>
            <form method="post" style="display:inline" data-pw-confirm="Löschen" data-pw-item="Rechnung <?= e($i['invoice_number']) ?>"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="invoice_delete"><input type="hidden" name="id" value="<?= (int)$i['id'] ?>"><input type="hidden" name="back_to_url" value="<?= e($selfUrl) ?>&tab=invoices"><button type="submit" class="btn-mini b-bad">Löschen</button></form>
          </div></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>
<?php endif; /* end Firma */ ?>


<!-- ============== TAB: AKTIVITÄT ============== -->
<div class="tab-pane <?= $activeTab === 'activity' ? 'active' : '' ?>" id="tab-activity">
  <section class="section-card list-section">
    <header class="sc-head">
      <h3>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
        Aktivitäts-Verlauf
      </h3>
      <div class="sc-meta"><span class="sc-count"><?= count($activity) ?></span> Einträge</div>
    </header>
    <?php if (empty($activity)): ?>
      <div class="sc-body empty">Noch keine Aktivität.</div>
    <?php else: ?>
    <div class="sc-body" style="padding:6px 24px">
      <div class="activity-list">
        <?php foreach ($activity as $a):
          $ts = strtotime((string)$a['ts']);
          $dateLabel = $ts ? date('d.m.Y', $ts) : '—';
          $timeLabel = $ts ? date('H:i', $ts) : '';
        ?>
        <div class="activity-item">
          <div class="activity-icon"><?= $a['icon'] ?></div>
          <div class="activity-content">
            <b><?= e($a['type']) ?>: <?= e($a['title']) ?></b>
            <?php if ($a['sub']): ?><small><?= e($a['sub']) ?></small><?php endif; ?>
          </div>
          <div class="activity-time"><?= e($dateLabel) ?><?= $timeLabel && $timeLabel !== '00:00' ? ' · ' . e($timeLabel) : '' ?></div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </section>
</div>

<script>
  /* Tab-Switcher */
  (function(){
    var tabs = document.querySelectorAll('.tab-link');
    var panes = document.querySelectorAll('.tab-pane');
    function activate(id){
      tabs.forEach(function(t){ t.classList.toggle('active', t.dataset.tab === id); });
      panes.forEach(function(p){ p.classList.toggle('active', p.id === 'tab-' + id); });
      // URL aktualisieren ohne Reload
      var url = new URL(window.location.href);
      url.searchParams.set('tab', id);
      history.replaceState(null, '', url.toString());
    }
    tabs.forEach(function(t){
      t.addEventListener('click', function(){
        activate(t.dataset.tab);
        window.scrollTo({top:0, behavior:'smooth'});
      });
    });
  })();

  /* Passwort-Generator */
  (function(){
    var box = document.getElementById('pw-suggestion');
    var genBtn = document.getElementById('pw-gen-btn');
    var useBtn = document.getElementById('pw-use-btn');
    if(!box || !genBtn) return;
    function generate(){
      // 14 Zeichen: gemischt aus Buchstaben (groß/klein) + Zahlen + 2 Sonderzeichen
      var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
      var sym   = '!#$%&*+?@';
      var out = '';
      for(var i=0;i<12;i++) out += chars[Math.floor(Math.random()*chars.length)];
      out += sym[Math.floor(Math.random()*sym.length)];
      out += chars[Math.floor(Math.random()*chars.length)];
      // Shuffle
      out = out.split('').sort(function(){return Math.random()-0.5}).join('');
      box.textContent = out;
    }
    generate();
    genBtn.addEventListener('click', generate);
    if(useBtn){
      useBtn.addEventListener('click', function(){
        var pw = box.textContent;
        var f1 = document.querySelector('input[name="new_password"]');
        var f2 = document.querySelector('input[name="new_password_confirm"]');
        if(f1) f1.value = pw;
        if(f2) f2.value = pw;
        if(f1) f1.focus();
      });
    }
  })();
</script>

<!-- ============== Passwort-Bestätigungs-Modal ============== -->
<div id="pw-confirm-modal" class="pw-modal" role="dialog" aria-modal="true" aria-labelledby="pm-title">
  <div class="pw-modal-bg" data-pw-cancel></div>
  <div class="pw-modal-card">
    <div class="pm-icon">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
    </div>
    <h3 id="pm-title">Löschen bestätigen</h3>
    <p id="pm-desc">Diese Aktion ist <b>endgültig</b>. Bitte geben Sie zur Sicherheit Ihr Admin-Passwort ein.</p>
    <div class="pm-error" id="pm-error"></div>
    <form id="pw-modal-form" method="post" autocomplete="off">
      <div id="pw-modal-hidden"><!-- versteckte Felder werden per JS injiziert --></div>
      <input type="password" name="admin_password" id="pm-password" placeholder="Ihr Admin-Passwort" required autocomplete="current-password">
      <div class="pm-actions">
        <button type="button" class="pm-cancel" data-pw-cancel>Abbrechen</button>
        <button type="submit" class="pm-confirm" id="pm-submit">Bestätigen &amp; Löschen</button>
      </div>
    </form>
  </div>
</div>

<script>
  /* Passwort-Bestätigungs-Modal — für alle Buttons mit data-pw-confirm="..." */
  (function(){
    var modal   = document.getElementById('pw-confirm-modal');
    var titleEl = document.getElementById('pm-title');
    var descEl  = document.getElementById('pm-desc');
    var errEl   = document.getElementById('pm-error');
    var pwField = document.getElementById('pm-password');
    var hiddenBox = document.getElementById('pw-modal-hidden');
    var modalForm = document.getElementById('pw-modal-form');
    var submitBtn = document.getElementById('pm-submit');
    if (!modal) return;

    function close(){
      modal.classList.remove('open');
      pwField.value = '';
      errEl.classList.remove('show');
      errEl.textContent = '';
      hiddenBox.innerHTML = '';
    }
    function open(originForm, opts){
      // versteckte Felder aus originalem Form übernehmen
      hiddenBox.innerHTML = '';
      Array.from(originForm.querySelectorAll('input[type="hidden"]')).forEach(function(inp){
        var c = inp.cloneNode(true);
        hiddenBox.appendChild(c);
      });
      // Texte setzen
      if (opts.title) titleEl.textContent = opts.title;
      if (opts.desc)  descEl.innerHTML = opts.desc;
      if (opts.confirmLabel) submitBtn.textContent = opts.confirmLabel;
      modal.classList.add('open');
      setTimeout(function(){ pwField.focus(); }, 50);
    }

    // Trigger: alle Formulare mit data-pw-confirm
    document.querySelectorAll('form[data-pw-confirm]').forEach(function(form){
      form.addEventListener('submit', function(e){
        e.preventDefault();
        var label = form.dataset.pwConfirm || 'Löschen';
        var item  = form.dataset.pwItem || '';
        open(form, {
          title: label + ' bestätigen',
          desc:  'Sie sind dabei, <b>' + (item || 'einen Eintrag') + '</b> endgültig zu löschen. Diese Aktion kann nicht rückgängig gemacht werden.<br><br>Geben Sie zur Bestätigung Ihr Admin-Passwort ein.',
          confirmLabel: 'Bestätigen & ' + label
        });
      });
    });

    // Cancel-Buttons + Backdrop
    modal.querySelectorAll('[data-pw-cancel]').forEach(function(el){
      el.addEventListener('click', close);
    });
    // ESC
    document.addEventListener('keydown', function(e){
      if (e.key === 'Escape' && modal.classList.contains('open')) close();
    });
  })();

  /* Rechnungs-Status: Confirm beim Wechsel + Auto-Submit */
  (function(){
    var labels = {'open':'In Bearbeitung','paid':'Bezahlt','overdue':'Überfällig','cancelled':'Storniert'};
    document.querySelectorAll('.inv-status-select').forEach(function(sel){
      sel.addEventListener('change', function(){
        var current = sel.dataset.current || 'open';
        var next    = sel.value;
        var inv     = sel.dataset.invoice || 'Rechnung';
        if (next === current) return;
        var msg = 'Rechnung „' + inv + '" auf Status „' + (labels[next] || next) + '" setzen?';
        if (!confirm(msg)) {
          sel.value = current; // zurücksetzen
          return;
        }
        sel.form.submit();
      });
    });
  })();
</script>

<?php dash_help_close(true); ?>
