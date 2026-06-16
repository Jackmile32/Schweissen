<?php
// =====================================================================
// admin.php — Admin-Übersicht (kompakt)
//
// Zeigt:
//   · KPIs (Gesamt-Status)
//   · Offene Buchungen (Priorität, sofort sichtbar)
//   · Hochgeladene Dateien (letzte Aktivität)
//   · KUNDEN-LISTE mit Suche — Klick auf einen Kunden öffnet
//     admin-user.php?id=X mit allem zu diesem einen Kunden
//
// Verwaltung pro Kunde (Termine, Zertifikate, Module, Mitarbeitende,
// Rechnungen) erfolgt in admin-user.php.
// =====================================================================
$REQUIRED_USER_TYPE = 'admin';
require __DIR__ . '/auth_check.php';
require __DIR__ . '/_helpers.php';
require __DIR__ . '/_admin_actions.php'; // POST-Handler + Flash

$csrf = csrfToken();

// ---------- Filter / Suche ----------
$search    = trim((string)($_GET['q'] ?? ''));
$roleFilter= $_GET['role'] ?? 'all';   // all | participant | company | admin

// Rollen-Modus → bestimmt Sidebar-Active + Spalten-Layout
$mode = 'all';
if ($roleFilter === 'participant') $mode = 'participants';
elseif ($roleFilter === 'company')  $mode = 'companies';
elseif ($roleFilter === 'admin')    $mode = 'admins';

// Page-Title + Lead je nach Modus
$pageTitle = 'Übersicht';
$pageLead  = 'Klicken Sie unten auf einen Kunden, um alle zugehörigen Daten (Termine, Zertifikate, Module, Rechnungen) zu öffnen.';
$pageEyebrow = 'Admin';
if ($mode === 'participants') {
    $pageTitle  = 'Teilnehmer';
    $pageLead   = 'Alle registrierten Teilnehmenden — Klick auf eine Zeile öffnet die Detail-Verwaltung (Module, Termine, Zertifikate).';
    $pageEyebrow= 'Admin › Kunden';
} elseif ($mode === 'companies') {
    $pageTitle  = 'Firmen';
    $pageLead   = 'Alle registrierten Firmen-Konten — Klick auf eine Zeile öffnet die Detail-Verwaltung (Mitarbeitende, Buchungen, Rechnungen).';
    $pageEyebrow= 'Admin › Kunden';
} elseif ($mode === 'admins') {
    $pageTitle  = 'Admins & Rollen';
    $pageLead   = 'Alle Admin-Konten mit voller Verwaltungs-Berechtigung. Über „Verwalten" können Sie pro Konto die Rolle ändern (Teilnehmer · Firma · Admin) oder das Konto sperren.';
    $pageEyebrow= 'Admin › Zugriff';
}

// ---------- Daten laden ----------
// KPIs
$kpi = [
    'participants' => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE user_type='participant' AND is_active=1")->fetchColumn(),
    'companies'    => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE user_type='company' AND is_active=1")->fetchColumn(),
    'admins'       => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE user_type='admin' AND is_active=1")->fetchColumn(),
    'pending'      => (int)$pdo->query("SELECT COUNT(*) FROM users WHERE is_active=0 AND user_type IN ('participant','company') AND last_login_at IS NULL")->fetchColumn(),
    'bookings_pen' => (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status='requested'")->fetchColumn(),
    'bookings_run' => (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status IN ('confirmed','running')")->fetchColumn(),
    'events_up'    => (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_date >= CURDATE()")->fetchColumn(),
    'exams_up'     => (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_type='exam' AND event_date >= CURDATE()")->fetchColumn(),
    'certs_pending'=> (int)$pdo->query("SELECT COUNT(*) FROM certificates WHERE status='pending'")->fetchColumn(),
    'inv_open'     => (float)$pdo->query("SELECT COALESCE(SUM(amount_eur),0) FROM invoices WHERE status IN ('open','overdue')")->fetchColumn(),
];

// User-Liste — mit Suche + Filter + Aggregat-Daten pro Zeile
$where = ["1=1"];
$params= [];
if ($roleFilter !== 'all' && in_array($roleFilter, ['participant','company','admin'], true)) {
    $where[] = "u.user_type = ?";
    $params[] = $roleFilter;
}
if ($search !== '') {
    $where[] = "(u.email LIKE ? OR u.firstname LIKE ? OR u.lastname LIKE ? OR u.company_name LIKE ? OR u.contact_person LIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare(
    "SELECT u.id, u.user_type, u.email, u.firstname, u.lastname, u.company_name, u.contact_person,
            u.is_active, u.created_at, u.last_login_at,
            (SELECT COUNT(*) FROM enrollments en WHERE en.user_id = u.id AND en.status IN ('active','planned')) AS enr_active,
            (SELECT COUNT(*) FROM events ev WHERE ev.user_id = u.id AND ev.event_date >= CURDATE()) AS events_up,
            (SELECT COUNT(*) FROM certificates c WHERE c.user_id = u.id AND c.status='issued') AS certs_issued,
            (SELECT COUNT(*) FROM bookings b WHERE b.company_user_id = u.id AND b.status IN ('requested','confirmed','running')) AS bookings_active,
            (SELECT COUNT(*) FROM employees e WHERE e.company_user_id = u.id AND e.is_active=1) AS employees_count
       FROM users u
      WHERE $whereSql
      ORDER BY (u.user_type='admin') DESC, (u.is_active=1) DESC, u.last_login_at DESC, u.created_at DESC
      LIMIT 100"
);
$stmt->execute($params);
$users = $stmt->fetchAll();

// Pending User-Freischaltungen (neue Registrierungen, noch nicht freigegeben)
$pendingUsers = $pdo->query(
    "SELECT id, user_type, email, firstname, lastname, company_name, contact_person, phone, created_at
       FROM users
      WHERE is_active = 0 AND user_type IN ('participant','company') AND last_login_at IS NULL
      ORDER BY created_at ASC LIMIT 20"
)->fetchAll();

// Pending Buchungen (kompakt)
$pendingBookings = $pdo->query(
    "SELECT b.*, m.name_de AS module_name, u.email, u.company_name, u.firstname, u.lastname, u.user_type
       FROM bookings b
       JOIN modules m ON m.id = b.module_id
       JOIN users   u ON u.id = b.company_user_id
      WHERE b.status='requested'
      ORDER BY b.created_at ASC LIMIT 10"
)->fetchAll();

// Letzte Uploads (kompakt)
$uploadedFiles = $pdo->query(
    "SELECT 'material' AS source, m.id, m.title, m.file_path, m.created_at, m.module_id AS context, NULL AS user_email
       FROM materials m WHERE m.file_path IS NOT NULL
     UNION ALL
     SELECT 'cert' AS source, c.id, c.title, c.file_path, c.created_at, c.module_id AS context, u.email AS user_email
       FROM certificates c JOIN users u ON u.id = c.user_id WHERE c.file_path IS NOT NULL
     ORDER BY created_at DESC, id DESC LIMIT 10"
)->fetchAll();

require __DIR__ . '/_dashboard_shell.php';
dash_head('Admin · Übersicht');
?>
<style>
  /* KPI-Grid */
  .kpi-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px}
  @media (max-width:1080px){.kpi-grid{grid-template-columns:repeat(2,1fr)}}
  .kpi{background:#fff;border:1px solid var(--rule);border-radius:var(--r);padding:16px 18px;display:flex;flex-direction:column;gap:5px;transition:transform .15s var(--ease),box-shadow .15s var(--ease)}
  .kpi:hover{transform:translateY(-1px);box-shadow:var(--shadow-2)}
  .kpi .k-top{display:flex;align-items:center;gap:8px;color:var(--slate-500);font-size:.7rem;letter-spacing:.08em;text-transform:uppercase;font-weight:700}
  .kpi .k-top svg{width:14px;height:14px}
  .kpi .k-val{font-size:1.5rem;font-weight:700;color:var(--slate-900);letter-spacing:-.015em;line-height:1.15;margin-top:2px}
  .kpi .k-sub{font-size:.76rem;color:var(--slate-500)}
  .kpi.k-warn .k-val{color:var(--warn)}
  .kpi.k-ok .k-val{color:var(--success)}
  .kpi.k-acc .k-val{color:var(--primary)}

  /* Such-/Filter-Toolbar */
  .toolbar{display:flex;align-items:center;gap:12px;flex-wrap:wrap;background:#fff;border:1px solid var(--rule);border-radius:var(--r);padding:14px 18px;box-shadow:var(--shadow-1)}
  .toolbar .search{flex:1;min-width:240px;max-width:480px;position:relative}
  .toolbar .search svg{position:absolute;left:14px;top:50%;transform:translateY(-50%);width:16px;height:16px;color:var(--slate-400);pointer-events:none}
  .toolbar .search input{width:100%;padding:11px 14px 11px 42px;background:var(--slate-50);border:1px solid var(--slate-200);border-radius:99px;font-size:.94rem;color:var(--slate-700)}
  .toolbar .search input:focus{outline:none;border-color:var(--primary);background:#fff;box-shadow:0 0 0 3px rgba(0,56,116,.1)}
  .toolbar .filter-pills{display:flex;gap:6px;flex-wrap:wrap}
  .pill-link{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;background:#fff;border:1px solid var(--slate-200);border-radius:99px;color:var(--slate-700);text-decoration:none;font-size:.84rem;font-weight:600;transition:all .15s var(--ease)}
  .pill-link:hover{border-color:var(--primary);color:var(--primary);text-decoration:none}
  .pill-link.active{background:var(--primary);color:#fff;border-color:var(--primary)}
  .pill-link .count{background:rgba(0,0,0,.08);color:inherit;padding:1px 7px;border-radius:99px;font-size:.7rem;font-weight:700}
  .pill-link.active .count{background:rgba(255,255,255,.25);color:#fff}

  /* Karten / Tabellen */
  .a-table{width:100%;border-collapse:collapse;font-size:.88rem;min-width:600px}
  .a-table th{text-align:left;padding:11px 18px;font-size:.68rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--slate-500);background:var(--slate-50);border-bottom:1px solid var(--rule);white-space:nowrap}
  .a-table td{padding:12px 18px;border-bottom:1px solid var(--rule);color:var(--slate-700);vertical-align:middle}
  .a-table tr:last-child td{border-bottom:0}
  .a-table tr:hover{background:var(--slate-50);cursor:pointer}
  .a-table tr.clickable a.row-link{color:inherit;text-decoration:none}
  .a-name{display:flex;align-items:center;gap:10px;min-width:0}
  .a-name .av{display:inline-grid;place-items:center;width:36px;height:36px;border-radius:50%;color:#fff;font-weight:700;font-size:.78rem;flex:none}
  .a-name .av.av-p{background:linear-gradient(135deg,#3b82f6,#06b6d4)}
  .a-name .av.av-c{background:linear-gradient(135deg,#0f172a,#475569)}
  .a-name .av.av-a{background:linear-gradient(135deg,#d97706,#dc2626)}
  .a-name b{color:var(--slate-900);font-size:.92rem;font-weight:700;display:block;line-height:1.25;word-break:break-word}
  .a-name small{color:var(--slate-500);font-size:.78rem;display:block;word-break:break-word}
  .pill{display:inline-flex;align-items:center;padding:3px 10px;border-radius:99px;font-size:.66rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;white-space:nowrap}
  .pill.p-ok{background:var(--success-50);color:var(--success)}
  .pill.p-warn{background:var(--warn-50);color:var(--warn)}
  .pill.p-bad{background:var(--danger-50);color:var(--danger)}
  .pill.p-neut{background:var(--slate-100);color:var(--slate-600)}
  .pill.p-info{background:var(--primary-50);color:var(--primary)}
  .pill.p-acc{background:var(--accent-50);color:var(--accent-600)}
  .stat-mini{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;background:var(--slate-100);border-radius:99px;font-size:.72rem;font-weight:700;color:var(--slate-700);margin-right:4px}
  .stat-mini svg{width:11px;height:11px;color:var(--slate-500)}
  .stat-mini.s-acc{background:var(--accent-50);color:var(--accent-600)}
  .stat-mini.s-acc svg{color:var(--accent-600)}
  .stat-mini.s-info{background:var(--primary-50);color:var(--primary)}
  .stat-mini.s-info svg{color:var(--primary)}
  .stat-mini.s-ok{background:var(--success-50);color:var(--success)}
  .stat-mini.s-ok svg{color:var(--success)}
  .open-btn{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;background:var(--primary);color:#fff;border-radius:99px;text-decoration:none;font-size:.82rem;font-weight:700;transition:background .15s var(--ease)}
  .open-btn:hover{background:var(--primary-700);color:#fff;text-decoration:none}
  .open-btn svg{width:13px;height:13px}

  /* Aktion erforderlich */
  .action-card{background:linear-gradient(135deg, var(--warn-50) 0%, #fff 100%);border:1px solid var(--warn-100);border-left:4px solid #f59e0b;border-radius:var(--r);padding:18px 22px;display:flex;align-items:center;gap:16px;flex-wrap:wrap}
  .action-card .ac-ico{display:grid;place-items:center;width:44px;height:44px;background:#fff;color:#f59e0b;border-radius:12px;border:1px solid var(--warn-100);flex:none}
  .action-card .ac-ico svg{width:22px;height:22px}
  .action-card .ac-text{flex:1;min-width:200px}
  .action-card .ac-text b{display:block;color:#92400e;font-size:1rem;margin-bottom:2px}
  .action-card .ac-text p{margin:0;color:#78350f;font-size:.88rem;line-height:1.4}
  .action-card .ac-actions{margin-left:auto}

  /* Pending Buchungen kompakt */
  .booking-row{display:grid;grid-template-columns:1fr auto;gap:12px;align-items:center;padding:12px 0;border-bottom:1px solid var(--rule)}
  .booking-row:last-child{border-bottom:0}
  .booking-row .br-info b{color:var(--slate-900);font-size:.92rem}
  .booking-row .br-info small{display:block;color:var(--slate-500);font-size:.8rem;margin-top:2px}
  .booking-row .br-actions{display:flex;gap:6px;flex-wrap:wrap}
  .btn-mini{display:inline-flex;align-items:center;gap:5px;padding:6px 12px;background:#fff;border:1px solid var(--rule);border-radius:99px;color:var(--slate-700);text-decoration:none;font-size:.78rem;font-weight:700;cursor:pointer;font-family:inherit;transition:all .15s var(--ease)}
  .btn-mini:hover{border-color:var(--primary);color:var(--primary);text-decoration:none}
  .btn-mini.b-ok{background:var(--success);color:#fff;border-color:var(--success)}
  .btn-mini.b-ok:hover{background:#166534;border-color:#166534;color:#fff}
  .btn-mini.b-bad{color:var(--danger);border-color:var(--danger-100)}
  .btn-mini.b-bad:hover{background:var(--danger);border-color:var(--danger);color:#fff}

  /* Uploads kompakt */
  .upload-list{display:flex;flex-direction:column;gap:1px;background:var(--slate-100);border-radius:var(--r-sm);overflow:hidden}
  .upload-row{display:grid;grid-template-columns:auto 1fr auto;gap:12px;align-items:center;padding:10px 14px;background:#fff;font-size:.85rem}
  .upload-row .u-tag{padding:2px 8px;border-radius:4px;font-size:.66rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;white-space:nowrap}
  .upload-row .u-tag.u-cert{background:var(--accent-50);color:var(--accent-600)}
  .upload-row .u-tag.u-mat{background:var(--primary-50);color:var(--primary)}
  .upload-row .u-title{color:var(--slate-900);font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
  .upload-row .u-title small{display:block;color:var(--slate-500);font-size:.74rem;font-weight:500;margin-top:2px}
  .upload-row a{color:var(--primary);font-weight:700;font-size:.78rem;text-decoration:none;white-space:nowrap}
  .upload-row a:hover{text-decoration:underline}

  .empty-soft{padding:24px 22px;color:var(--slate-500);font-size:.92rem;text-align:center}

  /* Responsive Table */
  @media (max-width:760px){
    .a-table{min-width:0}
    .a-table thead{display:none}
    .a-table tbody tr{display:block;padding:14px 16px;border-bottom:1px solid var(--rule)}
    .a-table tbody td{display:block;padding:6px 0;border:0}
    .a-table td.cell-stats, .a-table td.cell-action{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px}
  }
</style>
<?php
dash_topbar($currentUser, $pageTitle, $pageEyebrow);
$activeSidebar = $mode === 'participants' ? 'participants'
              : ($mode === 'companies' ? 'companies'
              : ($mode === 'admins' ? 'admins' : 'home'));
dash_sidebar_open($currentUser, $activeSidebar);
?>

<p style="margin:0 0 14px;color:var(--slate-600);font-size:.94rem">
  <?= $pageLead ?>
</p>

<?php if ($flash): ?>
  <div class="notice <?= $flashType === 'ok' ? 'n-ok' : 'n-error' ?>" role="status">
    <?php if ($flashType === 'ok'): ?>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
    <?php else: ?>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <?php endif; ?>
    <div>
      <b><?= $flashType === 'ok' ? 'Aktion erfolgreich' : 'Fehler' ?></b>
      <span><?= e($flash) ?></span>
    </div>
  </div>
<?php endif; ?>

<?php if ($mode === 'all'): /* KPIs + Pending nur in Übersicht */ ?>
<!-- ============== KPIs ============== -->
<div class="kpi-grid">
  <div class="kpi k-acc">
    <span class="k-top"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg><span>Teilnehmende</span></span>
    <span class="k-val"><?= $kpi['participants'] ?></span>
    <span class="k-sub">aktive Konten</span>
  </div>
  <div class="kpi">
    <span class="k-top"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg><span>Firmen</span></span>
    <span class="k-val"><?= $kpi['companies'] ?></span>
    <span class="k-sub">Firmenkonten</span>
  </div>
  <div class="kpi <?= $kpi['pending'] > 0 ? 'k-warn' : '' ?>" <?= $kpi['pending'] > 0 ? 'style="cursor:pointer" onclick="document.getElementById(\'sec-pending-users\').scrollIntoView({behavior:\'smooth\'})"' : '' ?>>
    <span class="k-top"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg><span>Neue Anmeldungen</span></span>
    <span class="k-val"><?= $kpi['pending'] ?></span>
    <span class="k-sub"><?= $kpi['pending'] === 0 ? 'alle freigeschaltet' : 'warten auf Freischaltung' ?></span>
  </div>
  <div class="kpi <?= $kpi['bookings_pen'] > 0 ? 'k-warn' : '' ?>">
    <span class="k-top"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><span>Offene Anfragen</span></span>
    <span class="k-val"><?= $kpi['bookings_pen'] ?></span>
    <span class="k-sub"><?= $kpi['bookings_pen'] === 0 ? 'Alle bearbeitet' : 'warten' ?></span>
  </div>
  <div class="kpi k-ok">
    <span class="k-top"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg><span>Laufend</span></span>
    <span class="k-val"><?= $kpi['bookings_run'] ?></span>
    <span class="k-sub">bestätigt &amp; laufend</span>
  </div>
  <div class="kpi">
    <span class="k-top"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg><span>Termine</span></span>
    <span class="k-val"><?= $kpi['events_up'] ?></span>
    <span class="k-sub"><?= $kpi['exams_up'] ?> Prüfungen</span>
  </div>
  <div class="kpi <?= $kpi['certs_pending'] > 0 ? 'k-warn' : '' ?>">
    <span class="k-top"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg><span>Cert. ausstehend</span></span>
    <span class="k-val"><?= $kpi['certs_pending'] ?></span>
    <span class="k-sub">noch nicht ausgestellt</span>
  </div>
  <div class="kpi <?= $kpi['inv_open'] > 0 ? 'k-warn' : '' ?>">
    <span class="k-top"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg><span>Offene Rechnungen</span></span>
    <span class="k-val"><?= e(fmtEur($kpi['inv_open'])) ?></span>
    <span class="k-sub">noch offen</span>
  </div>
  <div class="kpi">
    <span class="k-top"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M17 8l-5-5-5 5M12 3v12"/></svg><span>Materialien</span></span>
    <span class="k-val"><?= count($uploadedFiles) ?>+</span>
    <span class="k-sub">letzte Uploads</span>
  </div>
</div>

<!-- ============== Neue Anmeldungen — warten auf Freischaltung ============== -->
<?php if (!empty($pendingUsers)): ?>
<section class="panel" id="sec-pending-users" style="border-left:4px solid #f59e0b">
  <header class="panel-head">
    <h2 style="color:#92400e">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:#f59e0b"><path d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>
      Neue Anmeldungen — warten auf Freischaltung
    </h2>
    <span class="head-meta"><?= count($pendingUsers) ?> wartet auf Sie</span>
  </header>
  <div class="panel-body">
    <p style="margin:0 0 14px;color:var(--slate-600);font-size:.92rem;line-height:1.5">
      Diese Konten haben sich gerade selbst registriert. Bevor sie sich einloggen können, müssen Sie sie hier freischalten.
    </p>
    <?php foreach ($pendingUsers as $pu):
      $puIsCompany = $pu['user_type'] === 'company';
      $puName = $puIsCompany ? ($pu['company_name'] ?: $pu['email']) : trim(($pu['firstname'] ?? '') . ' ' . ($pu['lastname'] ?? ''));
      if (!$puName) $puName = $pu['email'];
    ?>
    <div class="booking-row">
      <div class="br-info">
        <b><?= e($puName) ?></b>
        <span class="pill <?= $puIsCompany ? 'p-info' : 'p-neut' ?>" style="margin-left:6px;font-size:.62rem;padding:2px 8px"><?= $puIsCompany ? 'Firma' : 'Teilnehmer' ?></span>
        <small>
          <?= e($pu['email']) ?>
          <?php if ($puIsCompany && $pu['contact_person']): ?> · <?= e($pu['contact_person']) ?><?php endif; ?>
          <?php if ($pu['phone']): ?> · <?= e($pu['phone']) ?><?php endif; ?>
          · registriert am <?= e(fmtDate(substr((string)$pu['created_at'],0,10))) ?>
        </small>
      </div>
      <div class="br-actions">
        <form method="post" style="display:inline">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <input type="hidden" name="action" value="user_toggle">
          <input type="hidden" name="id" value="<?= (int)$pu['id'] ?>">
          <input type="hidden" name="back_to_url" value="admin.php#sec-pending-users">
          <button type="submit" class="btn-mini b-ok">✓ Freischalten</button>
        </form>
        <a class="btn-mini" href="admin-user.php?id=<?= (int)$pu['id'] ?>">Details öffnen →</a>
        <form method="post" style="display:inline" onsubmit="return confirm('Anmeldung ablehnen? Das Konto wird komplett gelöscht.')">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <input type="hidden" name="action" value="user_delete">
          <input type="hidden" name="id" value="<?= (int)$pu['id'] ?>">
          <input type="hidden" name="back_to_url" value="admin.php#sec-pending-users">
          <button type="submit" class="btn-mini b-bad">Ablehnen</button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- ============== Aktion erforderlich (wenn offene Anfragen) ============== -->
<?php if (!empty($pendingBookings)): ?>
<section class="panel" id="sec-bookings">
  <header class="panel-head">
    <h2>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      Offene Buchungs-Anfragen
    </h2>
    <span class="head-meta"><?= count($pendingBookings) ?> wartet auf Sie</span>
  </header>
  <div class="panel-body">
    <?php foreach ($pendingBookings as $b):
      $isCompany = $b['user_type'] === 'company';
      $name = $isCompany ? ($b['company_name'] ?: $b['email']) : trim(($b['firstname'] ?? '') . ' ' . ($b['lastname'] ?? ''));
    ?>
    <div class="booking-row">
      <div class="br-info">
        <b><?= e($name) ?></b> · <span style="color:var(--primary);font-weight:700">Modul <?= e($b['module_id']) ?></span> · <?= e($b['module_name']) ?>
        <small>
          <?php if ($b['start_date']): ?>Wunsch ab <?= e(fmtDate($b['start_date'])) ?> · <?php endif; ?>
          angefragt am <?= e(fmtDate(substr((string)$b['created_at'],0,10))) ?>
          <?php if ($b['notes']): ?> · „<?= e(mb_substr($b['notes'], 0, 80)) ?>"<?php endif; ?>
        </small>
      </div>
      <div class="br-actions">
        <form method="post" style="display:inline">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <input type="hidden" name="action" value="booking_confirm">
          <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
          <input type="hidden" name="back_to_url" value="admin.php#sec-bookings">
          <button type="submit" class="btn-mini b-ok">Bestätigen</button>
        </form>
        <form method="post" style="display:inline" onsubmit="return confirm('Buchung stornieren?')">
          <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
          <input type="hidden" name="action" value="booking_cancel">
          <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
          <input type="hidden" name="back_to_url" value="admin.php#sec-bookings">
          <button type="submit" class="btn-mini b-bad">Stornieren</button>
        </form>
        <a class="btn-mini" href="admin-user.php?id=<?= (int)$b['company_user_id'] ?>">Kunde öffnen →</a>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
<?php endif; /* end mode==='all' for KPIs+Bookings */ ?>

<?php if ($mode !== 'all'):
  // Anlege-Form für aktuellen Filter-Modus
  $createTypeMap = ['companies' => 'company', 'admins' => 'admin', 'participants' => 'participant'];
  $createType    = $createTypeMap[$mode] ?? 'participant';
  $createLabel   = $mode === 'companies' ? 'Firma' : ($mode === 'admins' ? 'Admin' : 'Teilnehmer/in');
  $createNote    = $mode === 'admins'
      ? 'Achtung: Admins haben Vollzugriff auf das Backend — alle Kunden, Buchungen, Zertifikate und Rechnungen.'
      : 'Das Konto wird sofort aktiv erstellt. Teilen Sie die Login-Daten dem Kunden mit, der sich dann unter <code style="background:var(--slate-100);padding:1px 6px;border-radius:4px;font-size:.82rem">/login.php</code> anmelden kann.';
?>
<!-- ============== Neuen Account anlegen (für aktuellen Filter-Modus) ============== -->
<section class="panel" style="overflow:hidden;margin-bottom:18px;border-top:3px solid <?= $mode === 'admins' ? 'var(--accent)' : 'var(--primary)' ?>">
  <details<?= empty($users) ? ' open' : '' ?> style="background:#fff">
    <summary style="padding:14px 22px;cursor:pointer;font-weight:700;font-size:.95rem;color:var(--slate-900);list-style:none;display:flex;align-items:center;gap:10px;border-bottom:1px solid var(--rule);background:var(--slate-50)">
      <span style="display:inline-grid;place-items:center;width:22px;height:22px;background:<?= $mode === 'admins' ? 'var(--accent)' : 'var(--primary)' ?>;color:#fff;border-radius:50%;font-weight:700;font-size:.84rem;flex:none">+</span>
      <span>Neue<?= $mode === 'companies' ? ' Firma' : ($mode === 'admins' ? 'n Admin' : ' Teilnehmer/in') ?> anlegen</span>
      <span style="margin-left:auto;font-size:.78rem;color:var(--slate-500);font-weight:500"><?= $mode === 'admins' ? 'höchste Berechtigungsstufe' : 'manuell durch Admin' ?></span>
    </summary>
    <div style="padding:22px 24px">
      <?php if ($mode === 'admins'): ?>
        <div class="notice n-warn" style="margin-bottom:16px">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
          <div>
            <b>Admin-Konto mit Vollzugriff</b>
            <span>Der neue Admin kann alle Kunden, Buchungen, Zertifikate, Rechnungen und Rollen einsehen und bearbeiten. Vergeben Sie diese Rolle nur an vertrauenswürdige Personen.</span>
          </div>
        </div>
      <?php endif; ?>
      <form method="post" style="display:grid;gap:16px">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="user_create">
        <input type="hidden" name="new_type" value="<?= e($createType) ?>">
        <input type="hidden" name="back_to_url" value="admin.php?role=<?= e($roleFilter) ?>">

        <?php if ($mode === 'companies'): ?>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
            <label style="display:flex;flex-direction:column;gap:5px">
              <span style="font-weight:700;color:var(--slate-800);font-size:.88rem">Firmenname <span style="color:var(--accent-600)">*</span></span>
              <input type="text" name="company_name" required placeholder="z. B. Acme Metallbau GmbH" style="padding:10px 13px;border:1px solid var(--slate-300);border-radius:8px;font:inherit;font-size:.94rem">
            </label>
            <label style="display:flex;flex-direction:column;gap:5px">
              <span style="font-weight:700;color:var(--slate-800);font-size:.88rem">Ansprechpartner</span>
              <input type="text" name="contact_person" placeholder="z. B. Max Mustermann" style="padding:10px 13px;border:1px solid var(--slate-300);border-radius:8px;font:inherit;font-size:.94rem">
            </label>
          </div>
          <label style="display:flex;flex-direction:column;gap:5px">
            <span style="font-weight:700;color:var(--slate-800);font-size:.88rem">Telefon</span>
            <input type="text" name="phone" placeholder="z. B. +49 221 0000 0000" style="padding:10px 13px;border:1px solid var(--slate-300);border-radius:8px;font:inherit;font-size:.94rem">
          </label>
        <?php else: /* participant ODER admin — gleiche Felder */ ?>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
            <label style="display:flex;flex-direction:column;gap:5px">
              <span style="font-weight:700;color:var(--slate-800);font-size:.88rem">Vorname <span style="color:var(--accent-600)">*</span></span>
              <input type="text" name="firstname" required placeholder="<?= $mode === 'admins' ? 'z. B. Sami' : 'z. B. Max' ?>" style="padding:10px 13px;border:1px solid var(--slate-300);border-radius:8px;font:inherit;font-size:.94rem">
            </label>
            <label style="display:flex;flex-direction:column;gap:5px">
              <span style="font-weight:700;color:var(--slate-800);font-size:.88rem">Nachname <span style="color:var(--accent-600)">*</span></span>
              <input type="text" name="lastname" required placeholder="<?= $mode === 'admins' ? 'z. B. Berger' : 'z. B. Mustermann' ?>" style="padding:10px 13px;border:1px solid var(--slate-300);border-radius:8px;font:inherit;font-size:.94rem">
            </label>
          </div>
        <?php endif; ?>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
          <label style="display:flex;flex-direction:column;gap:5px">
            <span style="font-weight:700;color:var(--slate-800);font-size:.88rem">E-Mail <span style="color:var(--accent-600)">*</span></span>
            <input type="email" name="email" required placeholder="kontakt@firma.de" style="padding:10px 13px;border:1px solid var(--slate-300);border-radius:8px;font:inherit;font-size:.94rem">
          </label>
          <label style="display:flex;flex-direction:column;gap:5px">
            <span style="font-weight:700;color:var(--slate-800);font-size:.88rem">Passwort <span style="color:var(--accent-600)">*</span></span>
            <input type="text" name="password" required minlength="8" placeholder="min. 8 Zeichen" style="padding:10px 13px;border:1px solid var(--slate-300);border-radius:8px;font:inherit;font-size:.94rem">
          </label>
        </div>

        <div style="display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;padding-top:6px;border-top:1px dashed var(--slate-200)">
          <span style="font-size:.84rem;color:var(--slate-500);line-height:1.5;max-width:50ch">
            <?= $createNote /* HTML allowed, intentional */ ?>
          </span>
          <button type="submit" style="padding:10px 20px;background:<?= $mode === 'admins' ? 'var(--accent)' : 'var(--primary)' ?>;color:#fff;border:0;border-radius:99px;font:inherit;font-size:.92rem;font-weight:700;cursor:pointer">
            <?= $createLabel ?>-Konto anlegen
          </button>
        </div>
      </form>
    </div>
  </details>
</section>
<?php endif; ?>

<!-- ============== KUNDEN-LISTE (Hauptbereich) ============== -->
<section class="panel" id="sec-users">
  <header class="panel-head">
    <h2>
      <?php if ($mode === 'companies'): ?>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg>
        Firmen-Konten
      <?php elseif ($mode === 'participants'): ?>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
        Teilnehmer-Konten
      <?php elseif ($mode === 'admins'): ?>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>
        Admin-Konten
      <?php else: ?>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
        Alle Kunden
      <?php endif; ?>
    </h2>
    <span class="head-meta"><?= count($users) ?> angezeigt</span>
  </header>
  <div class="panel-body">

    <!-- Such-Toolbar (Rollen-Filter steht jetzt in der Sidebar) -->
    <form method="get" class="toolbar" style="margin-bottom:14px">
      <?php if ($mode !== 'all'): ?>
        <input type="hidden" name="role" value="<?= e($roleFilter) ?>">
      <?php endif; ?>
      <div class="search">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="Suchen: Name, E-Mail, Firma …" autocomplete="off">
      </div>
      <?php if ($mode === 'all'): ?>
      <div class="filter-pills" role="group" aria-label="Rollen-Filter">
        <a class="pill-link active" href="?<?= http_build_query(['q' => $search, 'role' => 'all']) ?>#sec-users">Alle</a>
        <a class="pill-link" href="?<?= http_build_query(['q' => $search, 'role' => 'participant']) ?>">Teilnehmer <span class="count"><?= $kpi['participants'] ?></span></a>
        <a class="pill-link" href="?<?= http_build_query(['q' => $search, 'role' => 'company']) ?>">Firmen <span class="count"><?= $kpi['companies'] ?></span></a>
        <a class="pill-link" href="?<?= http_build_query(['q' => $search, 'role' => 'admin']) ?>">Admins <span class="count"><?= $kpi['admins'] ?></span></a>
      </div>
      <?php endif; ?>
      <?php if ($search): ?>
        <a href="<?= $mode === 'all' ? 'admin.php#sec-users' : 'admin.php?role='.e($roleFilter) ?>" class="pill-link">✕ Suche löschen</a>
      <?php endif; ?>
    </form>

    <?php if (empty($users)): ?>
      <div class="empty-soft" style="padding:36px 24px;text-align:center">
        <?php if ($search): ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" style="width:42px;height:42px;color:var(--slate-300);margin:0 auto 10px;display:block"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          <b style="color:var(--slate-700);display:block;margin-bottom:4px;font-size:1rem">Keine Treffer für „<?= e($search) ?>"</b>
          <p style="margin:0;color:var(--slate-500)">Versuchen Sie einen anderen Suchbegriff oder <a href="<?= $mode === 'all' ? 'admin.php#sec-users' : 'admin.php?role='.e($roleFilter) ?>" style="color:var(--primary);font-weight:700">Suche löschen</a>.</p>
        <?php elseif ($mode === 'companies'): ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" style="width:42px;height:42px;color:var(--slate-300);margin:0 auto 10px;display:block"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg>
          <b style="color:var(--slate-700);display:block;margin-bottom:4px;font-size:1rem">Noch keine Firmen-Konten</b>
          <p style="margin:0 auto;color:var(--slate-500);max-width:42ch;line-height:1.55">
            Firmen können sich selbst registrieren über <a href="register.php" target="_blank" style="color:var(--primary);font-weight:700">/register.php</a> — oder Sie legen <a href="#" onclick="document.querySelector('details').open=true;event.preventDefault()" style="color:var(--primary);font-weight:700">oben direkt eine Firma manuell an</a>.
          </p>
        <?php elseif ($mode === 'participants'): ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" style="width:42px;height:42px;color:var(--slate-300);margin:0 auto 10px;display:block"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          <b style="color:var(--slate-700);display:block;margin-bottom:4px;font-size:1rem">Noch keine Teilnehmer-Konten</b>
          <p style="margin:0 auto;color:var(--slate-500);max-width:42ch;line-height:1.55">
            Teilnehmer können sich selbst registrieren über <a href="register.php" target="_blank" style="color:var(--primary);font-weight:700">/register.php</a> — oder Sie legen <a href="#" onclick="document.querySelector('details').open=true;event.preventDefault()" style="color:var(--primary);font-weight:700">oben direkt einen Teilnehmer manuell an</a>.
          </p>
        <?php elseif ($mode === 'admins'): ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" style="width:42px;height:42px;color:var(--slate-300);margin:0 auto 10px;display:block"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
          <b style="color:var(--slate-700);display:block;margin-bottom:4px;font-size:1rem">Keine weiteren Admin-Konten</b>
          <p style="margin:0 auto;color:var(--slate-500);max-width:46ch;line-height:1.55">
            Sie sind aktuell der einzige Admin. Legen Sie <a href="#" onclick="document.querySelector('details').open=true;event.preventDefault()" style="color:var(--accent-600);font-weight:700">oben einen weiteren Admin manuell an</a> oder befördern Sie eine/n vorhandene/n <a href="?role=participant" style="color:var(--primary);font-weight:700">Teilnehmer</a> bzw. <a href="?role=company" style="color:var(--primary);font-weight:700">Firma</a> über die Detail-Seite zum Admin.
          </p>
        <?php else: ?>
          <b style="color:var(--slate-700);display:block;margin-bottom:4px;font-size:1rem">Noch keine Kunden im System</b>
          <p style="margin:0;color:var(--slate-500)">Sobald sich jemand über <a href="register.php" target="_blank" style="color:var(--primary);font-weight:700">/register.php</a> registriert, erscheint er hier.</p>
        <?php endif; ?>
      </div>
    <?php else: ?>
    <div style="overflow-x:auto"><table class="a-table">
      <thead><tr><th>Kunde</th><th>Rolle</th><th>Aktivität</th><th>Letzter Login</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($users as $u):
          $isCompany = $u['user_type'] === 'company';
          $isAdmin   = $u['user_type'] === 'admin';
          $name = $isCompany ? ($u['company_name'] ?: $u['email']) : trim(($u['firstname'] ?? '') . ' ' . ($u['lastname'] ?? ''));
          if (!$name) $name = $u['email'];
          $init = strtoupper(mb_substr($name, 0, 2));
          $rolePill = $isAdmin ? ['p-acc','Admin'] : ($isCompany ? ['p-info','Firma'] : ['p-neut','Teilnehmer']);
          $avClass = $isAdmin ? 'av-a' : ($isCompany ? 'av-c' : 'av-p');
          $isMe = (int)$u['id'] === (int)$currentUser['id'];
          $link = 'admin-user.php?id=' . (int)$u['id'];
        ?>
        <tr class="clickable" onclick="window.location='<?= e($link) ?>'">
          <td>
            <div class="a-name">
              <span class="av <?= $avClass ?>"><?= e($init) ?></span>
              <div>
                <b><?= e($name) ?><?= $isMe ? ' <span class="pill p-info" style="margin-left:6px">Sie</span>' : '' ?></b>
                <small><?= e($u['email']) ?><?php if ($isCompany && $u['contact_person']): ?> · <?= e($u['contact_person']) ?><?php endif; ?></small>
              </div>
            </div>
          </td>
          <td><span class="pill <?= $rolePill[0] ?>"><?= $rolePill[1] ?></span></td>
          <td class="cell-stats" style="font-size:.82rem">
            <?php if (!$isAdmin): ?>
              <?php if ((int)$u['enr_active'] > 0): ?>
                <span class="stat-mini s-info" title="Aktive Module">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/></svg>
                  <?= (int)$u['enr_active'] ?> Modul<?= (int)$u['enr_active'] === 1 ? '' : 'e' ?>
                </span>
              <?php endif; ?>
              <?php if ((int)$u['events_up'] > 0): ?>
                <span class="stat-mini s-acc" title="Kommende Termine">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                  <?= (int)$u['events_up'] ?> Termin<?= (int)$u['events_up'] === 1 ? '' : 'e' ?>
                </span>
              <?php endif; ?>
              <?php if ((int)$u['certs_issued'] > 0): ?>
                <span class="stat-mini s-ok" title="Zertifikate">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
                  <?= (int)$u['certs_issued'] ?> Zert.
                </span>
              <?php endif; ?>
              <?php if ($isCompany): ?>
                <?php if ((int)$u['employees_count'] > 0): ?>
                  <span class="stat-mini" title="Mitarbeitende">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                    <?= (int)$u['employees_count'] ?> MA
                  </span>
                <?php endif; ?>
                <?php if ((int)$u['bookings_active'] > 0): ?>
                  <span class="stat-mini s-acc"><?= (int)$u['bookings_active'] ?> Buchung<?= (int)$u['bookings_active'] === 1 ? '' : 'en' ?></span>
                <?php endif; ?>
              <?php endif; ?>
              <?php if ((int)$u['enr_active'] === 0 && (int)$u['events_up'] === 0 && (int)$u['certs_issued'] === 0 && (int)($u['bookings_active'] ?? 0) === 0 && (int)($u['employees_count'] ?? 0) === 0): ?>
                <span style="color:var(--slate-400);font-size:.78rem">— keine Aktivität —</span>
              <?php endif; ?>
            <?php else: ?>
              <span style="color:var(--slate-400)">—</span>
            <?php endif; ?>
          </td>
          <td style="font-size:.82rem;color:var(--slate-600)"><?= $u['last_login_at'] ? e(fmtDate(substr((string)$u['last_login_at'],0,10))) : '<span style="color:var(--slate-400)">nie</span>' ?></td>
          <td><span class="pill <?= $u['is_active'] ? 'p-ok' : 'p-bad' ?>"><?= $u['is_active'] ? 'aktiv' : 'deaktiviert' ?></span></td>
          <td class="cell-action" onclick="event.stopPropagation()">
            <a class="open-btn" href="<?= e($link) ?>">
              Verwalten
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
            </a>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</section>

<?php if ($mode === 'all'): /* Uploads-Sektion nur in Übersicht */ ?>
<!-- ============== Letzte Uploads (kompakt) ============== -->
<section class="panel" id="sec-uploads">
  <header class="panel-head">
    <h2>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M17 8l-5-5-5 5M12 3v12"/></svg>
      Letzte Uploads
    </h2>
    <span class="head-meta">letzte 10</span>
  </header>
  <div class="panel-body">
    <?php if (empty($uploadedFiles)): ?>
      <div class="empty-soft">Noch keine PDF-Uploads.</div>
    <?php else: ?>
    <div class="upload-list">
      <?php foreach ($uploadedFiles as $u):
        $isCert = $u['source'] === 'cert';
      ?>
      <div class="upload-row">
        <span class="u-tag <?= $isCert ? 'u-cert' : 'u-mat' ?>"><?= $isCert ? 'Zertifikat' : 'Material' ?></span>
        <div class="u-title">
          <?= e($u['title']) ?>
          <small>
            <?= $u['context'] ? 'Modul ' . e($u['context']) : 'allgemein' ?>
            <?= $u['user_email'] ? ' · ' . e($u['user_email']) : '' ?>
            · <?= e(fmtDate(substr((string)$u['created_at'],0,10))) ?>
          </small>
        </div>
        <a href="<?= e($u['file_path']) ?>" target="_blank" rel="noopener">PDF öffnen →</a>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; /* end mode==='all' for Uploads */ ?>

<?php dash_help_close(true); ?>
