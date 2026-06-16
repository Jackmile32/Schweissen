<?php
// =====================================================================
// admin-stundenplan.php — Zentrale Stundenplan-Verwaltung (Admin)
//
// Eine Seite für ALLE Teilnehmer-Termine:
//   · Neuen Termin anlegen (mit Teilnehmer-Auswahl)
//   · Bestehenden Termin bearbeiten (?edit_event=ID)
//   · Termin löschen
//   · Liste aller Termine mit Suche + Filter (Typ / kommend / vergangen)
//
// Speicher-Logik liegt zentral in _admin_actions.php
// (Aktionen: event_create / event_update / event_delete).
// =====================================================================
$REQUIRED_USER_TYPE = 'admin';
require __DIR__ . '/auth_check.php';
require __DIR__ . '/_helpers.php';
require __DIR__ . '/_admin_actions.php'; // POST-Handler + Flash

$csrf = csrfToken();

/** Anzeigename eines Teilnehmers */
function tnName(array $u): string {
    $n = trim(($u['firstname'] ?? '') . ' ' . ($u['lastname'] ?? ''));
    return $n !== '' ? $n : (string)($u['email'] ?? '—');
}

// ---------- Lookups ----------
$participants = $pdo->query(
    "SELECT id, firstname, lastname, email
       FROM users WHERE user_type = 'participant'
      ORDER BY lastname, firstname, email"
)->fetchAll();

$moduleList = $pdo->query('SELECT id, name_de FROM modules ORDER BY sort_order')->fetchAll();

// ---------- Bearbeiten? ----------
$editEvent = null;
if (isset($_GET['edit_event'])) {
    $s = $pdo->prepare(
        "SELECT ev.*, u.firstname, u.lastname, u.email
           FROM events ev JOIN users u ON u.id = ev.user_id
          WHERE ev.id = ?"
    );
    $s->execute([(int)$_GET['edit_event']]);
    $editEvent = $s->fetch() ?: null;
}

// ---------- Filter / Suche ----------
$filter   = $_GET['filter'] ?? 'all';
$search   = trim((string)($_GET['q'] ?? ''));
$puFilter = (int)($_GET['pu'] ?? 0);

$where = ['1=1']; $params = [];
if ($puFilter > 0) { $where[] = 'ev.user_id = ?'; $params[] = $puFilter; }
if ($filter === 'upcoming')      { $where[] = 'ev.event_date >= CURDATE()'; }
elseif ($filter === 'past')      { $where[] = 'ev.event_date < CURDATE()'; }
elseif (in_array($filter, ['theory','practice','exam'], true)) {
    $where[] = 'ev.event_type = ?'; $params[] = $filter;
}
if ($search !== '') {
    $where[] = '(ev.title LIKE ? OR ev.location LIKE ? OR u.firstname LIKE ? OR u.lastname LIKE ? OR u.email LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
$sql = "SELECT ev.*, u.firstname, u.lastname, u.email
          FROM events ev JOIN users u ON u.id = ev.user_id
         WHERE " . implode(' AND ', $where) . "
         ORDER BY ev.event_date DESC, ev.start_time DESC LIMIT 300";
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$rows = $stmt->fetchAll();

$total = (int)$pdo->query("SELECT COUNT(*) FROM events")->fetchColumn();
$filterOptions = [
    ['all',      'Alle',        $total],
    ['upcoming', 'Kommend',     (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_date >= CURDATE()")->fetchColumn()],
    ['past',     'Vergangen',   (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_date < CURDATE()")->fetchColumn()],
    ['exam',     '★ Prüfungen', (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_type='exam'")->fetchColumn()],
    ['theory',   'Theorie',     (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_type='theory'")->fetchColumn()],
    ['practice', 'Praxis',      (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_type='practice'")->fetchColumn()],
];

// Zustand (für Redirect zurück nach POST + Filter-Links)
$stateQs = http_build_query(array_filter([
    'filter' => $filter === 'all' ? null : $filter,
    'q'      => $search !== '' ? $search : null,
    'pu'     => $puFilter > 0 ? $puFilter : null,
]));
$backUrl  = 'admin-stundenplan.php' . ($stateQs ? '?' . $stateQs : '');
$cancelUrl = $backUrl; // beim Abbrechen des Bearbeiten-Modus

require __DIR__ . '/_dashboard_shell.php';
dash_head('Admin · Stundenplan');
?>
<style>
  /* Formular-Karte */
  .sp-card{background:#fff;border:1px solid var(--rule);border-radius:var(--r);box-shadow:var(--shadow-1);margin-bottom:18px;overflow:hidden}
  .sp-card.edit{border-color:var(--accent-100);box-shadow:0 0 0 3px var(--accent-50)}
  .sp-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:18px 22px;border-bottom:1px solid var(--rule);background:var(--slate-50)}
  .sp-head h2{margin:0;font-size:1.02rem;font-weight:700;color:var(--slate-900);display:flex;align-items:center;gap:10px}
  .sp-head h2 svg{width:19px;height:19px;color:var(--primary)}
  .sp-cancel{color:var(--slate-500);text-decoration:none;font-size:.86rem;font-weight:600}
  .sp-cancel:hover{color:var(--danger)}
  .sp-body{padding:20px 22px}
  .sp-grid{display:grid;gap:16px}
  .sp-row{display:grid;grid-template-columns:1fr 1fr;gap:16px}
  @media (max-width:680px){.sp-row{grid-template-columns:1fr}}
  .sp-static{display:inline-flex;align-items:center;gap:8px;padding:10px 14px;background:var(--primary-50);border:1px solid var(--primary-100);border-radius:var(--r-sm);color:var(--slate-800);font-weight:600;font-size:.92rem}

  /* Toolbar (Suche + Filter) — wie admin-list.php */
  .toolbar{display:flex;align-items:center;gap:12px;flex-wrap:wrap;background:#fff;border:1px solid var(--rule);border-radius:var(--r);padding:14px 18px;box-shadow:var(--shadow-1);margin-bottom:18px}
  .toolbar .search{flex:1;min-width:220px;max-width:420px;position:relative}
  .toolbar .search svg{position:absolute;left:14px;top:50%;transform:translateY(-50%);width:16px;height:16px;color:var(--slate-400);pointer-events:none}
  .toolbar .search input{width:100%;padding:11px 14px 11px 42px;background:var(--slate-50);border:1px solid var(--slate-200);border-radius:99px;font-size:.94rem;color:var(--slate-700)}
  .toolbar .search input:focus{outline:none;border-color:var(--primary);background:#fff;box-shadow:0 0 0 3px rgba(0,56,116,.1)}
  .toolbar select.pu{padding:10px 14px;background:var(--slate-50);border:1px solid var(--slate-200);border-radius:99px;font-size:.9rem;color:var(--slate-700);max-width:240px}
  .toolbar .filter-pills{display:flex;gap:6px;flex-wrap:wrap}
  .pill-link{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;background:#fff;border:1px solid var(--slate-200);border-radius:99px;color:var(--slate-700);text-decoration:none;font-size:.84rem;font-weight:600;transition:all .15s var(--ease)}
  .pill-link:hover{border-color:var(--primary);color:var(--primary);text-decoration:none}
  .pill-link.active{background:var(--slate-900);color:#fff;border-color:var(--slate-900)}
  .pill-link .count{background:rgba(0,0,0,.08);color:inherit;padding:1px 7px;border-radius:99px;font-size:.7rem;font-weight:700}
  .pill-link.active .count{background:rgba(255,255,255,.25);color:#fff}

  /* Tabelle — wie admin-list.php */
  .a-table{width:100%;border-collapse:collapse;font-size:.88rem;min-width:680px}
  .a-table th{text-align:left;padding:11px 18px;font-size:.68rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--slate-500);background:var(--slate-50);border-bottom:1px solid var(--rule);white-space:nowrap}
  .a-table td{padding:12px 18px;border-bottom:1px solid var(--rule);color:var(--slate-700);vertical-align:middle}
  .a-table tr:last-child td{border-bottom:0}
  .a-table tr:hover{background:var(--slate-50)}
  .pill{display:inline-flex;align-items:center;padding:3px 10px;border-radius:99px;font-size:.66rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;white-space:nowrap}
  .pill.p-ok{background:var(--success-50);color:var(--success)}
  .pill.p-neut{background:var(--slate-100);color:var(--slate-600)}
  .pill.p-info{background:var(--primary-50);color:var(--primary)}
  .pill.p-acc{background:var(--accent-50);color:var(--accent-600)}
  .user-link{color:var(--primary);text-decoration:none;font-weight:700}
  .user-link:hover{text-decoration:underline}
  .row-actions{display:flex;gap:6px;align-items:center;justify-content:flex-end}
  .btn-mini{display:inline-flex;align-items:center;gap:5px;padding:6px 10px;background:#fff;border:1px solid var(--rule);border-radius:99px;color:var(--slate-700);text-decoration:none;font-size:.74rem;font-weight:700;cursor:pointer;font-family:inherit;transition:all .15s var(--ease)}
  .btn-mini:hover{border-color:var(--primary);color:var(--primary);text-decoration:none}
  .btn-mini.b-bad{color:var(--danger);border-color:var(--danger-100)}
  .btn-mini.b-bad:hover{background:var(--danger);border-color:var(--danger);color:#fff}
  .empty-soft{padding:42px 24px;text-align:center;color:var(--slate-500);font-size:.94rem;background:#fff;border:1px dashed var(--rule);border-radius:var(--r)}
</style>
<?php
dash_topbar($currentUser, 'Stundenplan', 'Admin');
dash_sidebar_open($currentUser, 'events');
?>

<!-- Seitenkopf -->
<div class="page-head">
  <div class="pt">
    <h1>Stundenplan-Verwaltung</h1>
    <p>Legen Sie hier Termine für beliebige Teilnehmende an. Jeder Termin erscheint sofort im persönlichen Stundenplan des gewählten Teilnehmers.</p>
  </div>
</div>

<?php if ($flash): ?>
  <div class="notice <?= $flashType === 'ok' ? 'n-ok' : 'n-error' ?>" role="status" style="margin:14px 0">
    <?php if ($flashType === 'ok'): ?>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
    <?php else: ?>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <?php endif; ?>
    <div><b><?= $flashType === 'ok' ? 'Aktion erfolgreich' : 'Fehler' ?></b><span><?= e($flash) ?></span></div>
  </div>
<?php endif; ?>

<!-- ============== Anlegen / Bearbeiten ============== -->
<section class="sp-card <?= $editEvent ? 'edit' : '' ?>">
  <header class="sp-head">
    <h2>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      <?= $editEvent ? 'Termin bearbeiten' : 'Neuen Termin / Prüfung anlegen' ?>
    </h2>
    <?php if ($editEvent): ?>
      <a class="sp-cancel" href="<?= e($cancelUrl) ?>">✕ Abbrechen</a>
    <?php endif; ?>
  </header>
  <div class="sp-body">
    <?php if (empty($participants) && !$editEvent): ?>
      <div class="empty-soft" style="margin:0">Es sind noch keine Teilnehmer angelegt. Legen Sie zuerst unter <a class="user-link" href="admin.php?role=participant">Teilnehmer</a> ein Konto an.</div>
    <?php else: ?>
    <form method="post" class="sp-grid">
      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="<?= $editEvent ? 'event_update' : 'event_create' ?>">
      <input type="hidden" name="back_to_url" value="<?= e($backUrl) ?>">
      <?php if ($editEvent): ?>
        <input type="hidden" name="id" value="<?= (int)$editEvent['id'] ?>">
      <?php endif; ?>

      <!-- Teilnehmer -->
      <div class="field">
        <label>Teilnehmer <span class="req">*</span></label>
        <?php if ($editEvent): ?>
          <span class="sp-static">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <?= e(tnName($editEvent)) ?>
          </span>
          <span class="hint">Der Teilnehmer kann beim Bearbeiten nicht gewechselt werden. Dazu Termin löschen und neu anlegen.</span>
        <?php else: ?>
          <select name="user_id" required>
            <option value="">— Teilnehmer wählen —</option>
            <?php foreach ($participants as $p): ?>
              <option value="<?= (int)$p['id'] ?>"><?= e(tnName($p)) ?> · <?= e($p['email']) ?></option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
      </div>

      <div class="sp-row">
        <div class="field">
          <label>Datum <span class="req">*</span></label>
          <input type="date" name="event_date" required value="<?= e($editEvent['event_date'] ?? '') ?>">
        </div>
        <div class="field">
          <label>Termin-Typ</label>
          <select name="event_type">
            <option value="theory"   <?= ($editEvent['event_type'] ?? 'theory') === 'theory' ? 'selected' : '' ?>>Theorie</option>
            <option value="practice" <?= ($editEvent['event_type'] ?? '') === 'practice' ? 'selected' : '' ?>>Praxis</option>
            <option value="exam"     <?= ($editEvent['event_type'] ?? '') === 'exam' ? 'selected' : '' ?>>★ Prüfung</option>
          </select>
        </div>
      </div>

      <div class="sp-row">
        <div class="field"><label>Beginn</label><input type="time" name="start_time" value="<?= e(substr($editEvent['start_time'] ?? '', 0, 5)) ?>"></div>
        <div class="field"><label>Ende</label><input type="time" name="end_time" value="<?= e(substr($editEvent['end_time'] ?? '', 0, 5)) ?>"></div>
      </div>

      <div class="sp-row">
        <div class="field">
          <label>Modul</label>
          <select name="module_id">
            <option value="">— keines —</option>
            <?php foreach ($moduleList as $m): ?>
              <option value="<?= e($m['id']) ?>" <?= ($editEvent['module_id'] ?? '') === $m['id'] ? 'selected' : '' ?>><?= e($m['id'] . ' · ' . $m['name_de']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label>Ort</label><input type="text" name="location" value="<?= e($editEvent['location'] ?? '') ?>" placeholder="z.B. Werkstatt 2"></div>
      </div>

      <div class="field"><label>Titel <span class="req">*</span></label><input type="text" name="title" required value="<?= e($editEvent['title'] ?? '') ?>" placeholder="z.B. WIG-Schweißen Grundlagen"></div>
      <div class="field"><label>Untertitel / Notiz</label><input type="text" name="subtitle" value="<?= e($editEvent['subtitle'] ?? '') ?>" placeholder="optional"></div>

      <div>
        <button type="submit" class="btn btn-acc"><?= $editEvent ? 'Änderungen speichern' : 'Termin anlegen' ?></button>
      </div>
    </form>
    <?php endif; ?>
  </div>
</section>

<!-- ============== Toolbar: Suche + Teilnehmer-Filter + Typ-Filter ============== -->
<form method="get" class="toolbar" action="admin-stundenplan.php">
  <div class="search">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
    <input type="search" name="q" value="<?= e($search) ?>" placeholder="Titel, Ort oder Teilnehmer suchen …" autocomplete="off">
  </div>
  <select class="pu" name="pu" onchange="this.form.submit()">
    <option value="0">Alle Teilnehmer</option>
    <?php foreach ($participants as $p): ?>
      <option value="<?= (int)$p['id'] ?>" <?= $puFilter === (int)$p['id'] ? 'selected' : '' ?>><?= e(tnName($p)) ?></option>
    <?php endforeach; ?>
  </select>
  <input type="hidden" name="filter" value="<?= e($filter) ?>">
  <div class="filter-pills" role="group">
    <?php foreach ($filterOptions as [$val, $lab, $cnt]): ?>
      <a class="pill-link <?= $filter === $val ? 'active' : '' ?>" href="?<?= http_build_query(array_filter(['filter'=>$val==='all'?null:$val, 'q'=>$search?:null, 'pu'=>$puFilter?:null])) ?>"><?= $lab ?> <span class="count"><?= $cnt ?></span></a>
    <?php endforeach; ?>
  </div>
</form>

<!-- ============== Liste ============== -->
<section class="panel" style="overflow:hidden">
  <header class="panel-head">
    <h2 style="font-size:1rem;margin:0;color:var(--slate-900);font-weight:700"><?= count($rows) ?> Termine</h2>
    <span class="head-meta">von <?= $total ?> insgesamt</span>
  </header>
  <div class="panel-body tight" style="padding:0;overflow-x:auto">
  <?php if (empty($rows)): ?>
    <div class="empty-soft">Keine Termine gefunden<?= $search ? ' für „' . e($search) . '"' : '' ?>.</div>
  <?php else: ?>
    <table class="a-table">
      <thead><tr><th>Datum</th><th>Titel</th><th>Teilnehmer</th><th>Typ</th><th>Ort</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $ev):
        $typeMap = ['theory'=>['p-info','Theorie'],'practice'=>['p-acc','Praxis'],'exam'=>['p-ok','Prüfung']];
        $tag  = $typeMap[$ev['event_type']] ?? ['p-neut',$ev['event_type']];
        $past = $ev['event_date'] < date('Y-m-d');
        $owner = tnName($ev);
      ?>
        <tr style="<?= $past ? 'opacity:.6' : '' ?>">
          <td style="font-size:.84rem"><b style="color:var(--slate-900)"><?= e(fmtDate($ev['event_date'])) ?></b><?php if ($ev['start_time']): ?><br><small style="color:var(--slate-500)"><?= e(fmtTimeRange($ev['start_time'], $ev['end_time'])) ?></small><?php endif; ?></td>
          <td><b style="color:var(--slate-900);font-size:.9rem"><?= e($ev['title']) ?></b><?php if ($ev['module_id']): ?> · <small style="color:var(--slate-500)">M-<?= e($ev['module_id']) ?></small><?php endif; ?><?php if ($ev['subtitle']): ?><br><small style="color:var(--slate-500);font-size:.78rem"><?= e($ev['subtitle']) ?></small><?php endif; ?></td>
          <td><a class="user-link" href="admin-user.php?id=<?= (int)$ev['user_id'] ?>&tab=events"><?= e($owner) ?></a></td>
          <td><span class="pill <?= $tag[0] ?>"><?= $tag[1] ?></span></td>
          <td style="font-size:.84rem;color:var(--slate-600)"><?= e($ev['location'] ?? '—') ?></td>
          <td><div class="row-actions">
            <a class="btn-mini" href="admin-stundenplan.php?edit_event=<?= (int)$ev['id'] ?><?= $stateQs ? '&' . e($stateQs) : '' ?>">Bearbeiten</a>
            <form method="post" style="display:inline" onsubmit="return confirm('Diesen Termin wirklich löschen?')">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
              <input type="hidden" name="action" value="event_delete">
              <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
              <input type="hidden" name="back_to_url" value="<?= e($backUrl) ?>">
              <button type="submit" class="btn-mini b-bad">Löschen</button>
            </form>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
  </div>
</section>

<?php dash_help_close(true); ?>
