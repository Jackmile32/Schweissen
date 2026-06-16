<?php
// =====================================================================
// dashboard-unternehmen.php — Firmen-Dashboard (read-only, DB-driven)
// Zentrale Übersicht für Firmenkonten:
//  · KPIs (aktive Schulungen, in Qualifizierung, gültige Zertifikate, offene Rechnungen)
//  · Modul-Verteilung (was lernt meine Belegschaft gerade?)
//  · Mitarbeitende in Qualifizierung (Tabelle)
//  · Aktive Schulungen (Buchungen)
//  · Zertifikate-Übersicht (TÜV-Compliance)
//  · Letzte Rechnungen
//  · Häufige Aktionen
// Mutationen (Mitarbeiter anlegen, Buchungen anfragen, Rechnungen erzeugen)
// passieren auf separaten Seiten (employees.php, booking.php, später admin/*.php).
// =====================================================================
$REQUIRED_USER_TYPE = 'company';
require __DIR__ . '/auth_check.php';
require __DIR__ . '/_helpers.php';

$uid = (int)$currentUser['id'];

// ---------- Module-Lookup ----------
$moduleNames = [];
$moduleIso   = [];
$moduleSort  = [];
foreach ($pdo->query('SELECT id, name_de, iso_code, sort_order FROM modules ORDER BY sort_order') as $m) {
    $moduleNames[$m['id']] = $m['name_de'];
    $moduleIso[$m['id']]   = $m['iso_code'];
    $moduleSort[$m['id']]  = (int)$m['sort_order'];
}

// ---------- Mitarbeitende inkl. aktiver Modul-Belegung ----------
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
$stmt->execute([$uid]);
$employees = $stmt->fetchAll();

// ---------- Modul-Verteilung (aktive Belegung pro Modul) ----------
$stmt = $pdo->prepare(
    "SELECT en.module_id, COUNT(*) AS cnt
       FROM employee_enrollments en
       JOIN employees e ON e.id = en.employee_id
      WHERE e.company_user_id = ? AND en.status IN ('active','exam')
      GROUP BY en.module_id"
);
$stmt->execute([$uid]);
$modDistRaw = [];
foreach ($stmt as $row) {
    $modDistRaw[$row['module_id']] = (int)$row['cnt'];
}
$modDistMax = $modDistRaw ? max($modDistRaw) : 0;
// Liste in Sortierreihenfolge der Module
$modDist = [];
foreach ($moduleNames as $mid => $mname) {
    if (!empty($modDistRaw[$mid])) {
        $modDist[$mid] = $modDistRaw[$mid];
    }
}

// ---------- Aktive Bookings ----------
$stmt = $pdo->prepare(
    "SELECT b.*,
            m.name_de AS module_name,
            (SELECT ROUND(AVG(en.progress_percent)) FROM employee_enrollments en
              JOIN employees emp ON emp.id = en.employee_id
              WHERE emp.company_user_id = ? AND en.module_id = b.module_id
                AND en.status IN ('active','exam')
            ) AS avg_progress
       FROM bookings b
       JOIN modules m ON m.id = b.module_id
      WHERE b.company_user_id = ?
        AND b.status IN ('running','confirmed','requested')
      ORDER BY (b.status='running') DESC, b.start_date ASC"
);
$stmt->execute([$uid, $uid]);
$activeBookings = $stmt->fetchAll();

// ---------- Zertifikate (alle Mitarbeiter dieser Firma) ----------
$stmt = $pdo->prepare(
    "SELECT ec.*, e.firstname, e.lastname
       FROM employee_certificates ec
       JOIN employees e ON e.id = ec.employee_id
      WHERE e.company_user_id = ?
      ORDER BY ec.valid_until IS NULL, ec.valid_until ASC"
);
$stmt->execute([$uid]);
$companyCerts = $stmt->fetchAll();

// Cert-Statistiken (live aus valid_until berechnen)
$certValid = 0;
$certExpiring = 0;
$certExpired = 0;
foreach ($companyCerts as &$c) {
    $c['_status_calc'] = $c['status'] === 'valid' ? calcCertStatus($c['valid_until']) : $c['status'];
    if ($c['_status_calc'] === 'valid')         $certValid++;
    elseif ($c['_status_calc'] === 'expiring')  $certExpiring++;
    elseif ($c['_status_calc'] === 'expired')   $certExpired++;
}
unset($c);

// Liste der ablaufenden Zerts für Hinweis-Banner
$expiringList = array_values(array_filter($companyCerts, fn($c) => $c['_status_calc'] === 'expiring'));

// ---------- Rechnungen ----------
$stmt = $pdo->prepare('SELECT * FROM invoices WHERE company_user_id = ? ORDER BY issue_date DESC LIMIT 6');
$stmt->execute([$uid]);
$invoices = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount_eur),0) AS sum_open FROM invoices WHERE company_user_id = ? AND status IN ('open','overdue')");
$stmt->execute([$uid]);
$sumOpen = (float)($stmt->fetch()['sum_open'] ?? 0);

$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount_eur),0) AS sum_year FROM invoices WHERE company_user_id = ? AND YEAR(issue_date) = ?");
$stmt->execute([$uid, (int)date('Y')]);
$sumYear = (float)($stmt->fetch()['sum_year'] ?? 0);

// ---------- KPI-Berechnungen ----------
$employeesCount     = count($employees);
$employeesInQual    = 0;
foreach ($employees as $e) {
    if (in_array($e['active_mod_status'], ['active','exam'], true)) $employeesInQual++;
}
$activeBookingsRun  = count(array_filter($activeBookings, fn($b) => $b['status'] === 'running'));
$bookingsPlanned    = count(array_filter($activeBookings, fn($b) => in_array($b['status'], ['confirmed','requested'], true)));
$certsActive        = $certValid + $certExpiring; // gültige zählen incl. "läuft bald ab"

// Compliance-Quote: wieviel % der Mitarbeitenden haben min. 1 gültiges TÜV-Zertifikat?
$empWithValidCert = 0;
foreach ($employees as $e) {
    foreach ($companyCerts as $c) {
        if ((int)$c['employee_id'] === (int)$e['id']
            && $c['cert_type'] === 'tuv'
            && in_array($c['_status_calc'], ['valid','expiring'], true)) {
            $empWithValidCert++;
            break;
        }
    }
}
$compliancePct = $employeesCount > 0 ? (int)round($empWithValidCert * 100 / $employeesCount) : 0;

$showSeededMsg = !empty($_GET['seeded']);

require __DIR__ . '/_dashboard_shell.php';
dash_head('Firmen-Dashboard');
?>
<style>
    /* Seiten-spezifisches CSS für dashboard-unternehmen.php
       (Topbar, Sidebar, Notice & Empty werden vom Shell bereitgestellt) */

    /* Greeting */
    .greet{background:linear-gradient(135deg, var(--primary) 0%, var(--primary-800) 100%);color:#fff;border-radius:var(--r);padding:28px 32px;display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap;box-shadow:var(--shadow-2);position:relative;overflow:hidden}
    .greet::before{content:"";position:absolute;top:-40px;right:-40px;width:240px;height:240px;background:radial-gradient(ellipse, rgba(217,119,6,.35) 0%, transparent 65%);pointer-events:none}
    .greet .g-text{position:relative;z-index:1;max-width:60ch}
    .greet h1{margin:0 0 6px;font-size:clamp(1.3rem,1vw + .9rem,1.7rem);font-weight:700;letter-spacing:-.01em;line-height:1.2;color:#fff}
    .greet p{margin:0;color:rgba(255,255,255,.85);font-size:.92rem;line-height:1.5}
    .greet p a{color:#fff;text-decoration:underline;font-weight:600}
    .greet .g-cta{position:relative;z-index:1;display:inline-flex;align-items:center;gap:7px;padding:10px 16px;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.3);color:#fff;border-radius:var(--r-sm);font-size:.85rem;font-weight:600;text-decoration:none;backdrop-filter:blur(8px);transition:background .15s var(--ease)}
    .greet .g-cta:hover{background:rgba(255,255,255,.25);color:#fff}
    .greet .g-cta svg{width:14px;height:14px}

    /* KPIs */
    .kpi-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px}
    @media (max-width:1080px){.kpi-grid{grid-template-columns:repeat(2,1fr)}}
    .kpi{background:#fff;border:1px solid var(--rule);border-radius:var(--r);padding:18px 20px;display:flex;flex-direction:column;gap:6px;transition:transform .15s var(--ease),box-shadow .15s var(--ease)}
    .kpi:hover{transform:translateY(-1px);box-shadow:var(--shadow-2)}
    .kpi .k-top{display:flex;align-items:center;gap:9px;color:var(--slate-500);font-size:.7rem;letter-spacing:.08em;text-transform:uppercase;font-weight:700}
    .kpi .k-top svg{width:14px;height:14px}
    .kpi .k-val{font-size:1.6rem;font-weight:700;color:var(--slate-900);letter-spacing:-.015em;line-height:1.15;margin-top:2px}
    .kpi .k-sub{font-size:.78rem;color:var(--slate-500);line-height:1.4}
    .kpi.k-acc .k-val{color:var(--primary)}
    .kpi.k-warn .k-val{color:var(--warn)}
    .kpi.k-ok   .k-val{color:var(--success)}

    /* Section card */
    .card{background:#fff;border:1px solid var(--rule);border-radius:var(--r);box-shadow:var(--shadow-1);overflow:hidden}
    .card-head{padding:18px 22px;border-bottom:1px solid var(--rule);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
    .card-head h2{margin:0;font-size:1.02rem;font-weight:700;color:var(--slate-900);letter-spacing:-.005em}
    .card-head .head-meta{font-size:.78rem;color:var(--slate-500)}
    .card-head .head-meta a{font-weight:600;text-decoration:none}
    .card-body{padding:18px 22px 22px}
    .card-body.tight{padding:0;overflow-x:auto;-webkit-overflow-scrolling:touch}

    /* Modul-Verteilung (Bars) */
    .dist-list{display:flex;flex-direction:column;gap:14px}
    .dist-row{display:grid;grid-template-columns:80px 1fr 32px;gap:14px;align-items:center}
    .dist-row .d-tag{display:inline-grid;place-items:center;height:30px;background:var(--primary-50);color:var(--primary);border-radius:var(--r-xs);font-size:.78rem;font-weight:700;letter-spacing:.04em}
    .dist-row .d-name{display:flex;flex-direction:column;min-width:0;gap:5px}
    .dist-row .d-name b{font-size:.88rem;color:var(--slate-900);font-weight:700;line-height:1.25}
    .dist-row .d-name small{font-size:.72rem;color:var(--slate-500);letter-spacing:.02em}
    .dist-row .d-bar{height:8px;background:var(--slate-100);border-radius:99px;overflow:hidden}
    .dist-row .d-bar > i{display:block;height:100%;background:linear-gradient(90deg,var(--primary) 0%, #2563eb 100%);border-radius:99px;transition:width .35s var(--ease)}
    .dist-row .d-cnt{font-size:.92rem;font-weight:700;color:var(--slate-900);text-align:right}

    /* Mitarbeiter-Tabelle */
    .emp-table, .cert-table{width:100%;border-collapse:collapse;font-size:.88rem;min-width:600px}
    .emp-table thead th, .cert-table thead th{text-align:left;padding:13px 22px;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--slate-500);background:var(--slate-50);border-bottom:1px solid var(--rule);white-space:nowrap}
    .emp-table tbody td, .cert-table tbody td{padding:14px 22px;border-bottom:1px solid var(--rule);vertical-align:middle;color:var(--slate-700)}
    .emp-table tbody tr:last-child td, .cert-table tbody tr:last-child td{border-bottom:0}
    .emp-table tbody tr:hover, .cert-table tbody tr:hover{background:var(--slate-50)}
    .emp-name{display:flex;align-items:center;gap:11px;min-width:0}
    .emp-avatar{display:inline-grid;place-items:center;width:34px;height:34px;border-radius:50%;background:var(--slate-100);color:var(--slate-700);font-weight:700;font-size:.76rem;letter-spacing:-.02em;flex:none}
    .emp-name > div{min-width:0;flex:1}
    .emp-name b{color:var(--slate-900);font-size:.9rem;font-weight:700;display:block;line-height:1.25;word-break:break-word}
    .emp-name small{color:var(--slate-500);font-size:.78rem;display:block;line-height:1.35;word-break:break-word}
    .emp-mod{font-weight:600;color:var(--slate-800);font-size:.85rem;word-break:break-word}
    .emp-bar{position:relative;height:6px;width:100px;min-width:60px;max-width:100px;background:var(--slate-100);border-radius:99px;overflow:hidden;flex:1}
    .emp-bar > i{display:block;height:100%;background:var(--primary);border-radius:99px;transition:width .35s var(--ease)}
    .emp-pct{font-size:.78rem;font-weight:700;color:var(--slate-700);margin-left:8px;white-space:nowrap}
    .emp-status{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:99px;font-size:.72rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;white-space:nowrap}
    .s-active{background:var(--primary-50);color:var(--primary)}
    .s-exam{background:var(--accent-50);color:var(--accent-600)}
    .s-done{background:var(--success-50);color:var(--success)}
    .s-pause{background:var(--slate-100);color:var(--slate-600)}

    /* Cert-Tabelle Pills */
    .cert-pill{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:99px;font-size:.72rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;white-space:nowrap}
    .cp-valid{background:var(--success-50);color:var(--success)}
    .cp-soon{background:var(--warn-50);color:var(--warn);border:1px solid var(--warn-100)}
    .cp-expired{background:var(--danger-50);color:var(--danger);border:1px solid var(--danger-100)}
    .cert-act{display:inline-flex;align-items:center;gap:5px;padding:6px 11px;background:#fff;border:1px solid var(--rule);border-radius:var(--r-sm);color:var(--slate-700);text-decoration:none;font-size:.78rem;font-weight:700;transition:border-color .15s var(--ease),color .15s var(--ease)}
    .cert-act:hover{border-color:var(--primary);color:var(--primary)}
    .cert-act svg{width:13px;height:13px}

    /* Aktive Schulungen (Card Grid) */
    .sch-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px}
    .sch-card{background:var(--slate-50);border:1px solid var(--slate-200);border-radius:var(--r-sm);padding:16px 18px;display:flex;flex-direction:column;gap:10px;transition:border-color .15s var(--ease),box-shadow .15s var(--ease)}
    .sch-card:hover{border-color:var(--primary-100);box-shadow:var(--shadow-1)}
    .sch-head{display:flex;align-items:center;justify-content:space-between;gap:8px}
    .sch-tag{display:inline-grid;place-items:center;height:24px;padding:0 9px;background:var(--primary);color:#fff;border-radius:var(--r-xs);font-size:.7rem;font-weight:700;letter-spacing:.04em}
    .sch-status{font-size:.66rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;padding:3px 8px;border-radius:99px}
    .sch-status.st-run{background:var(--success-50);color:var(--success)}
    .sch-status.st-conf{background:var(--primary-50);color:var(--primary)}
    .sch-status.st-req{background:var(--warn-50);color:var(--warn)}
    .sch-card h3{margin:0;font-size:.95rem;color:var(--slate-900);font-weight:700;letter-spacing:-.005em;line-height:1.3}
    .sch-meta{display:flex;flex-direction:column;gap:6px;font-size:.8rem;color:var(--slate-600)}
    .sch-meta span{display:inline-flex;align-items:center;gap:6px}
    .sch-meta svg{width:13px;height:13px;color:var(--slate-400);flex:none}
    .sch-progress{display:grid;grid-template-columns:auto 1fr auto;gap:9px;align-items:center;font-size:.78rem;color:var(--slate-600);margin-top:auto;padding-top:6px;border-top:1px dashed var(--slate-200)}
    .sch-progress b{color:var(--slate-900);font-size:.82rem;font-weight:700}
    .sp-bar{height:6px;background:#fff;border-radius:99px;overflow:hidden;border:1px solid var(--slate-200)}
    .sp-bar > i{display:block;height:100%;background:var(--primary);border-radius:99px;transition:width .35s var(--ease)}

    /* Rechnungen */
    .inv-list{display:flex;flex-direction:column;gap:1px;background:var(--slate-100);border-radius:var(--r-sm);overflow:hidden}
    .inv-row{display:grid;grid-template-columns:110px 1fr auto auto auto;gap:14px;align-items:center;padding:14px 16px;background:#fff;transition:background .15s var(--ease)}
    .inv-row:hover{background:var(--slate-50)}
    .inv-num{font-weight:700;color:var(--slate-900);font-size:.84rem;font-family:'JetBrains Mono','Menlo','Consolas',monospace;letter-spacing:-.02em}
    .inv-desc{display:flex;flex-direction:column;min-width:0}
    .inv-desc span{font-size:.88rem;color:var(--slate-900);font-weight:600;line-height:1.3}
    .inv-desc small{font-size:.74rem;color:var(--slate-500);margin-top:2px}
    .inv-amount{font-weight:700;color:var(--slate-900);font-size:.92rem;text-align:right;font-variant-numeric:tabular-nums}
    .inv-pill{display:inline-flex;align-items:center;padding:3px 9px;border-radius:99px;font-size:.68rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase}
    .ip-paid{background:var(--success-50);color:var(--success)}
    .ip-open{background:var(--warn-50);color:var(--warn)}
    .ip-over{background:var(--danger-50);color:var(--danger)}
    .ip-canc{background:var(--slate-100);color:var(--slate-500)}
    .inv-action{display:inline-flex;align-items:center;gap:5px;padding:6px 10px;background:#fff;border:1px solid var(--rule);border-radius:var(--r-sm);color:var(--slate-700);text-decoration:none;font-size:.74rem;font-weight:700;transition:border-color .15s var(--ease),color .15s var(--ease)}
    .inv-action:hover{border-color:var(--primary);color:var(--primary)}
    .inv-action svg{width:12px;height:12px}

    /* Quick Actions */
    .qa-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
    @media (max-width:760px){.qa-grid{grid-template-columns:1fr}}
    .qa-card{display:flex;align-items:flex-start;gap:14px;padding:18px 20px;background:#fff;border:1px solid var(--rule);border-radius:var(--r-sm);text-decoration:none;transition:border-color .15s var(--ease),box-shadow .15s var(--ease)}
    .qa-card:hover{border-color:var(--primary);box-shadow:var(--shadow-2)}
    .qa-ico{flex:none;display:grid;place-items:center;width:44px;height:44px;background:var(--primary-50);color:var(--primary);border-radius:var(--r-sm)}
    .qa-ico svg{width:22px;height:22px}
    .qa-text{display:flex;flex-direction:column;min-width:0;gap:3px}
    .qa-text b{color:var(--slate-900);font-size:.94rem;font-weight:700;line-height:1.3}
    .qa-text small{color:var(--slate-500);font-size:.78rem;line-height:1.4}

    /* Compliance card */
    .comp{display:grid;grid-template-columns:200px 1fr;gap:24px;align-items:center}
    @media (max-width:760px){.comp{grid-template-columns:1fr;text-align:center}.comp .ring-wrap{justify-self:center}}
    .ring-wrap{display:grid;place-items:center;position:relative}
    .ring{width:170px;height:170px;transform:rotate(-90deg)}
    .ring circle{fill:none;stroke-width:14;stroke-linecap:round}
    .ring .ring-bg{stroke:var(--slate-100)}
    .ring .ring-fg{stroke:var(--primary);transition:stroke-dashoffset .8s var(--ease)}
    .ring-label{position:absolute;text-align:center;display:flex;flex-direction:column;line-height:1.1}
    .ring-label b{font-size:2rem;color:var(--slate-900);font-weight:700;letter-spacing:-.02em}
    .ring-label small{font-size:.72rem;color:var(--slate-500);letter-spacing:.06em;text-transform:uppercase;font-weight:700;margin-top:2px}
    .comp-text h3{margin:0 0 8px;font-size:1.05rem;color:var(--slate-900);letter-spacing:-.005em}
    .comp-text p{margin:0 0 12px;color:var(--slate-600);font-size:.88rem;line-height:1.55;max-width:50ch}
    .comp-points{list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:7px;font-size:.85rem;color:var(--slate-700)}
    .comp-points li{display:flex;align-items:flex-start;gap:9px}
    .comp-points li svg{flex:none;width:14px;height:14px;color:var(--success);margin-top:4px}

    /* Empty state in tables */
    .table-empty{padding:32px 22px;text-align:center;color:var(--slate-500);font-size:.92rem}
    .table-empty a{color:var(--primary);font-weight:700;text-decoration:none}
    .table-empty a:hover{text-decoration:underline}

    /* Responsive Table — auf Mobile als Stack-Karten */
    @media (max-width:760px){
      .card-body.tight{overflow-x:visible}
      .emp-table, .cert-table{min-width:0;display:block}
      .emp-table thead, .cert-table thead{display:none}
      .emp-table tbody, .cert-table tbody{display:block}
      .emp-table tbody tr, .cert-table tbody tr{display:block;padding:14px 18px;border-bottom:1px solid var(--rule);background:#fff}
      .emp-table tbody tr:last-child, .cert-table tbody tr:last-child{border-bottom:0}
      .emp-table tbody td, .cert-table tbody td{display:flex;justify-content:space-between;align-items:center;gap:14px;padding:8px 0;border:0;color:var(--slate-700)}
      /* Erste Zelle (Name+Avatar) ohne Label, voll breit */
      .emp-table tbody td:first-child, .cert-table tbody td:first-child{display:block;padding-bottom:10px;border-bottom:1px dashed var(--rule);margin-bottom:6px}
      /* Pseudo-Labels über data-label="..." auf Mobile */
      .emp-table tbody td::before, .cert-table tbody td::before{
        content:attr(data-label);
        color:var(--slate-500);font-size:.7rem;font-weight:700;
        letter-spacing:.08em;text-transform:uppercase;flex:none;
      }
      .emp-table tbody td:first-child::before, .cert-table tbody td:first-child::before{display:none}
      .emp-bar{max-width:none;flex:1}
      .inv-row{grid-template-columns:1fr auto}
      .inv-num, .inv-pill, .inv-action{grid-column:1}
    }
  </style>
<?php
dash_topbar($currentUser);
dash_sidebar_open($currentUser, 'home');
?>

      <!-- Greeting -->
      <div class="greet">
        <div class="g-text">
          <h1>Willkommen zurück, <?= e($currentUser['display_name']) ?></h1>
          <p>
            <?php if ($employeesCount === 0): ?>
              Willkommen im Firmen-Portal. Erfassen Sie zunächst Ihre Mitarbeitenden, um Schulungen zu planen und Zertifikate zentral zu verwalten.
            <?php elseif ($employeesInQual > 0 && $certExpiring > 0): ?>
              <?= $employeesInQual ?> Mitarbeitende sind in Qualifizierung — <?= $certExpiring ?> Zertifikat<?= $certExpiring === 1 ? '' : 'e' ?> läuft in den nächsten 90 Tagen ab. <a href="#sec-certs">Jetzt prüfen</a>.
            <?php elseif ($employeesInQual > 0): ?>
              <?= $employeesInQual ?> von <?= $employeesCount ?> Mitarbeitenden sind aktuell in Qualifizierung. Alle Zertifikate sind im grünen Bereich.
            <?php elseif ($certExpiring > 0): ?>
              <?= $certExpiring ?> Zertifikat<?= $certExpiring === 1 ? '' : 'e' ?> läuft demnächst ab — <a href="booking.php">Re-Zertifizierung buchen</a>.
            <?php else: ?>
              <?= $employeesCount ?> Mitarbeitende erfasst, keine aktive Schulung. <a href="booking.php">Neue Schulung buchen</a>.
            <?php endif; ?>
          </p>
        </div>
        <a href="booking.php" class="g-cta">
          <span>Neue Schulung buchen</span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
        </a>
      </div>

      <?php if ($showSeededMsg): ?>
        <div class="notice n-ok" role="status">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
          <div>
            <b>Beispieldaten wurden geladen</b>
            <span>Sie sehen jetzt eine Demo-Belegschaft (7 Mitarbeitende, 3 laufende Schulungen, 5 Zertifikate, 3 Rechnungen). Über <em>Mitarbeitende verwalten</em> können Sie diese Daten jederzeit ersetzen.</span>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($employeesCount === 0): ?>
        <div class="notice n-info" role="status">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <div>
            <b>Noch keine Mitarbeitenden erfasst</b>
            <span><a href="employees.php">Mitarbeiter hinzufügen</a> · oder zum schnellen Test <a href="seed_demo.php">Beispieldaten laden</a>.</span>
          </div>
        </div>
      <?php endif; ?>

      <?php if (!empty($expiringList)): ?>
        <div class="notice n-warn" role="status">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><circle cx="12" cy="17" r="0.5" fill="currentColor"/></svg>
          <div>
            <b><?= count($expiringList) ?> Zertifikat<?= count($expiringList) === 1 ? '' : 'e' ?> läuft in den nächsten 90 Tagen ab</b>
            <span>
              <?php
                $names = array_map(fn($c) => $c['firstname'].' '.$c['lastname'].' ('.($c['norm_ref'] ?: $c['title']).')', array_slice($expiringList, 0, 3));
                echo e(implode(' · ', $names));
                if (count($expiringList) > 3) echo ' · …';
              ?>
              · Re-Zertifizierung jetzt unter <a href="booking.php" style="color:#92400e;font-weight:700">Schulung buchen</a> einleiten.
            </span>
          </div>
        </div>
      <?php endif; ?>

      <!-- ============== KPI Grid ============== -->
      <div class="kpi-grid">
        <div class="kpi k-acc">
          <span class="k-top">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <span>Aktive Schulungen</span>
          </span>
          <span class="k-val"><?= $activeBookingsRun ?></span>
          <span class="k-sub"><?= $activeBookingsRun === 0 ? ($bookingsPlanned > 0 ? $bookingsPlanned.' geplant/bestätigt' : 'Keine laufenden Buchungen') : 'laufend · '.$bookingsPlanned.' weitere geplant' ?></span>
        </div>
        <div class="kpi">
          <span class="k-top">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
            <span>In Qualifizierung</span>
          </span>
          <span class="k-val"><?= $employeesInQual ?></span>
          <span class="k-sub">von <?= $employeesCount ?> Mitarbeitenden</span>
        </div>
        <div class="kpi k-ok">
          <span class="k-top">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
            <span>Zertifikate gültig</span>
          </span>
          <span class="k-val"><?= $certsActive ?></span>
          <span class="k-sub"><?= $certExpiring > 0 ? $certExpiring.' davon laufen bald ab' : 'TÜV-Schweißerprüfungen aktiv' ?></span>
        </div>
        <div class="kpi <?= $sumOpen > 0 ? 'k-warn' : '' ?>">
          <span class="k-top">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>
            <span>Offene Rechnungen</span>
          </span>
          <span class="k-val"><?= e(fmtEur($sumOpen)) ?></span>
          <span class="k-sub"><?= $sumOpen > 0 ? 'noch zu begleichen' : 'Alles bezahlt · '.fmtEur($sumYear).' '.date('Y') ?></span>
        </div>
      </div>

      <!-- ============== Compliance + Modul-Verteilung (2 cols) ============== -->
      <section class="card" aria-labelledby="comp-h">
        <header class="card-head">
          <h2 id="comp-h">Compliance · TÜV-Schweißerprüfung</h2>
          <span class="head-meta"><?= $empWithValidCert ?>/<?= $employeesCount ?> Mitarbeitende abgesichert</span>
        </header>
        <div class="card-body">
          <div class="comp">
            <?php
              $r = 70;
              $c = 2 * M_PI * $r;
              $off = $c * (1 - $compliancePct / 100);
            ?>
            <div class="ring-wrap">
              <svg class="ring" viewBox="0 0 170 170" aria-hidden="true">
                <circle class="ring-bg" cx="85" cy="85" r="<?= $r ?>"></circle>
                <circle class="ring-fg" cx="85" cy="85" r="<?= $r ?>" stroke-dasharray="<?= $c ?>" stroke-dashoffset="<?= $off ?>"></circle>
              </svg>
              <div class="ring-label">
                <b><?= $compliancePct ?>%</b>
                <small>Abdeckung</small>
              </div>
            </div>
            <div class="comp-text">
              <h3><?= $compliancePct === 100 ? 'Sehr gut — Ihre Belegschaft ist vollständig abgesichert' : ($compliancePct >= 70 ? 'Gute Quote — Lücken in einzelnen Bereichen' : ($compliancePct >= 30 ? 'Ausbaufähig — viele Mitarbeitende ohne gültigen TÜV-Nachweis' : 'Handlungsbedarf — Schweißerprüfungen jetzt planen')) ?></h3>
              <p>
                <?= $empWithValidCert ?> von <?= $employeesCount ?> Mitarbeitenden haben aktuell mindestens eine gültige TÜV-Schweißerprüfung
                (EN ISO 9606). <?= $certExpiring > 0 ? 'Davon laufen '.$certExpiring.' in den nächsten 90 Tagen ab und sollten neu geprüft werden.' : 'Alle aktiven Prüfungen sind aktuell gültig.' ?>
              </p>
              <ul class="comp-points">
                <li>
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                  <span>Re-Zertifizierung bequem über <a href="booking.php">Schulung buchen</a> beantragen — wir kümmern uns um Termin und Prüfer.</span>
                </li>
                <li>
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                  <span>Alle Zertifikate stehen in <a href="#sec-certs">Zertifikate-Übersicht</a> als PDF zum Download bereit.</span>
                </li>
              </ul>
            </div>
          </div>
        </div>
      </section>

      <!-- ============== Modul-Verteilung ============== -->
      <?php if (!empty($modDist)): ?>
      <section class="card" aria-labelledby="dist-h">
        <header class="card-head">
          <h2 id="dist-h">Modul-Verteilung · aktive Qualifizierungen</h2>
          <span class="head-meta"><?= array_sum($modDist) ?> aktive Belegungen</span>
        </header>
        <div class="card-body">
          <div class="dist-list">
            <?php foreach ($modDist as $mid => $cnt):
              $width = $modDistMax > 0 ? (int)round($cnt * 100 / $modDistMax) : 0;
              $isoLabel = $moduleIso[$mid] ?? '';
            ?>
            <div class="dist-row">
              <span class="d-tag"><?= e($mid) ?></span>
              <div>
                <div class="d-name">
                  <b><?= e($moduleNames[$mid] ?? $mid) ?></b>
                  <?php if ($isoLabel): ?><small><?= e($isoLabel) ?></small><?php endif; ?>
                </div>
                <div class="d-bar" style="margin-top:6px"><i style="width:<?= $width ?>%"></i></div>
              </div>
              <span class="d-cnt"><?= $cnt ?></span>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </section>
      <?php endif; ?>

      <!-- ============== Mitarbeitende in Qualifizierung ============== -->
      <section class="card" id="sec-employees" aria-labelledby="emp-h">
        <header class="card-head">
          <h2 id="emp-h">Mitarbeitende in Qualifizierung</h2>
          <span class="head-meta">
            <?= $employeesCount ?> Personen · <?= $employeesInQual ?> in aktiver Schulung
            · <a href="employees.php">Verwalten →</a>
          </span>
        </header>
        <div class="card-body tight">
          <?php if (empty($employees)): ?>
            <div class="table-empty">
              Noch keine Mitarbeitenden erfasst.
              <a href="employees.php">Jetzt hinzufügen</a> oder <a href="seed_demo.php">Beispieldaten laden</a>.
            </div>
          <?php else: ?>
          <table class="emp-table" role="table">
            <thead>
              <tr>
                <th>Mitarbeitende/r</th>
                <th>Aktuelles Modul</th>
                <th>Fortschritt</th>
                <th>Voraus. Abschluss</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($employees as $emp):
                $modId   = $emp['active_mod_id'];
                $modName = $modId ? ($moduleNames[$modId] ?? $modId) : '';
                $st      = $emp['active_mod_status'];
                $stMap   = [
                  'active'    => ['s-active','in Schulung'],
                  'exam'      => ['s-exam',  'Prüfung steht an'],
                  'completed' => ['s-done',  'abgeschlossen'],
                  'planned'   => ['s-pause', 'geplant'],
                  null        => ['s-pause', 'ohne Modul'],
                ];
                $sc  = $stMap[$st] ?? ['s-pause','—'];
                $pct = $st === 'completed' ? 100 : (int)($emp['active_mod_pct'] ?? 0);
              ?>
              <tr>
                <td>
                  <div class="emp-name">
                    <span class="emp-avatar"><?= e(initials($emp['firstname'], $emp['lastname'])) ?></span>
                    <div>
                      <b><?= e($emp['firstname'].' '.$emp['lastname']) ?></b>
                      <small><?= e($emp['role'] ?? '—') ?></small>
                    </div>
                  </div>
                </td>
                <td class="emp-mod" data-label="Modul"><?= $modId ? e($modId.($modName ? ' · '.preg_replace('/\s*\(.*?\)/','',$modName) : '')) : '—' ?></td>
                <td data-label="Fortschritt">
                  <?php if ($modId): ?>
                    <div style="display:flex;align-items:center;flex:1;min-width:0">
                      <div class="emp-bar"><i style="width:<?= $pct ?>%"></i></div>
                      <span class="emp-pct"><?= $pct ?>%</span>
                    </div>
                  <?php else: ?>—<?php endif; ?>
                </td>
                <td data-label="Abschluss" style="font-size:.84rem;color:var(--slate-700)"><?= $emp['active_mod_end'] ? e(fmtDate($emp['active_mod_end'])) : '—' ?></td>
                <td data-label="Status"><span class="emp-status <?= $sc[0] ?>"><?= e($sc[1]) ?></span></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>
      </section>

      <!-- ============== Aktive Schulungen (Bookings) ============== -->
      <section class="card" id="sec-trainings" aria-labelledby="sch-h">
        <header class="card-head">
          <h2 id="sch-h">Aktive Schulungen & Buchungen</h2>
          <span class="head-meta">
            <?= count($activeBookings) ?> Buchungen
            · <a href="booking.php">Neue buchen →</a>
          </span>
        </header>
        <div class="card-body">
          <?php if (empty($activeBookings)): ?>
            <p style="margin:8px 0;color:var(--slate-500);font-size:.92rem">
              Keine aktiven Schulungen. <a href="booking.php" style="color:var(--primary);font-weight:700">Jetzt buchen</a>
              oder zum Testen <a href="seed_demo.php" style="color:var(--primary);font-weight:700">Beispieldaten laden</a>.
            </p>
          <?php else: ?>
          <div class="sch-grid">
            <?php foreach ($activeBookings as $b):
              $bPct = (int)($b['avg_progress'] ?? 0);
              $stMap = ['running'=>['st-run','läuft'],'confirmed'=>['st-conf','bestätigt'],'requested'=>['st-req','angefragt']];
              $sc = $stMap[$b['status']] ?? ['st-req',$b['status']];
            ?>
            <div class="sch-card">
              <div class="sch-head">
                <span class="sch-tag"><?= e($b['module_id']) ?></span>
                <span class="sch-status <?= $sc[0] ?>"><?= e($sc[1]) ?></span>
              </div>
              <h3><?= e($b['module_name']) ?></h3>
              <div class="sch-meta">
                <span>
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                  <span><?= (int)$b['participant_count'] ?> Teilnehmer<?= (int)$b['participant_count'] === 1 ? '' : ':innen' ?></span>
                </span>
                <span>
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                  <span><?= e(fmtDate($b['start_date'])) ?><?= $b['end_date'] ? ' – '.e(fmtDate($b['end_date'])) : '' ?></span>
                </span>
                <?php if (!empty($b['notes'])): ?>
                <span>
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
                  <span><?= e($b['notes']) ?></span>
                </span>
                <?php endif; ?>
              </div>
              <?php if ($b['status'] === 'running'): ?>
              <div class="sch-progress">
                <span>Fortschritt</span>
                <div class="sp-bar"><i style="width:<?= $bPct ?>%"></i></div>
                <b><?= $bPct ?>%</b>
              </div>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </section>

      <!-- ============== Zertifikate-Übersicht ============== -->
      <section class="card" id="sec-certs" aria-labelledby="cert-h">
        <header class="card-head">
          <h2 id="cert-h">Zertifikate-Übersicht</h2>
          <span class="head-meta">
            <?= $certValid ?> gültig · <?= $certExpiring ?> ablaufend · <?= $certExpired ?> abgelaufen
          </span>
        </header>
        <div class="card-body tight">
          <?php if (empty($companyCerts)): ?>
            <div class="table-empty">
              Noch keine Zertifikate hinterlegt. Nach Abschluss von TÜV-Prüfungen werden sie hier automatisch angezeigt.
            </div>
          <?php else: ?>
          <table class="cert-table">
            <thead>
              <tr>
                <th>Mitarbeitende/r</th>
                <th>Zertifikat / Norm</th>
                <th>Ausgestellt</th>
                <th>Gültig bis</th>
                <th>Status</th>
                <th>PDF</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($companyCerts as $c):
                $cs = $c['_status_calc'];
                $pillMap = [
                  'valid'    => ['cp-valid',   'gültig'],
                  'expiring' => ['cp-soon',    'läuft bald ab'],
                  'expired'  => ['cp-expired', 'abgelaufen'],
                ];
                $pp = $pillMap[$cs] ?? ['cp-valid','gültig'];
                if ($cs === 'expiring' && $c['valid_until']) {
                  $days = daysUntil($c['valid_until']);
                  if ($days !== null) $pp[1] = "läuft in $days T ab";
                }
              ?>
              <tr>
                <td>
                  <div class="emp-name">
                    <span class="emp-avatar"><?= e(initials($c['firstname'], $c['lastname'])) ?></span>
                    <div><b><?= e($c['firstname'].' '.$c['lastname']) ?></b></div>
                  </div>
                </td>
                <td data-label="Zertifikat">
                  <b style="display:block;color:var(--slate-900);font-size:.88rem;font-weight:700"><?= e($c['title']) ?></b>
                  <small style="display:block;color:var(--slate-500);font-size:.76rem;margin-top:2px"><?= e($c['norm_ref'] ?: '—') ?></small>
                </td>
                <td data-label="Ausgestellt"><?= $c['issued_date'] ? e(fmtDate($c['issued_date'])) : '<span style="color:var(--slate-400)">—</span>' ?></td>
                <td data-label="Gültig bis"><?= $c['valid_until'] ? e(fmtDate($c['valid_until'])) : '<span style="color:var(--slate-500)">unbegrenzt</span>' ?></td>
                <td data-label="Status"><span class="cert-pill <?= $pp[0] ?>"><?= e($pp[1]) ?></span></td>
                <td data-label="PDF">
                  <?php if ($c['file_path']): ?>
                    <a class="cert-act" href="<?= e($c['file_path']) ?>" download>
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
                      <span>PDF</span>
                    </a>
                  <?php else: ?>
                    <span style="color:var(--slate-400);font-size:.8rem">—</span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>
      </section>

      <!-- ============== Letzte Rechnungen ============== -->
      <section class="card" id="sec-invoices" aria-labelledby="inv-h">
        <header class="card-head">
          <h2 id="inv-h">Letzte Rechnungen</h2>
          <span class="head-meta">
            <?= count($invoices) ?> angezeigt
            <?php if ($sumYear > 0): ?> · Jahresvolumen <?= e(fmtEur($sumYear)) ?><?php endif; ?>
          </span>
        </header>
        <div class="card-body">
          <?php if (empty($invoices)): ?>
            <p style="margin:8px 0;color:var(--slate-500);font-size:.92rem">Noch keine Rechnungen vorhanden.</p>
          <?php else: ?>
          <div class="inv-list">
            <?php foreach ($invoices as $i):
              $issued = fmtDate($i['issue_date']);
              $sub = 'Rechnungsdatum ' . $issued;
              if ($i['status'] === 'paid' && $i['paid_date']) {
                  $sub .= ' · Bezahlt ' . fmtDate($i['paid_date']);
              } elseif ($i['due_date']) {
                  $sub .= ' · Fällig ' . fmtDate($i['due_date']);
              }
              $pillMap = [
                'paid'      => ['ip-paid','bezahlt'],
                'open'      => ['ip-open','offen'],
                'overdue'   => ['ip-over','überfällig'],
                'cancelled' => ['ip-canc','storniert'],
              ];
              $ip = $pillMap[$i['status']] ?? ['ip-open',$i['status']];
            ?>
            <div class="inv-row">
              <span class="inv-num"><?= e($i['invoice_number']) ?></span>
              <div class="inv-desc">
                <span><?= e($i['description']) ?></span>
                <small><?= e($sub) ?></small>
              </div>
              <span class="inv-amount"><?= e(fmtEur((float)$i['amount_eur'])) ?></span>
              <span class="inv-pill <?= $ip[0] ?>"><?= e($ip[1]) ?></span>
              <?php if ($i['file_path']): ?>
                <a class="inv-action" href="<?= e($i['file_path']) ?>" download>
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
                  <span>PDF</span>
                </a>
              <?php else: ?>
                <span style="color:var(--slate-400);font-size:.78rem">—</span>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </section>

      <!-- ============== Häufige Aktionen ============== -->
      <section class="card" aria-labelledby="qa-h">
        <header class="card-head">
          <h2 id="qa-h">Häufige Aktionen</h2>
        </header>
        <div class="card-body">
          <div class="qa-grid">
            <a class="qa-card" href="employees.php">
              <span class="qa-ico">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
              </span>
              <div class="qa-text">
                <b>Mitarbeiter verwalten</b>
                <small>Profile anlegen, Rollen ändern, Schulungen zuweisen</small>
              </div>
            </a>
            <a class="qa-card" href="booking.php">
              <span class="qa-ico">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="12" y1="14" x2="12" y2="18"/><line x1="10" y1="16" x2="14" y2="16"/></svg>
              </span>
              <div class="qa-text">
                <b>Neue Schulung buchen</b>
                <small>M1–M6 · TÜV-Prüfung · Inhouse-Schulung anfragen</small>
              </div>
            </a>
            <a class="qa-card" href="upload.php">
              <span class="qa-ico">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M17 8l-5-5-5 5M12 3v12"/></svg>
              </span>
              <div class="qa-text">
                <b>Dokumente hochladen</b>
                <small>Auftragsbestätigungen, Sicherheitsnachweise, WPS</small>
              </div>
            </a>
          </div>
        </div>
      </section>

<?php dash_help_close(); ?>
