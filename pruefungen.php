<?php
// =====================================================================
// pruefungen.php — Prüfungen & Zertifikate für Teilnehmende (read-only)
// =====================================================================
$REQUIRED_USER_TYPE = 'participant';
require __DIR__ . '/auth_check.php';
require __DIR__ . '/_helpers.php';

$uid = (int)$currentUser['id'];

$statusFilter = $_GET['status'] ?? 'all';

// ---------- Module-Lookup ----------
$moduleNames = [];
foreach ($pdo->query('SELECT id, name_de FROM modules ORDER BY sort_order') as $m) {
    $moduleNames[$m['id']] = $m['name_de'];
}

// ---------- Zertifikate ----------
$stmt = $pdo->prepare('SELECT * FROM certificates WHERE user_id = ? ORDER BY status ASC, issued_date DESC, id DESC');
$stmt->execute([$uid]);
$allCerts = $stmt->fetchAll();

foreach ($allCerts as &$c) {
    $c['_status_calc'] = $c['status'] === 'issued' ? calcCertStatus($c['valid_until']) : $c['status'];
}
unset($c);

$counts = ['all'=>count($allCerts),'issued'=>0,'pending'=>0,'expiring'=>0,'expired'=>0];
foreach ($allCerts as $c) {
    $st = $c['_status_calc'];
    if (isset($counts[$st])) $counts[$st]++;
    if ($c['status'] === 'issued' && $st === 'valid') $counts['issued']++;
}

$certs = $allCerts;
if ($statusFilter !== 'all') {
    if ($statusFilter === 'issued') {
        $certs = array_values(array_filter($allCerts, fn($c) => $c['status'] === 'issued' && in_array($c['_status_calc'], ['valid','expiring','expired'], true)));
    } else {
        $certs = array_values(array_filter($allCerts, fn($c) => $c['_status_calc'] === $statusFilter || ($statusFilter === 'pending' && $c['status'] === 'pending')));
    }
}

// ---------- Anstehende Prüfungs-Events ----------
$stmt = $pdo->prepare("SELECT * FROM events WHERE user_id = ? AND event_type = 'exam' AND event_date >= CURDATE() ORDER BY event_date ASC, start_time ASC");
$stmt->execute([$uid]);
$upcomingExams = $stmt->fetchAll();

// ---------- Vergangene Prüfungs-Events ----------
$stmt = $pdo->prepare("SELECT * FROM events WHERE user_id = ? AND event_type = 'exam' AND event_date < CURDATE() ORDER BY event_date DESC, start_time DESC LIMIT 10");
$stmt->execute([$uid]);
$pastExams = $stmt->fetchAll();

require __DIR__ . '/_dashboard_shell.php';

dash_i18n_add([
    'pr.page_h1'         => ['de'=>'Meine Zertifikate','en'=>'My Certificates','tr'=>'Sertifikalarım','ru'=>'Мои сертификаты','ar'=>'شهاداتي','fr'=>'Mes certificats','es'=>'Mis certificados'],
    'pr.page_lead'       => ['de'=>'Ihre Prüfungstermine und alle ausgestellten Nachweise auf einen Blick. Sie können jedes Zertifikat als PDF herunterladen und ausdrucken.','en'=>'Your exam dates and all issued certificates at a glance. You can download each certificate as a PDF and print it.','tr'=>'Sınav tarihleriniz ve verilen tüm belgeler bir bakışta. Her sertifikayı PDF olarak indirip yazdırabilirsiniz.','ru'=>'Ваши экзамены и все выданные сертификаты в одном месте. Каждый сертификат можно скачать в PDF и распечатать.','ar'=>'مواعيد امتحاناتك وجميع الشهادات الصادرة في لمحة واحدة. يمكنك تنزيل كل شهادة كملف PDF وطباعتها.','fr'=>'Vos dates d\'examen et tous vos certificats délivrés en un coup d\'œil. Vous pouvez télécharger chaque certificat en PDF et l\'imprimer.','es'=>'Sus fechas de examen y todos los certificados emitidos de un vistazo. Puede descargar cada certificado en PDF e imprimirlo.'],
    'pr.next_exam'       => ['de'=>'Nächste Prüfung:','en'=>'Next exam:','tr'=>'Sıradaki sınav:','ru'=>'Ближайший экзамен:','ar'=>'الامتحان القادم:','fr'=>'Prochain examen :','es'=>'Próximo examen:'],
    'pr.in_schedule'     => ['de'=>'Im Stundenplan','en'=>'In schedule','tr'=>'Programda','ru'=>'В расписании','ar'=>'في الجدول','fr'=>'Dans l\'emploi du temps','es'=>'En el horario'],
    'pr.oclock'          => ['de'=>'Uhr','en'=>'','tr'=>'','ru'=>'','ar'=>'','fr'=>'h','es'=>''],
    // Filter
    'pr.aria_status'     => ['de'=>'Status-Filter','en'=>'Status filter','tr'=>'Durum filtresi','ru'=>'Фильтр статуса','ar'=>'تصفية الحالة','fr'=>'Filtre par statut','es'=>'Filtro por estado'],
    'pr.filter_all'      => ['de'=>'Alle','en'=>'All','tr'=>'Tümü','ru'=>'Все','ar'=>'الكل','fr'=>'Tous','es'=>'Todos'],
    'pr.filter_valid'    => ['de'=>'Gültig','en'=>'Valid','tr'=>'Geçerli','ru'=>'Действительный','ar'=>'صالح','fr'=>'Valide','es'=>'Válido'],
    'pr.filter_pending'  => ['de'=>'In Vorbereitung','en'=>'In preparation','tr'=>'Hazırlanıyor','ru'=>'В подготовке','ar'=>'قيد التحضير','fr'=>'En préparation','es'=>'En preparación'],
    'pr.filter_expiring' => ['de'=>'Laufen bald ab','en'=>'Expiring soon','tr'=>'Yakında sona eriyor','ru'=>'Скоро истекают','ar'=>'تنتهي قريباً','fr'=>'Expire bientôt','es'=>'Por vencer'],
    'pr.filter_expired'  => ['de'=>'Abgelaufen','en'=>'Expired','tr'=>'Süresi doldu','ru'=>'Истёк','ar'=>'منتهي','fr'=>'Expiré','es'=>'Vencido'],
    // Empty
    'pr.empty_h'         => ['de'=>'Noch keine Zertifikate','en'=>'No certificates yet','tr'=>'Henüz sertifika yok','ru'=>'Сертификатов пока нет','ar'=>'لا توجد شهادات بعد','fr'=>'Pas encore de certificats','es'=>'Aún no hay certificados'],
    'pr.empty_filter_html'=> ['de'=>'Mit diesem Filter sind keine Zertifikate sichtbar. <a href="?status=all">Alle anzeigen</a>.','en'=>'No certificates visible with this filter. <a href="?status=all">Show all</a>.','tr'=>'Bu filtreyle sertifika görünmüyor. <a href="?status=all">Tümünü göster</a>.','ru'=>'С этим фильтром сертификатов не видно. <a href="?status=all">Показать все</a>.','ar'=>'لا توجد شهادات مع هذا التصفية. <a href="?status=all">عرض الكل</a>.','fr'=>'Aucun certificat visible avec ce filtre. <a href="?status=all">Tout afficher</a>.','es'=>'No hay certificados visibles con este filtro. <a href="?status=all">Mostrar todos</a>.'],
    'pr.empty_p'         => ['de'=>'Sobald Sie ein Modul abgeschlossen oder eine TÜV-Prüfung bestanden haben, erscheint Ihr Zertifikat hier.','en'=>'As soon as you complete a module or pass a TÜV exam, your certificate will appear here.','tr'=>'Bir modülü tamamladığınızda veya TÜV sınavını geçtiğinizde sertifikanız burada görünecek.','ru'=>'Как только вы завершите модуль или сдадите экзамен TÜV, ваш сертификат появится здесь.','ar'=>'بمجرد إكمالك لوحدة أو اجتيازك امتحان TÜV، ستظهر شهادتك هنا.','fr'=>'Dès que vous terminerez un module ou réussirez un examen TÜV, votre certificat apparaîtra ici.','es'=>'En cuanto complete un módulo o apruebe un examen TÜV, su certificado aparecerá aquí.'],
    // Card-Status-Pills
    'pr.s_pending'       => ['de'=>'In Vorbereitung','en'=>'In preparation','tr'=>'Hazırlanıyor','ru'=>'В подготовке','ar'=>'قيد التحضير','fr'=>'En préparation','es'=>'En preparación'],
    'pr.s_valid'         => ['de'=>'Gültig','en'=>'Valid','tr'=>'Geçerli','ru'=>'Действителен','ar'=>'صالح','fr'=>'Valide','es'=>'Válido'],
    'pr.s_expiring'      => ['de'=>'Läuft bald ab','en'=>'Expiring soon','tr'=>'Yakında sona eriyor','ru'=>'Скоро истекает','ar'=>'تنتهي قريباً','fr'=>'Expire bientôt','es'=>'Por vencer'],
    'pr.s_expired'       => ['de'=>'Abgelaufen','en'=>'Expired','tr'=>'Süresi doldu','ru'=>'Истёк','ar'=>'منتهي','fr'=>'Expiré','es'=>'Vencido'],
    // Card-Meta
    'pr.module'          => ['de'=>'Modul','en'=>'Module','tr'=>'Modül','ru'=>'Модуль','ar'=>'الوحدة','fr'=>'Module','es'=>'Módulo'],
    'pr.issued'          => ['de'=>'Ausgestellt:','en'=>'Issued:','tr'=>'Verildi:','ru'=>'Выдан:','ar'=>'صادر بتاريخ:','fr'=>'Délivré :','es'=>'Emitido:'],
    'pr.valid_until'     => ['de'=>'Gültig bis:','en'=>'Valid until:','tr'=>'Geçerlilik sonu:','ru'=>'Действителен до:','ar'=>'صالح حتى:','fr'=>'Valide jusqu\'au :','es'=>'Válido hasta:'],
    'pr.still_days_one'  => ['de'=>'noch 1 Tag','en'=>'1 day left','tr'=>'1 gün kaldı','ru'=>'остался 1 день','ar'=>'يوم متبقي','fr'=>'1 jour restant','es'=>'1 día restante'],
    'pr.still_days_more' => ['de'=>'noch X Tage','en'=>'X days left','tr'=>'X gün kaldı','ru'=>'осталось X дней','ar'=>'X يوم متبقي','fr'=>'X jours restants','es'=>'X días restantes'],
    'pr.since_days_one'  => ['de'=>'seit 1 Tag','en'=>'since 1 day','tr'=>'1 gündür','ru'=>'1 день назад','ar'=>'منذ يوم','fr'=>'depuis 1 jour','es'=>'desde 1 día'],
    'pr.since_days_more' => ['de'=>'seit X Tagen','en'=>'since X days','tr'=>'X gündür','ru'=>'X дней назад','ar'=>'منذ X يوم','fr'=>'depuis X jours','es'=>'desde X días'],
    // Buttons
    'pr.btn_not_ready'   => ['de'=>'Noch nicht fertig','en'=>'Not ready yet','tr'=>'Henüz hazır değil','ru'=>'Ещё не готов','ar'=>'غير جاهز بعد','fr'=>'Pas encore prêt','es'=>'Aún no listo'],
    'pr.btn_download'    => ['de'=>'PDF herunterladen','en'=>'Download PDF','tr'=>'PDF indir','ru'=>'Скачать PDF','ar'=>'تنزيل PDF','fr'=>'Télécharger le PDF','es'=>'Descargar PDF'],
    'pr.btn_missing'     => ['de'=>'Datei fehlt','en'=>'File missing','tr'=>'Dosya eksik','ru'=>'Файл отсутствует','ar'=>'الملف مفقود','fr'=>'Fichier manquant','es'=>'Archivo no disponible'],
    // Vergangene Prüfungen
    'pr.past_h'          => ['de'=>'Vergangene Prüfungen','en'=>'Past exams','tr'=>'Geçmiş sınavlar','ru'=>'Прошедшие экзамены','ar'=>'الامتحانات السابقة','fr'=>'Examens passés','es'=>'Exámenes anteriores'],
    'pr.past_meta'       => ['de'=>'Letzte','en'=>'Last','tr'=>'Son','ru'=>'Последние','ar'=>'آخر','fr'=>'Derniers','es'=>'Últimos'],
    // Notice
    'pr.notice_h'        => ['de'=>'Über TÜV-Schweißerprüfungen','en'=>'About TÜV welder exams','tr'=>'TÜV kaynakçı sınavları hakkında','ru'=>'О сварочных экзаменах TÜV','ar'=>'حول امتحانات TÜV للحام','fr'=>'À propos des examens TÜV pour soudeurs','es'=>'Sobre los exámenes TÜV de soldadura'],
    'pr.notice_p_html'   => ['de'=>'Eine TÜV-Schweißerprüfung nach EN ISO 9606 ist üblicherweise <strong>2 Jahre gültig</strong>. Vor Ablauf melden wir Ihnen die Re-Zertifizierung — oder Sie buchen sie selbst über <a href="booking.php">Schulung buchen</a>.','en'=>'A TÜV welder exam per EN ISO 9606 is typically <strong>valid for 2 years</strong>. Before expiry we\'ll notify you for re-certification — or you can book it yourself via <a href="booking.php">Book training</a>.','tr'=>'EN ISO 9606\'a göre bir TÜV kaynakçı sınavı genellikle <strong>2 yıl geçerlidir</strong>. Süre dolmadan önce yeniden sertifikasyon için sizi bilgilendiririz — veya <a href="booking.php">Eğitim rezerve et</a> ile kendiniz alabilirsiniz.','ru'=>'Экзамен сварщика TÜV по EN ISO 9606 обычно <strong>действителен 2 года</strong>. Перед истечением мы напомним вам о ресертификации — или вы можете записаться сами через <a href="booking.php">Записаться на обучение</a>.','ar'=>'امتحان TÜV للحام وفقاً لـ EN ISO 9606 صالح عادةً <strong>لمدة سنتين</strong>. قبل انتهاء الصلاحية سننبهك لإعادة الاعتماد — أو يمكنك الحجز بنفسك عبر <a href="booking.php">حجز تدريب</a>.','fr'=>'Un examen TÜV de soudeur selon EN ISO 9606 est généralement <strong>valable 2 ans</strong>. Avant l\'expiration, nous vous signalerons la recertification — ou vous pouvez la réserver vous-même via <a href="booking.php">Réserver une formation</a>.','es'=>'Un examen TÜV de soldador según EN ISO 9606 normalmente es <strong>válido por 2 años</strong>. Antes del vencimiento le notificaremos para la recertificación — o puede reservarla usted mismo en <a href="booking.php">Reservar formación</a>.'],
]);

dash_head('Meine Zertifikate');
?>
<style>
  /* Filter pills */
  .toolbar{background:#fff;border:1.5px solid var(--rule);border-radius:var(--r);padding:18px 22px;display:flex;align-items:center;gap:12px;flex-wrap:wrap;box-shadow:var(--shadow-1)}
  .filter-pills{display:flex;gap:8px;flex-wrap:wrap}
  .pill{display:inline-flex;align-items:center;gap:7px;padding:10px 16px;background:#fff;border:1.5px solid var(--slate-200);border-radius:99px;color:var(--slate-700);text-decoration:none;font-size:.92rem;font-weight:700;transition:background .15s var(--ease),color .15s var(--ease),border-color .15s var(--ease)}
  .pill:hover{background:var(--primary-50);color:var(--primary);border-color:var(--primary-100);text-decoration:none}
  .pill .count{display:inline-grid;place-items:center;min-width:22px;height:22px;padding:0 7px;background:var(--slate-100);color:var(--slate-600);border-radius:99px;font-size:.78rem;font-weight:700}
  .pill.active{background:var(--primary);color:#fff;border-color:var(--primary)}
  .pill.active .count{background:rgba(255,255,255,.25);color:#fff}

  /* Anstehende Prüfung — Highlight-Karte */
  .upcoming{background:linear-gradient(135deg, var(--accent) 0%, #b45309 100%);color:#fff;border-radius:var(--r);padding:24px 28px;display:grid;grid-template-columns:auto 1fr auto;gap:20px;align-items:center;box-shadow:var(--shadow-2)}
  .upcoming .u-date{display:flex;flex-direction:column;align-items:center;background:#fff;color:var(--accent-600);border-radius:var(--r-sm);padding:10px 14px;text-align:center;line-height:1;min-width:80px}
  .upcoming .u-date b{font-size:1.6rem;font-weight:800;letter-spacing:-.02em}
  .upcoming .u-date span{font-size:.78rem;font-weight:700;margin-top:4px}
  .upcoming h3{margin:0 0 6px;color:#fff;font-size:1.15rem;font-weight:700;letter-spacing:-.005em}
  .upcoming p{margin:0;color:rgba(255,255,255,.9);font-size:.95rem;line-height:1.5}
  .upcoming .u-meta{display:flex;gap:14px;font-size:.88rem;color:rgba(255,255,255,.85);margin-top:6px;flex-wrap:wrap}
  .upcoming .u-meta span{display:inline-flex;align-items:center;gap:6px}
  .upcoming .u-meta svg{width:14px;height:14px}
  @media (max-width:680px){.upcoming{grid-template-columns:auto 1fr;gap:14px;padding:20px}}

  /* Zertifikat-Karten — groß */
  .cert-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
  @media (max-width:820px){.cert-grid{grid-template-columns:1fr}}
  .cert{display:flex;flex-direction:column;gap:14px;padding:22px;background:#fff;border:1.5px solid var(--rule);border-radius:var(--r);transition:border-color .15s var(--ease),box-shadow .15s var(--ease)}
  .cert:hover{border-color:var(--primary-100);box-shadow:var(--shadow-2)}
  .cert.s-valid{background:#f0fdf4;border-color:var(--success-100)}
  .cert.s-expiring{background:var(--warn-50);border-color:var(--warn-100)}
  .cert.s-expired{background:var(--danger-50);border-color:var(--danger-100)}
  .cert.s-pending{background:var(--slate-50);border-color:var(--slate-200)}
  .cert-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
  .cert-ico{display:grid;place-items:center;width:54px;height:54px;border-radius:14px;background:#fff;border:1.5px solid var(--slate-200);color:var(--slate-400);flex:none}
  .cert.s-valid .cert-ico{background:var(--success);border-color:var(--success);color:#fff}
  .cert.s-expiring .cert-ico{background:var(--accent);border-color:var(--accent);color:#fff}
  .cert.s-expired .cert-ico{background:var(--danger);border-color:var(--danger);color:#fff}
  .cert-ico svg{width:30px;height:30px}
  .status-pill{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:99px;font-size:.78rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;white-space:nowrap}
  .status-pill svg{width:13px;height:13px}
  .pill-valid{background:var(--success);color:#fff}
  .pill-expiring{background:var(--accent);color:#fff}
  .pill-expired{background:var(--danger);color:#fff}
  .pill-pending{background:var(--slate-200);color:var(--slate-700)}
  .cert h3{margin:0;font-size:1.1rem;color:var(--slate-900);font-weight:700;letter-spacing:-.005em;line-height:1.3}
  .cert .c-meta{display:flex;flex-direction:column;gap:6px;font-size:.94rem;color:var(--slate-700)}
  .cert .c-meta span{display:inline-flex;align-items:center;gap:8px}
  .cert .c-meta svg{width:15px;height:15px;color:var(--slate-400);flex:none}
  .cert .c-action{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:12px 18px;background:#fff;border:1.5px solid var(--rule);border-radius:99px;color:var(--slate-700);text-decoration:none;font-size:.94rem;font-weight:700;margin-top:auto;transition:border-color .15s var(--ease),color .15s var(--ease),background .15s var(--ease);min-height:46px}
  .cert .c-action:hover{border-color:var(--primary);color:var(--primary);text-decoration:none}
  .cert.s-valid .c-action{background:var(--success);color:#fff;border-color:var(--success)}
  .cert.s-valid .c-action:hover{background:#166534;border-color:#166534;color:#fff}
  .cert.s-pending .c-action{color:var(--slate-500);background:var(--slate-100);border-color:var(--slate-200);cursor:default;pointer-events:none}
  .cert .c-action svg{width:16px;height:16px}

  /* Vergangene Prüfungen */
  .past-list{display:flex;flex-direction:column;gap:10px}
  .past-row{display:grid;grid-template-columns:80px 1fr auto;gap:16px;align-items:center;padding:14px 16px;background:var(--slate-50);border:1px solid var(--slate-200);border-radius:var(--r-sm)}
  .past-date{display:flex;flex-direction:column;align-items:center;justify-content:center;background:#fff;border:1px solid var(--slate-200);border-radius:var(--r-xs);padding:7px;text-align:center;line-height:1}
  .past-date b{font-size:1.1rem;color:var(--slate-900);font-weight:800}
  .past-date span{font-size:.66rem;color:var(--slate-500);margin-top:3px;letter-spacing:.08em;text-transform:uppercase;font-weight:700}
  .past-info b{display:block;color:var(--slate-900);font-weight:700;font-size:.96rem;line-height:1.3}
  .past-info small{display:block;color:var(--slate-600);font-size:.84rem;margin-top:2px}
</style>
<?php
dash_topbar($currentUser);
dash_sidebar_open($currentUser, 'certs');
?>

<div class="page-head">
  <div class="pt">
    <h1 data-i18n="pr.page_h1">Meine Zertifikate</h1>
    <p data-i18n="pr.page_lead">Ihre Prüfungstermine und alle ausgestellten Nachweise auf einen Blick. Sie können jedes Zertifikat als PDF herunterladen und ausdrucken.</p>
  </div>
</div>

<!-- Anstehende Prüfung (groß hervorgehoben) -->
<?php if (!empty($upcomingExams)):
  $next = $upcomingExams[0];
?>
<div class="upcoming">
  <div class="u-date">
    <b><?= e(dayNum($next['event_date'])) ?></b>
    <span><?= e(monthShortDe($next['event_date'])) ?></span>
  </div>
  <div>
    <h3><span data-i18n="pr.next_exam">Nächste Prüfung:</span> <?= e($next['title']) ?></h3>
    <?php if (!empty($next['subtitle'])): ?>
      <p><?= e($next['subtitle']) ?></p>
    <?php endif; ?>
    <div class="u-meta">
      <?php if (!empty($next['start_time'])): ?>
        <span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
          <?= e(fmtTimeRange($next['start_time'], $next['end_time'])) ?> <span data-i18n="pr.oclock">Uhr</span>
        </span>
      <?php endif; ?>
      <?php if (!empty($next['location'])): ?>
        <span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 1118 0z"/><circle cx="12" cy="10" r="3"/></svg>
          <?= e($next['location']) ?>
        </span>
      <?php endif; ?>
    </div>
  </div>
  <a href="stundenplan.php" class="btn" style="background:#fff;color:var(--accent-600);border-color:#fff">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
    <span data-i18n="pr.in_schedule">Im Stundenplan</span>
  </a>
</div>
<?php endif; ?>

<!-- Filter-Pills -->
<?php if (!empty($allCerts)): ?>
<div class="toolbar">
  <div class="filter-pills" role="group" data-i18n-attr="aria-label:pr.aria_status" aria-label="Status-Filter">
    <a class="pill <?= $statusFilter === 'all' ? 'active' : '' ?>"      href="?status=all"><span data-i18n="pr.filter_all">Alle</span> <span class="count"><?= $counts['all'] ?></span></a>
    <a class="pill <?= $statusFilter === 'issued' ? 'active' : '' ?>"   href="?status=issued"><span data-i18n="pr.filter_valid">Gültig</span> <span class="count"><?= $counts['issued'] ?></span></a>
    <?php if ($counts['pending'] > 0): ?>
    <a class="pill <?= $statusFilter === 'pending' ? 'active' : '' ?>"  href="?status=pending"><span data-i18n="pr.filter_pending">In Vorbereitung</span> <span class="count"><?= $counts['pending'] ?></span></a>
    <?php endif; ?>
    <?php if ($counts['expiring'] > 0): ?>
    <a class="pill <?= $statusFilter === 'expiring' ? 'active' : '' ?>" href="?status=expiring"><span data-i18n="pr.filter_expiring">Laufen bald ab</span> <span class="count"><?= $counts['expiring'] ?></span></a>
    <?php endif; ?>
    <?php if ($counts['expired'] > 0): ?>
    <a class="pill <?= $statusFilter === 'expired' ? 'active' : '' ?>"  href="?status=expired"><span data-i18n="pr.filter_expired">Abgelaufen</span> <span class="count"><?= $counts['expired'] ?></span></a>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<!-- Zertifikat-Liste -->
<?php if (empty($certs)): ?>
  <div class="empty">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
    <b data-i18n="pr.empty_h">Noch keine Zertifikate</b>
    <p>
      <?php if ($statusFilter !== 'all'): ?>
        <span data-i18n-html="pr.empty_filter_html">Mit diesem Filter sind keine Zertifikate sichtbar. <a href="?status=all">Alle anzeigen</a>.</span>
      <?php else: ?>
        <span data-i18n="pr.empty_p">Sobald Sie ein Modul abgeschlossen oder eine TÜV-Prüfung bestanden haben, erscheint Ihr Zertifikat hier.</span>
      <?php endif; ?>
    </p>
  </div>
<?php else: ?>
<div class="cert-grid">
  <?php foreach ($certs as $c):
    $rawStatus = $c['status'];
    $calc = $c['_status_calc'];
    if ($rawStatus === 'pending')      { $cls = 's-pending';  $pillCls = 'pill-pending';  $pillLabel = 'In Vorbereitung'; $pillKey = 'pr.s_pending'; }
    elseif ($calc === 'expired')        { $cls = 's-expired';  $pillCls = 'pill-expired';  $pillLabel = 'Abgelaufen';      $pillKey = 'pr.s_expired'; }
    elseif ($calc === 'expiring')       { $cls = 's-expiring'; $pillCls = 'pill-expiring'; $pillLabel = 'Läuft bald ab';   $pillKey = 'pr.s_expiring'; }
    else                                { $cls = 's-valid';    $pillCls = 'pill-valid';    $pillLabel = 'Gültig';          $pillKey = 'pr.s_valid'; }
  ?>
  <article class="cert <?= $cls ?>">
    <div class="cert-head">
      <span class="cert-ico">
        <?php if ($rawStatus === 'pending'): ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
        <?php elseif ($calc === 'expired'): ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
        <?php elseif ($calc === 'expiring'): ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/></svg>
        <?php else: ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
        <?php endif; ?>
      </span>
      <span class="status-pill <?= $pillCls ?>" data-i18n="<?= $pillKey ?>"><?= e($pillLabel) ?></span>
    </div>
    <h3><?= e($c['title']) ?></h3>
    <div class="c-meta">
      <?php if (!empty($c['norm_ref'])): ?>
        <span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
          <?= e($c['norm_ref']) ?>
        </span>
      <?php endif; ?>
      <?php if (!empty($c['module_id'])): ?>
        <span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
          <span data-i18n="pr.module">Modul</span> <?= e($c['module_id']) ?><?= isset($moduleNames[$c['module_id']]) ? ' · '.e(preg_replace('/\s*\(.*?\)/', '', $moduleNames[$c['module_id']])) : '' ?>
        </span>
      <?php endif; ?>
      <?php if (!empty($c['issued_date'])): ?>
        <span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/></svg>
          <span data-i18n="pr.issued">Ausgestellt:</span> <?= e(fmtDate($c['issued_date'])) ?>
        </span>
      <?php endif; ?>
      <?php if (!empty($c['valid_until'])): ?>
        <span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          <span data-i18n="pr.valid_until">Gültig bis:</span> <?= e(fmtDate($c['valid_until'])) ?>
          <?php $d = daysUntil($c['valid_until']);
            if ($d !== null && $calc === 'expiring' && $d > 0): ?>
              <span style="color:var(--accent-600);font-weight:700" class="days-counter" data-days="<?= $d ?>" data-mode="still">(noch <?= $d ?> Tag<?= $d === 1 ? '' : 'e' ?>)</span>
            <?php elseif ($d !== null && $d < 0): ?>
              <span style="color:var(--danger);font-weight:700" class="days-counter" data-days="<?= abs($d) ?>" data-mode="since">(seit <?= abs($d) ?> Tag<?= abs($d) === 1 ? '' : 'en' ?>)</span>
          <?php endif; ?>
        </span>
      <?php endif; ?>
    </div>

    <?php if ($rawStatus === 'pending'): ?>
      <span class="c-action">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
        <span data-i18n="pr.btn_not_ready">Noch nicht fertig</span>
      </span>
    <?php elseif (!empty($c['file_path'])): ?>
      <a class="c-action" href="<?= e($c['file_path']) ?>" download>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
        <span data-i18n="pr.btn_download">PDF herunterladen</span>
      </a>
    <?php else: ?>
      <span class="c-action" style="background:var(--slate-100);color:var(--slate-500);border-color:var(--slate-200);pointer-events:none" data-i18n="pr.btn_missing">
        Datei fehlt
      </span>
    <?php endif; ?>
  </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Vergangene Prüfungen -->
<?php if (!empty($pastExams)): ?>
<section class="panel">
  <header class="panel-head">
    <h2>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
      <span data-i18n="pr.past_h">Vergangene Prüfungen</span>
    </h2>
    <span class="head-meta"><span data-i18n="pr.past_meta">Letzte</span> <?= count($pastExams) ?></span>
  </header>
  <div class="panel-body">
    <div class="past-list">
      <?php foreach ($pastExams as $p): ?>
      <div class="past-row">
        <div class="past-date">
          <b><?= e(dayNum($p['event_date'])) ?></b>
          <span><?= e(monthShortDe($p['event_date'])) ?></span>
        </div>
        <div class="past-info">
          <b><?= e($p['title']) ?></b>
          <small><?= e(trim(($p['location'] ?? '') . ' · ' . fmtTimeRange($p['start_time'], $p['end_time']), ' ·')) ?></small>
        </div>
        <span style="font-size:.78rem;color:var(--slate-500);font-weight:700;letter-spacing:.08em;text-transform:uppercase"><?= e(fmtDate($p['event_date'])) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<div class="notice n-info">
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
  <div>
    <b data-i18n="pr.notice_h">Über TÜV-Schweißerprüfungen</b>
    <span data-i18n-html="pr.notice_p_html">Eine TÜV-Schweißerprüfung nach EN ISO 9606 ist üblicherweise <strong>2 Jahre gültig</strong>. Vor Ablauf melden wir Ihnen die Re-Zertifizierung — oder Sie buchen sie selbst über <a href="booking.php">Schulung buchen</a>.</span>
  </div>
</div>

<script>
  /* Tage-Counter dynamisch übersetzen */
  (function(){
    function apply(){
      var lang = document.documentElement.lang || 'de';
      var dict = window.DASH_I18N[lang] || {};
      var fb = window.DASH_I18N.de || {};
      function t(k){ return dict[k] || fb[k] || k; }
      document.querySelectorAll('.days-counter[data-days]').forEach(function(el){
        var n = parseInt(el.getAttribute('data-days'), 10);
        var mode = el.getAttribute('data-mode');
        var key = (mode === 'still')
          ? (n === 1 ? 'pr.still_days_one' : 'pr.still_days_more')
          : (n === 1 ? 'pr.since_days_one' : 'pr.since_days_more');
        var s = t(key).replace('X', n);
        el.textContent = '(' + s + ')';
      });
    }
    apply();
    document.addEventListener('click', function(e){
      if (e.target.closest('[data-lang]')) setTimeout(apply, 50);
    });
  })();
</script>

<?php dash_help_close(); ?>
