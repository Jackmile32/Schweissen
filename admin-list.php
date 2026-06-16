<?php
// =====================================================================
// admin-list.php — Globale Übersichts-Listen für Admin
//
// Aufruf: admin-list.php?type=events|materials|certs|invoices|bookings
//
// Zeigt alle Datensätze des gewählten Typs (über alle Kunden hinweg),
// mit Filter, kompakter Liste und Direkt-Link zum Kunden-Detail.
// =====================================================================
$REQUIRED_USER_TYPE = 'admin';
require __DIR__ . '/auth_check.php';
require __DIR__ . '/_helpers.php';
require __DIR__ . '/_admin_actions.php'; // POST-Handler + Flash

$csrf = csrfToken();

// ---------- Typ-Bestimmung ----------
$type = $_GET['type'] ?? 'events';
$allowedTypes = ['events','materials','certs','invoices','bookings'];
if (!in_array($type, $allowedTypes, true)) $type = 'events';

$typeConfig = [
    'events'    => ['Termine',           'admin.php#sec-events',   'Alle Termine — Theorie, Praxis &amp; Prüfungen'],
    'materials' => ['Materialien',       'admin.php#sec-materials','Alle Lernmaterial-Uploads'],
    'certs'     => ['Zertifikate',       'admin.php#sec-certs',    'Alle ausgestellten und ausstehenden Zertifikate'],
    'invoices'  => ['Rechnungen',        'admin.php#sec-invoices', 'Alle Rechnungen — offen, bezahlt und überfällig'],
    'bookings'  => ['Buchungen',         'admin.php#sec-bookings', 'Alle Schulungs-Anfragen und laufende Buchungen'],
];
[$pageTitle, $_unused, $pageLead] = $typeConfig[$type];

// ---------- Filter ----------
$filter = $_GET['filter'] ?? 'all';
$search = trim((string)($_GET['q'] ?? ''));

// ---------- Module-Lookup ----------
$moduleNames = [];
foreach ($pdo->query('SELECT id, name_de FROM modules ORDER BY sort_order') as $m) {
    $moduleNames[$m['id']] = $m['name_de'];
}

// ---------- Daten laden je Typ ----------
$rows = [];
$total = 0;
$filterOptions = [['all', 'Alle', 0]];

switch ($type) {

case 'events': {
    $where = ['1=1']; $params = [];
    if ($filter === 'upcoming') { $where[] = 'ev.event_date >= CURDATE()'; }
    elseif ($filter === 'past')  { $where[] = 'ev.event_date < CURDATE()'; }
    elseif (in_array($filter, ['theory','practice','exam'], true)) {
        $where[] = 'ev.event_type = ?'; $params[] = $filter;
    }
    if ($search !== '') {
        $where[] = '(ev.title LIKE ? OR ev.location LIKE ? OR u.firstname LIKE ? OR u.lastname LIKE ? OR u.email LIKE ?)';
        $like = '%'.$search.'%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    $sql = "SELECT ev.*, u.firstname, u.lastname, u.company_name, u.email, u.user_type
              FROM events ev
              JOIN users u ON u.id = ev.user_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY ev.event_date DESC, ev.start_time DESC LIMIT 200";
    $stmt = $pdo->prepare($sql); $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $total = (int)$pdo->query("SELECT COUNT(*) FROM events")->fetchColumn();
    $filterOptions = [
        ['all',      'Alle',       $total],
        ['upcoming', 'Kommend',    (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_date >= CURDATE()")->fetchColumn()],
        ['past',     'Vergangen',  (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_date < CURDATE()")->fetchColumn()],
        ['exam',     '★ Prüfungen',(int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_type='exam'")->fetchColumn()],
        ['theory',   'Theorie',    (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_type='theory'")->fetchColumn()],
        ['practice', 'Praxis',     (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_type='practice'")->fetchColumn()],
    ];
    break;
}

case 'materials': {
    $where = ['1=1']; $params = [];
    if (preg_match('/^M[1-6]$/', $filter)) {
        $where[] = 'm.module_id = ?'; $params[] = $filter;
    }
    if ($search !== '') {
        $where[] = '(m.title LIKE ? OR m.description LIKE ?)';
        $like = '%'.$search.'%';
        array_push($params, $like, $like);
    }
    $sql = "SELECT * FROM materials m WHERE " . implode(' AND ', $where) . " ORDER BY m.created_at DESC, m.id DESC LIMIT 200";
    $stmt = $pdo->prepare($sql); $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $total = (int)$pdo->query("SELECT COUNT(*) FROM materials")->fetchColumn();
    $filterOptions = [['all','Alle',$total]];
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM materials WHERE module_id=?");
    foreach (['M1','M2','M3','M4','M5','M6'] as $mid) {
        $cnt->execute([$mid]);
        $filterOptions[] = [$mid, $mid, (int)$cnt->fetchColumn()];
    }
    break;
}

case 'certs': {
    $where = ['1=1']; $params = [];
    if (in_array($filter, ['issued','pending','expired'], true)) {
        $where[] = 'c.status = ?'; $params[] = $filter;
    }
    if ($search !== '') {
        $where[] = '(c.title LIKE ? OR c.norm_ref LIKE ? OR u.firstname LIKE ? OR u.lastname LIKE ? OR u.email LIKE ?)';
        $like = '%'.$search.'%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    $sql = "SELECT c.*, u.firstname, u.lastname, u.email, u.user_type
              FROM certificates c
              JOIN users u ON u.id = c.user_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY (c.status='pending') DESC, c.issued_date DESC LIMIT 200";
    $stmt = $pdo->prepare($sql); $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $total = (int)$pdo->query("SELECT COUNT(*) FROM certificates")->fetchColumn();
    $filterOptions = [
        ['all',     'Alle',         $total],
        ['issued',  'Ausgestellt',  (int)$pdo->query("SELECT COUNT(*) FROM certificates WHERE status='issued'")->fetchColumn()],
        ['pending', 'Ausstehend',   (int)$pdo->query("SELECT COUNT(*) FROM certificates WHERE status='pending'")->fetchColumn()],
        ['expired', 'Abgelaufen',   (int)$pdo->query("SELECT COUNT(*) FROM certificates WHERE status='expired'")->fetchColumn()],
    ];
    break;
}

case 'invoices': {
    $where = ['1=1']; $params = [];
    if (in_array($filter, ['open','paid','overdue','cancelled'], true)) {
        if ($filter === 'overdue') {
            $where[] = "(i.status='open' AND i.due_date IS NOT NULL AND i.due_date < CURDATE())";
        } else {
            $where[] = 'i.status = ?'; $params[] = $filter;
        }
    }
    if ($search !== '') {
        $where[] = '(i.invoice_number LIKE ? OR i.description LIKE ? OR u.company_name LIKE ? OR u.email LIKE ?)';
        $like = '%'.$search.'%';
        array_push($params, $like, $like, $like, $like);
    }
    $sql = "SELECT i.*, u.company_name, u.email
              FROM invoices i
              JOIN users u ON u.id = i.company_user_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY (i.status='open') DESC, i.issue_date DESC LIMIT 200";
    $stmt = $pdo->prepare($sql); $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $total = (int)$pdo->query("SELECT COUNT(*) FROM invoices")->fetchColumn();
    $openCount = (int)$pdo->query("SELECT COUNT(*) FROM invoices WHERE status='open'")->fetchColumn();
    $paidCount = (int)$pdo->query("SELECT COUNT(*) FROM invoices WHERE status='paid'")->fetchColumn();
    $overdueCount = (int)$pdo->query("SELECT COUNT(*) FROM invoices WHERE status='open' AND due_date IS NOT NULL AND due_date < CURDATE()")->fetchColumn();
    $filterOptions = [
        ['all',     'Alle',         $total],
        ['open',    'Offen',        $openCount],
        ['overdue', 'Überfällig',   $overdueCount],
        ['paid',    'Bezahlt',      $paidCount],
    ];
    break;
}

case 'bookings': {
    $where = ['1=1']; $params = [];
    if (in_array($filter, ['requested','confirmed','running','completed','cancelled'], true)) {
        $where[] = 'b.status = ?'; $params[] = $filter;
    }
    if ($search !== '') {
        $where[] = '(m.name_de LIKE ? OR u.company_name LIKE ? OR u.firstname LIKE ? OR u.lastname LIKE ? OR u.email LIKE ?)';
        $like = '%'.$search.'%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    $sql = "SELECT b.*, m.name_de AS module_name, u.firstname, u.lastname, u.company_name, u.email, u.user_type
              FROM bookings b
              JOIN modules m ON m.id = b.module_id
              JOIN users u ON u.id = b.company_user_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY (b.status='requested') DESC, b.created_at DESC LIMIT 200";
    $stmt = $pdo->prepare($sql); $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $total = (int)$pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
    $filterOptions = [
        ['all',       'Alle',       $total],
        ['requested', 'Angefragt',  (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status='requested'")->fetchColumn()],
        ['confirmed', 'Bestätigt',  (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status='confirmed'")->fetchColumn()],
        ['running',   'Läuft',      (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status='running'")->fetchColumn()],
    ];
    break;
}
}

require __DIR__ . '/_dashboard_shell.php';
dash_head('Admin · ' . $pageTitle);
?>
<style>
  .toolbar{display:flex;align-items:center;gap:12px;flex-wrap:wrap;background:#fff;border:1px solid var(--rule);border-radius:var(--r);padding:14px 18px;box-shadow:var(--shadow-1);margin-bottom:18px}
  .toolbar .search{flex:1;min-width:240px;max-width:520px;position:relative}
  .toolbar .search svg{position:absolute;left:14px;top:50%;transform:translateY(-50%);width:16px;height:16px;color:var(--slate-400);pointer-events:none}
  .toolbar .search input{width:100%;padding:11px 14px 11px 42px;background:var(--slate-50);border:1px solid var(--slate-200);border-radius:99px;font-size:.94rem;color:var(--slate-700)}
  .toolbar .search input:focus{outline:none;border-color:var(--primary);background:#fff;box-shadow:0 0 0 3px rgba(0,56,116,.1)}
  .toolbar .filter-pills{display:flex;gap:6px;flex-wrap:wrap}
  .pill-link{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;background:#fff;border:1px solid var(--slate-200);border-radius:99px;color:var(--slate-700);text-decoration:none;font-size:.84rem;font-weight:600;transition:all .15s var(--ease)}
  .pill-link:hover{border-color:var(--primary);color:var(--primary);text-decoration:none}
  .pill-link.active{background:var(--slate-900);color:#fff;border-color:var(--slate-900)}
  .pill-link .count{background:rgba(0,0,0,.08);color:inherit;padding:1px 7px;border-radius:99px;font-size:.7rem;font-weight:700}
  .pill-link.active .count{background:rgba(255,255,255,.25);color:#fff}

  .a-table{width:100%;border-collapse:collapse;font-size:.88rem;min-width:600px}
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

  .user-link{color:var(--primary);text-decoration:none;font-weight:700}
  .user-link:hover{text-decoration:underline}

  .empty-soft{padding:42px 24px;text-align:center;color:var(--slate-500);font-size:.94rem;background:#fff;border:1px dashed var(--rule);border-radius:var(--r)}
  .file-link{display:inline-flex;align-items:center;gap:5px;color:var(--primary);font-weight:700;text-decoration:none;font-size:.84rem}
  .file-link:hover{text-decoration:underline}
  .file-mute{color:var(--slate-400);font-size:.82rem;font-style:italic}

  .btn-mini{display:inline-flex;align-items:center;gap:5px;padding:6px 10px;background:#fff;border:1px solid var(--rule);border-radius:99px;color:var(--slate-700);text-decoration:none;font-size:.74rem;font-weight:700;cursor:pointer;font-family:inherit;transition:all .15s var(--ease)}
  .btn-mini:hover{border-color:var(--primary);color:var(--primary);text-decoration:none}
  .btn-mini.b-ok{background:var(--success);color:#fff;border-color:var(--success)}
  .btn-mini.b-ok:hover{background:#166534;border-color:#166534;color:#fff}
  .btn-mini.b-bad{color:var(--danger);border-color:var(--danger-100)}
  .btn-mini.b-bad:hover{background:var(--danger);border-color:var(--danger);color:#fff}
</style>
<?php
$activeSidebar = $type; // matches the sidebar key
dash_topbar($currentUser, $pageTitle, 'Admin');
dash_sidebar_open($currentUser, $activeSidebar);
?>

<p style="margin:0 0 14px;color:var(--slate-600);font-size:.94rem"><?= $pageLead ?></p>

<?php if ($flash): ?>
  <div class="notice <?= $flashType === 'ok' ? 'n-ok' : 'n-error' ?>" role="status" style="margin-bottom:14px">
    <?php if ($flashType === 'ok'): ?>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
    <?php else: ?>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <?php endif; ?>
    <div><b><?= $flashType === 'ok' ? 'Aktion erfolgreich' : 'Fehler' ?></b><span><?= e($flash) ?></span></div>
  </div>
<?php endif; ?>

<!-- Toolbar: Suche + Filter -->
<form method="get" class="toolbar" action="admin-list.php">
  <input type="hidden" name="type" value="<?= e($type) ?>">
  <div class="search">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
    <input type="search" name="q" value="<?= e($search) ?>" placeholder="Suchen …" autocomplete="off">
  </div>
  <div class="filter-pills" role="group">
    <?php foreach ($filterOptions as [$val, $lab, $cnt]): ?>
      <a class="pill-link <?= $filter === $val ? 'active' : '' ?>" href="?<?= http_build_query(['type'=>$type, 'filter'=>$val, 'q'=>$search]) ?>"><?= $lab ?> <?php if ($cnt !== null): ?><span class="count"><?= $cnt ?></span><?php endif; ?></a>
    <?php endforeach; ?>
  </div>
</form>

<!-- Liste -->
<section class="panel" style="overflow:hidden">
  <header class="panel-head">
    <h2 style="font-size:1rem;margin:0;color:var(--slate-900);font-weight:700"><?= count($rows) ?> Treffer</h2>
    <span class="head-meta">von <?= $total ?> insgesamt</span>
  </header>
  <div class="panel-body tight" style="padding:0;overflow-x:auto">
  <?php if (empty($rows)): ?>
    <div class="empty-soft">Keine Einträge gefunden<?= $search ? ' für „'.e($search).'"' : '' ?>.</div>

  <?php elseif ($type === 'events'): ?>
    <table class="a-table">
      <thead><tr><th>Datum</th><th>Titel</th><th>Teilnehmer</th><th>Typ</th><th>Ort</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $ev):
        $typeMap = ['theory'=>['p-info','Theorie'],'practice'=>['p-acc','Praxis'],'exam'=>['p-ok','Prüfung']];
        $tag = $typeMap[$ev['event_type']] ?? ['p-neut',$ev['event_type']];
        $past = $ev['event_date'] < date('Y-m-d');
        $owner = trim(($ev['firstname'] ?? '') . ' ' . ($ev['lastname'] ?? '')) ?: ($ev['company_name'] ?? '—');
      ?>
        <tr style="<?= $past ? 'opacity:.65' : '' ?>">
          <td style="font-size:.84rem"><b style="color:var(--slate-900)"><?= e(fmtDate($ev['event_date'])) ?></b><?php if ($ev['start_time']): ?><br><small style="color:var(--slate-500)"><?= e(fmtTimeRange($ev['start_time'], $ev['end_time'])) ?></small><?php endif; ?></td>
          <td><b style="color:var(--slate-900);font-size:.9rem"><?= e($ev['title']) ?></b><?php if ($ev['module_id']): ?> · <small style="color:var(--slate-500)">M-<?= e($ev['module_id']) ?></small><?php endif; ?></td>
          <td><a class="user-link" href="admin-user.php?id=<?= (int)$ev['user_id'] ?>&tab=events"><?= e($owner) ?></a></td>
          <td><span class="pill <?= $tag[0] ?>"><?= $tag[1] ?></span></td>
          <td style="font-size:.84rem;color:var(--slate-600)"><?= e($ev['location'] ?? '—') ?></td>
          <td><a class="btn-mini" href="admin-user.php?id=<?= (int)$ev['user_id'] ?>&tab=events&edit_event=<?= (int)$ev['id'] ?>">Öffnen →</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

  <?php elseif ($type === 'materials'): ?>
    <table class="a-table">
      <thead><tr><th>Titel</th><th>Modul</th><th>Typ</th><th>Größe</th><th>Hochgeladen</th><th>Datei</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $m): ?>
        <tr>
          <td><b style="color:var(--slate-900);font-size:.9rem"><?= e($m['title']) ?></b><?php if ($m['description']): ?><br><small style="color:var(--slate-500);font-size:.76rem"><?= e($m['description']) ?></small><?php endif; ?></td>
          <td><b><?= e($m['module_id']) ?></b><?php if ((int)$m['is_public'] === 1): ?> <span class="pill p-info" style="font-size:.6rem">public</span><?php endif; ?></td>
          <td><span class="pill p-neut"><?= e(strtoupper($m['file_type'])) ?></span></td>
          <td style="font-size:.82rem;color:var(--slate-600)"><?= e(fmtFileSize((int)$m['file_size_kb'])) ?></td>
          <td style="font-size:.84rem"><?= e(fmtDate(substr((string)$m['created_at'],0,10))) ?></td>
          <td><a class="file-link" href="<?= e($m['file_path']) ?>" target="_blank">öffnen</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

  <?php elseif ($type === 'certs'): ?>
    <table class="a-table">
      <thead><tr><th>Teilnehmer</th><th>Titel / Norm</th><th>Ausgestellt</th><th>Gültig bis</th><th>Status</th><th>PDF</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $c):
        $stMap = ['issued'=>['p-ok','ausgestellt'],'pending'=>['p-warn','ausstehend'],'expired'=>['p-bad','abgelaufen']];
        $st = $stMap[$c['status']] ?? ['p-neut',$c['status']];
        $owner = trim(($c['firstname'] ?? '') . ' ' . ($c['lastname'] ?? '')) ?: $c['email'];
      ?>
        <tr>
          <td><a class="user-link" href="admin-user.php?id=<?= (int)$c['user_id'] ?>&tab=certs"><?= e($owner) ?></a></td>
          <td><b style="font-size:.88rem"><?= e($c['title']) ?></b><?php if ($c['norm_ref']): ?><br><small style="color:var(--slate-500);font-size:.76rem"><?= e($c['norm_ref']) ?></small><?php endif; ?></td>
          <td style="font-size:.82rem"><?= $c['issued_date'] ? e(fmtDate($c['issued_date'])) : '<span class="file-mute">—</span>' ?></td>
          <td style="font-size:.82rem"><?= $c['valid_until'] ? e(fmtDate($c['valid_until'])) : '<span class="file-mute">unbegrenzt</span>' ?></td>
          <td><span class="pill <?= $st[0] ?>"><?= $st[1] ?></span></td>
          <td><?php if ($c['file_path']): ?><a class="file-link" href="<?= e($c['file_path']) ?>" target="_blank">PDF</a><?php else: ?><span class="file-mute">—</span><?php endif; ?></td>
          <td><a class="btn-mini" href="admin-user.php?id=<?= (int)$c['user_id'] ?>&tab=certs&edit_cert=<?= (int)$c['id'] ?>">Öffnen →</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

  <?php elseif ($type === 'invoices'): ?>
    <table class="a-table">
      <thead><tr><th>Nr.</th><th>Firma</th><th>Beschreibung</th><th>Betrag</th><th>Datum</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $i):
        $overdue = $i['status'] === 'open' && $i['due_date'] && strtotime((string)$i['due_date']) < strtotime('today');
        $stMap = ['paid'=>['p-ok','bezahlt'],'open'=>['p-warn','offen'],'overdue'=>['p-bad','überfällig'],'cancelled'=>['p-neut','storniert']];
        $st = $overdue ? $stMap['overdue'] : ($stMap[$i['status']] ?? ['p-neut',$i['status']]);
      ?>
        <tr>
          <td style="font-family:'JetBrains Mono','Menlo','Consolas',monospace;font-size:.82rem;font-weight:700"><?= e($i['invoice_number']) ?></td>
          <td><a class="user-link" href="admin-user.php?id=<?= (int)$i['company_user_id'] ?>&tab=invoices"><?= e($i['company_name'] ?? $i['email']) ?></a></td>
          <td style="font-size:.86rem"><?= e($i['description']) ?></td>
          <td style="font-weight:700;text-align:right;font-variant-numeric:tabular-nums"><?= e(fmtEur((float)$i['amount_eur'])) ?></td>
          <td style="font-size:.82rem"><?= e(fmtDate($i['issue_date'])) ?><?php if ($i['due_date']): ?><br><small style="color:var(--slate-500)">fällig <?= e(fmtDate($i['due_date'])) ?></small><?php endif; ?></td>
          <td><span class="pill <?= $st[0] ?>"><?= $st[1] ?></span></td>
          <td>
            <?php if (in_array($i['status'], ['open','overdue'], true)): ?>
              <form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="invoice_paid"><input type="hidden" name="id" value="<?= (int)$i['id'] ?>"><input type="hidden" name="back_to_url" value="admin-list.php?<?= http_build_query(['type'=>$type,'filter'=>$filter,'q'=>$search]) ?>"><button type="submit" class="btn-mini b-ok">Bezahlt</button></form>
            <?php endif; ?>
            <a class="btn-mini" href="admin-user.php?id=<?= (int)$i['company_user_id'] ?>&tab=invoices">Öffnen →</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

  <?php elseif ($type === 'bookings'): ?>
    <table class="a-table">
      <thead><tr><th>Kunde</th><th>Modul</th><th>Zeitraum</th><th>TN</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $b):
        $stMap = ['requested'=>['p-warn','angefragt'],'confirmed'=>['p-info','bestätigt'],'running'=>['p-ok','läuft'],'completed'=>['p-neut','fertig'],'cancelled'=>['p-bad','storniert']];
        $st = $stMap[$b['status']] ?? ['p-neut',$b['status']];
        $isCompany = $b['user_type'] === 'company';
        $owner = $isCompany ? ($b['company_name'] ?: $b['email']) : trim(($b['firstname'] ?? '') . ' ' . ($b['lastname'] ?? ''));
      ?>
        <tr>
          <td><a class="user-link" href="admin-user.php?id=<?= (int)$b['company_user_id'] ?>&tab=<?= $isCompany ? 'bookings' : 'modules' ?>"><?= e($owner) ?></a><br><small style="color:var(--slate-500);font-size:.76rem"><?= $isCompany ? 'Firma' : 'Teilnehmer' ?></small></td>
          <td><b><?= e($b['module_id']) ?></b> · <small style="color:var(--slate-600)"><?= e($b['module_name']) ?></small></td>
          <td style="font-size:.84rem"><?= $b['start_date'] ? e(fmtDate($b['start_date'])) : '<span class="file-mute">offen</span>' ?><?php if ($b['end_date']): ?><br><small style="color:var(--slate-500)">bis <?= e(fmtDate($b['end_date'])) ?></small><?php endif; ?></td>
          <td style="text-align:center;font-weight:700"><?= (int)$b['participant_count'] ?></td>
          <td><span class="pill <?= $st[0] ?>"><?= $st[1] ?></span></td>
          <td>
            <?php if ($b['status'] === 'requested'): ?>
              <form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="booking_confirm"><input type="hidden" name="id" value="<?= (int)$b['id'] ?>"><input type="hidden" name="back_to_url" value="admin-list.php?<?= http_build_query(['type'=>$type,'filter'=>$filter,'q'=>$search]) ?>"><button type="submit" class="btn-mini b-ok">Bestätigen</button></form>
            <?php endif; ?>
            <a class="btn-mini" href="admin-user.php?id=<?= (int)$b['company_user_id'] ?>">Öffnen →</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
  </div>
</section>

<?php dash_help_close(true); ?>
