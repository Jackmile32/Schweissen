<?php
// =====================================================================
// stundenplan.php — Stundenplan für Teilnehmende (read-only)
// Termine werden später vom Admin in /admin/events.php gepflegt.
// =====================================================================
$REQUIRED_USER_TYPE = 'participant';
require __DIR__ . '/auth_check.php';
require __DIR__ . '/_helpers.php';

$uid = (int)$currentUser['id'];

// ---------- iCal-Export ----------
if (($_GET['export'] ?? '') === 'ics') {
    $stmt = $pdo->prepare(
        'SELECT * FROM events WHERE user_id = ? ORDER BY event_date ASC, start_time ASC'
    );
    $stmt->execute([$uid]);
    $rows = $stmt->fetchAll();

    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="stundenplan-bc-bildungscenter.ics"');

    $now = gmdate('Ymd\THis\Z');
    $tz  = 'Europe/Berlin';
    $esc = function ($s) {
        $s = (string)$s;
        return str_replace(["\\", ',', ';', "\n", "\r"], ['\\\\', '\\,', '\\;', '\\n', ''], $s);
    };

    echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//BC BildungsCenter Cologne//Stundenplan//DE\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\nX-WR-CALNAME:BC Bildungscenter · Mein Stundenplan\r\nX-WR-TIMEZONE:$tz\r\n";

    foreach ($rows as $ev) {
        $date = (string)$ev['event_date'];
        $st = (string)($ev['start_time'] ?? '09:00:00');
        $en = (string)($ev['end_time']   ?? '17:00:00');
        $dtStart = str_replace('-', '', $date) . 'T' . str_replace(':', '', substr($st, 0, 8));
        $dtEnd   = str_replace('-', '', $date) . 'T' . str_replace(':', '', substr($en, 0, 8));
        $uidIcs  = 'event-' . (int)$ev['id'] . '@bc-bildungscenter-cologne.de';

        echo "BEGIN:VEVENT\r\nUID:$uidIcs\r\nDTSTAMP:$now\r\nDTSTART;TZID=$tz:$dtStart\r\nDTEND;TZID=$tz:$dtEnd\r\n";
        echo "SUMMARY:" . $esc($ev['title']) . "\r\n";
        if (!empty($ev['subtitle'])) echo "DESCRIPTION:" . $esc($ev['subtitle']) . "\r\n";
        if (!empty($ev['location'])) echo "LOCATION:" . $esc($ev['location']) . "\r\n";
        $cat = ['theory'=>'Theorie','practice'=>'Praxis','exam'=>'Pruefung'][$ev['event_type']] ?? 'Termin';
        echo "CATEGORIES:" . $esc($cat) . "\r\nEND:VEVENT\r\n";
    }
    echo "END:VCALENDAR\r\n";
    exit;
}

// ---------- Filter aus Query ----------
$filter = $_GET['type'] ?? 'all';

// $ym gilt nur als bewusst gewählt, wenn gültig übergeben wurde
$ymExplicit = isset($_GET['ym']) && preg_match('/^\d{4}-\d{2}$/', (string)$_GET['ym']);
$ym = $ymExplicit ? (string)$_GET['ym'] : date('Y-m');

// Auto-Sprung: Öffnet der Teilnehmer die Seite ohne Monatswahl und der aktuelle
// Monat hat keine Termine, zum nächsten Monat mit anstehendem Termin springen.
if (!$ymExplicit) {
    $hasNow = $pdo->prepare('SELECT 1 FROM events WHERE user_id = ? AND event_date BETWEEN ? AND ? LIMIT 1');
    $hasNow->execute([$uid, date('Y-m-01'), date('Y-m-t')]);
    if (!$hasNow->fetchColumn()) {
        $nx = $pdo->prepare('SELECT event_date FROM events WHERE user_id = ? AND event_date >= ? ORDER BY event_date ASC LIMIT 1');
        $nx->execute([$uid, date('Y-m-d')]);
        $nextDate = $nx->fetchColumn();
        if ($nextDate) $ym = date('Y-m', strtotime((string)$nextDate));
    }
}

[$yearSel, $monthSel] = array_map('intval', explode('-', $ym));

$periodStart = sprintf('%04d-%02d-01', $yearSel, $monthSel);
$periodEnd   = date('Y-m-t', strtotime($periodStart));
$prevMonth   = date('Y-m', strtotime($periodStart . ' -1 month'));
$nextMonth   = date('Y-m', strtotime($periodStart . ' +1 month'));

// ---------- Events im Zeitraum ----------
$where = 'user_id = ? AND event_date BETWEEN ? AND ?';
$params = [$uid, $periodStart, $periodEnd];
if (in_array($filter, ['theory','practice','exam'], true)) {
    $where .= ' AND event_type = ?';
    $params[] = $filter;
}
$stmt = $pdo->prepare("SELECT * FROM events WHERE $where ORDER BY event_date ASC, start_time ASC");
$stmt->execute($params);
$events = $stmt->fetchAll();

$byDate = [];
foreach ($events as $ev) $byDate[$ev['event_date']][] = $ev;

// Counts pro Typ (ohne Filter, für die Pills)
$stmt = $pdo->prepare("SELECT event_type, COUNT(*) AS c FROM events WHERE user_id = ? AND event_date BETWEEN ? AND ? GROUP BY event_type");
$stmt->execute([$uid, $periodStart, $periodEnd]);
$totalCountByType = ['all'=>0,'theory'=>0,'practice'=>0,'exam'=>0];
foreach ($stmt as $row) {
    $totalCountByType[$row['event_type']] = (int)$row['c'];
    $totalCountByType['all'] += (int)$row['c'];
}

$monthLabels = [1=>'Januar',2=>'Februar',3=>'März',4=>'April',5=>'Mai',6=>'Juni',7=>'Juli',8=>'August',9=>'September',10=>'Oktober',11=>'November',12=>'Dezember'];
$today = date('Y-m-d');

require __DIR__ . '/_dashboard_shell.php';

// ============== i18n: Seiten-eigene Übersetzungen ==============
dash_i18n_add([
    'st.page_h1'         => ['de'=>'Mein Stundenplan','en'=>'My Schedule','tr'=>'Ders Programım','ru'=>'Моё расписание','ar'=>'جدولي','fr'=>'Mon emploi du temps','es'=>'Mi horario'],
    'st.page_lead'       => ['de'=>'Hier sehen Sie alle Ihre Termine — Theorie, Praxis und Prüfungen. Klicken Sie unten auf einen Monat, um zwischen den Zeiträumen zu wechseln.','en'=>'Here you can see all your appointments — theory, practice and exams. Click on a month below to switch between time periods.','tr'=>'Burada tüm randevularınızı görürsünüz — teori, uygulama ve sınavlar. Dönemler arasında geçiş yapmak için aşağıda bir aya tıklayın.','ru'=>'Здесь вы видите все свои встречи — теория, практика и экзамены. Нажмите на месяц ниже, чтобы переключаться между периодами.','ar'=>'هنا ترى جميع مواعيدك — النظري والعملي والامتحانات. انقر على شهر أدناه للتبديل بين الفترات.','fr'=>'Vous voyez ici tous vos rendez-vous — théorie, pratique et examens. Cliquez sur un mois ci-dessous pour changer de période.','es'=>'Aquí ve todas sus citas — teoría, práctica y exámenes. Haga clic en un mes abajo para cambiar de periodo.'],
    'st.btn_print'       => ['de'=>'Drucken','en'=>'Print','tr'=>'Yazdır','ru'=>'Печать','ar'=>'طباعة','fr'=>'Imprimer','es'=>'Imprimir'],
    'st.btn_ics'         => ['de'=>'In Kalender speichern','en'=>'Save to calendar','tr'=>'Takvime kaydet','ru'=>'Сохранить в календарь','ar'=>'حفظ في التقويم','fr'=>'Enregistrer dans le calendrier','es'=>'Guardar en el calendario'],
    'st.today'           => ['de'=>'Heute','en'=>'Today','tr'=>'Bugün','ru'=>'Сегодня','ar'=>'اليوم','fr'=>'Aujourd\'hui','es'=>'Hoy'],
    'st.aria_monthnav'   => ['de'=>'Monatsnavigation','en'=>'Month navigation','tr'=>'Ay navigasyonu','ru'=>'Навигация по месяцам','ar'=>'تنقل بين الأشهر','fr'=>'Navigation par mois','es'=>'Navegación por meses'],
    'st.aria_prev'       => ['de'=>'Vorheriger Monat','en'=>'Previous month','tr'=>'Önceki ay','ru'=>'Предыдущий месяц','ar'=>'الشهر السابق','fr'=>'Mois précédent','es'=>'Mes anterior'],
    'st.aria_next'       => ['de'=>'Nächster Monat','en'=>'Next month','tr'=>'Sonraki ay','ru'=>'Следующий месяц','ar'=>'الشهر التالي','fr'=>'Mois suivant','es'=>'Mes siguiente'],
    'st.aria_filter'     => ['de'=>'Termin-Filter','en'=>'Appointment filter','tr'=>'Randevu filtresi','ru'=>'Фильтр встреч','ar'=>'تصفية المواعيد','fr'=>'Filtre des rendez-vous','es'=>'Filtro de citas'],
    'st.filter_all'      => ['de'=>'Alle','en'=>'All','tr'=>'Tümü','ru'=>'Все','ar'=>'الكل','fr'=>'Tous','es'=>'Todos'],
    'st.tag_theory'      => ['de'=>'Theorie','en'=>'Theory','tr'=>'Teori','ru'=>'Теория','ar'=>'نظري','fr'=>'Théorie','es'=>'Teoría'],
    'st.tag_practice'    => ['de'=>'Praxis','en'=>'Practice','tr'=>'Uygulama','ru'=>'Практика','ar'=>'تطبيق','fr'=>'Pratique','es'=>'Práctica'],
    'st.tag_exam'        => ['de'=>'Prüfung','en'=>'Exam','tr'=>'Sınav','ru'=>'Экзамен','ar'=>'امتحان','fr'=>'Examen','es'=>'Examen'],
    'st.empty_h'         => ['de'=>'Keine Termine in diesem Monat','en'=>'No appointments this month','tr'=>'Bu ay randevu yok','ru'=>'В этом месяце нет встреч','ar'=>'لا توجد مواعيد هذا الشهر','fr'=>'Pas de rendez-vous ce mois-ci','es'=>'No hay citas este mes'],
    'st.empty_all_html'  => ['de'=>'Für diesen Monat sind keine Termine eingetragen. Wechseln Sie zu einem anderen Monat oder <a href="booking.php">buchen Sie eine Schulung</a>.','en'=>'No appointments are scheduled for this month. Switch to another month or <a href="booking.php">book a training</a>.','tr'=>'Bu ay için planlanmış randevu yok. Başka bir aya geçin veya <a href="booking.php">bir eğitim rezerve edin</a>.','ru'=>'На этот месяц встречи не запланированы. Перейдите в другой месяц или <a href="booking.php">забронируйте обучение</a>.','ar'=>'لا توجد مواعيد مقررة لهذا الشهر. انتقل إلى شهر آخر أو <a href="booking.php">احجز تدريباً</a>.','fr'=>'Aucun rendez-vous prévu ce mois-ci. Passez à un autre mois ou <a href="booking.php">réservez une formation</a>.','es'=>'No hay citas para este mes. Cambie a otro mes o <a href="booking.php">reserve una formación</a>.'],
    'st.empty_filter_html'=> ['de'=>'Mit diesem Filter sind keine Termine sichtbar.','en'=>'No appointments visible with this filter.','tr'=>'Bu filtreyle randevu görünmüyor.','ru'=>'С этим фильтром встречи не видны.','ar'=>'لا توجد مواعيد مع هذا التصفية.','fr'=>'Aucun rendez-vous visible avec ce filtre.','es'=>'No hay citas visibles con este filtro.'],
    'st.empty_filter_link'=> ['de'=>'Alle Termine anzeigen','en'=>'Show all appointments','tr'=>'Tüm randevuları göster','ru'=>'Показать все встречи','ar'=>'عرض جميع المواعيد','fr'=>'Afficher tous les rendez-vous','es'=>'Mostrar todas las citas'],
    'st.count_one'       => ['de'=>'Termin','en'=>'appointment','tr'=>'randevu','ru'=>'встреча','ar'=>'موعد','fr'=>'rendez-vous','es'=>'cita'],
    'st.count_more'      => ['de'=>'Termine','en'=>'appointments','tr'=>'randevu','ru'=>'встреч','ar'=>'مواعيد','fr'=>'rendez-vous','es'=>'citas'],
    'st.until'           => ['de'=>'bis','en'=>'until','tr'=>'kadar','ru'=>'до','ar'=>'حتى','fr'=>'jusqu\'à','es'=>'hasta'],
    'st.allday'          => ['de'=>'ganztägig','en'=>'all day','tr'=>'tüm gün','ru'=>'весь день','ar'=>'طوال اليوم','fr'=>'toute la journée','es'=>'todo el día'],
    'st.module'          => ['de'=>'Modul','en'=>'Module','tr'=>'Modül','ru'=>'Модуль','ar'=>'الوحدة','fr'=>'Module','es'=>'Módulo'],
    'st.notice_h'        => ['de'=>'Termin verschoben oder krank?','en'=>'Appointment moved or sick?','tr'=>'Randevu ertelendi mi veya hasta mısınız?','ru'=>'Встреча перенесена или вы заболели?','ar'=>'هل تم تأجيل الموعد أو أنت مريض؟','fr'=>'Rendez-vous reporté ou malade ?','es'=>'¿Cita aplazada o está enfermo?'],
    'st.notice_p'        => ['de'=>'Termine werden von Ihren Ausbildern eingetragen. Bei Verschiebungen oder wenn Sie nicht kommen können, rufen Sie uns bitte an oder schreiben eine E-Mail.','en'=>'Appointments are entered by your trainers. For postponements or if you can\'t attend, please call us or send an email.','tr'=>'Randevular eğitmenleriniz tarafından girilir. Erteleme durumunda veya gelemediğinizde lütfen bizi arayın veya e-posta gönderin.','ru'=>'Встречи вносят ваши инструкторы. При переносах или если вы не сможете прийти, позвоните нам или напишите.','ar'=>'يتم إدخال المواعيد بواسطة مدربيك. في حالة التأجيل أو عدم الحضور، يرجى الاتصال بنا أو إرسال بريد إلكتروني.','fr'=>'Les rendez-vous sont saisis par vos formateurs. En cas de report ou d\'absence, appelez-nous ou envoyez un e-mail.','es'=>'Las citas son introducidas por sus formadores. En caso de aplazamiento o ausencia, llámenos o envíenos un correo.'],
    // Monatsnamen
    'st.mon_1'  => ['de'=>'Januar','en'=>'January','tr'=>'Ocak','ru'=>'Январь','ar'=>'يناير','fr'=>'Janvier','es'=>'Enero'],
    'st.mon_2'  => ['de'=>'Februar','en'=>'February','tr'=>'Şubat','ru'=>'Февраль','ar'=>'فبراير','fr'=>'Février','es'=>'Febrero'],
    'st.mon_3'  => ['de'=>'März','en'=>'March','tr'=>'Mart','ru'=>'Март','ar'=>'مارس','fr'=>'Mars','es'=>'Marzo'],
    'st.mon_4'  => ['de'=>'April','en'=>'April','tr'=>'Nisan','ru'=>'Апрель','ar'=>'أبريل','fr'=>'Avril','es'=>'Abril'],
    'st.mon_5'  => ['de'=>'Mai','en'=>'May','tr'=>'Mayıs','ru'=>'Май','ar'=>'مايو','fr'=>'Mai','es'=>'Mayo'],
    'st.mon_6'  => ['de'=>'Juni','en'=>'June','tr'=>'Haziran','ru'=>'Июнь','ar'=>'يونيو','fr'=>'Juin','es'=>'Junio'],
    'st.mon_7'  => ['de'=>'Juli','en'=>'July','tr'=>'Temmuz','ru'=>'Июль','ar'=>'يوليو','fr'=>'Juillet','es'=>'Julio'],
    'st.mon_8'  => ['de'=>'August','en'=>'August','tr'=>'Ağustos','ru'=>'Август','ar'=>'أغسطس','fr'=>'Août','es'=>'Agosto'],
    'st.mon_9'  => ['de'=>'September','en'=>'September','tr'=>'Eylül','ru'=>'Сентябрь','ar'=>'سبتمبر','fr'=>'Septembre','es'=>'Septiembre'],
    'st.mon_10' => ['de'=>'Oktober','en'=>'October','tr'=>'Ekim','ru'=>'Октябрь','ar'=>'أكتوبر','fr'=>'Octobre','es'=>'Octubre'],
    'st.mon_11' => ['de'=>'November','en'=>'November','tr'=>'Kasım','ru'=>'Ноябрь','ar'=>'نوفمبر','fr'=>'Novembre','es'=>'Noviembre'],
    'st.mon_12' => ['de'=>'Dezember','en'=>'December','tr'=>'Aralık','ru'=>'Декабрь','ar'=>'ديسمبر','fr'=>'Décembre','es'=>'Diciembre'],
    // Wochentage (Kurzform)
    'st.wd_1' => ['de'=>'Mo','en'=>'Mon','tr'=>'Pzt','ru'=>'Пн','ar'=>'إثن','fr'=>'Lun','es'=>'Lun'],
    'st.wd_2' => ['de'=>'Di','en'=>'Tue','tr'=>'Sal','ru'=>'Вт','ar'=>'ثلث','fr'=>'Mar','es'=>'Mar'],
    'st.wd_3' => ['de'=>'Mi','en'=>'Wed','tr'=>'Çar','ru'=>'Ср','ar'=>'أرب','fr'=>'Mer','es'=>'Mié'],
    'st.wd_4' => ['de'=>'Do','en'=>'Thu','tr'=>'Per','ru'=>'Чт','ar'=>'خمس','fr'=>'Jeu','es'=>'Jue'],
    'st.wd_5' => ['de'=>'Fr','en'=>'Fri','tr'=>'Cum','ru'=>'Пт','ar'=>'جمع','fr'=>'Ven','es'=>'Vie'],
    'st.wd_6' => ['de'=>'Sa','en'=>'Sat','tr'=>'Cmt','ru'=>'Сб','ar'=>'سبت','fr'=>'Sam','es'=>'Sáb'],
    'st.wd_7' => ['de'=>'So','en'=>'Sun','tr'=>'Paz','ru'=>'Вс','ar'=>'أحد','fr'=>'Dim','es'=>'Dom'],
]);

dash_head('Mein Stundenplan');
?>
<style>
  /* Seiten-spezifisch: Monats-Navigation + Filter + Event-Karten */
  .month-bar{background:#fff;border:1.5px solid var(--rule);border-radius:var(--r);padding:18px 22px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;box-shadow:var(--shadow-1)}
  .month-nav{display:flex;align-items:center;gap:8px}
  .month-nav a, .month-nav span.current{display:inline-flex;align-items:center;justify-content:center;height:46px;padding:0 16px;background:#fff;border:1.5px solid var(--slate-200);border-radius:99px;color:var(--slate-700);text-decoration:none;font-weight:700;font-size:.95rem;transition:border-color .15s var(--ease),color .15s var(--ease)}
  .month-nav a:hover{border-color:var(--primary);color:var(--primary);text-decoration:none}
  .month-nav span.current{background:var(--primary);color:#fff;border-color:var(--primary);min-width:200px;font-size:1.02rem}
  .month-nav a.today-link{background:var(--accent-50);border-color:var(--accent-100);color:var(--accent-600)}
  .month-nav a.today-link:hover{background:var(--accent);border-color:var(--accent);color:#fff}

  .filter-pills{display:flex;gap:8px;flex-wrap:wrap}
  .pill{display:inline-flex;align-items:center;gap:7px;padding:11px 18px;background:#fff;border:1.5px solid var(--slate-200);border-radius:99px;color:var(--slate-700);text-decoration:none;font-size:.92rem;font-weight:700;transition:background .15s var(--ease),color .15s var(--ease),border-color .15s var(--ease);min-height:46px}
  .pill:hover{background:var(--primary-50);color:var(--primary);border-color:var(--primary-100);text-decoration:none}
  .pill .count{display:inline-grid;place-items:center;min-width:22px;height:22px;padding:0 7px;background:var(--slate-100);color:var(--slate-600);border-radius:99px;font-size:.78rem;font-weight:700}
  .pill.active{background:var(--primary);color:#fff;border-color:var(--primary)}
  .pill.active .count{background:rgba(255,255,255,.25);color:#fff}

  /* Tagesgruppe */
  .day{display:flex;flex-direction:column;gap:12px}
  .day-head{display:flex;align-items:baseline;gap:14px;padding:18px 4px 6px;border-bottom:1.5px solid var(--rule);flex-wrap:wrap}
  .day-head h3{margin:0;font-size:1.1rem;color:var(--slate-900);font-weight:700;letter-spacing:-.005em}
  .day-head .day-sub{font-size:.92rem;color:var(--slate-500)}
  .day-head .today-badge{display:inline-flex;align-items:center;padding:5px 12px;background:var(--accent);color:#fff;border-radius:99px;font-size:.78rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;margin-left:6px}

  /* Event-Karten — groß und klar */
  .event{display:grid;grid-template-columns:96px 1fr auto;gap:20px;align-items:center;background:#fff;border:1.5px solid var(--rule);border-radius:var(--r);padding:20px 22px;transition:border-color .15s var(--ease),box-shadow .15s var(--ease)}
  .event:hover{border-color:var(--primary-100);box-shadow:var(--shadow-2)}
  .ev-time{display:flex;flex-direction:column;align-items:center;justify-content:center;background:var(--slate-50);border:1.5px solid var(--slate-200);border-radius:var(--r-sm);padding:12px 8px;text-align:center;line-height:1}
  .ev-time b{font-size:1.3rem;color:var(--slate-900);font-weight:800;letter-spacing:-.02em}
  .ev-time span{font-size:.74rem;color:var(--slate-500);margin-top:4px;font-weight:600}
  .event.today .ev-time{background:var(--accent);border-color:var(--accent)}
  .event.today .ev-time b, .event.today .ev-time span{color:#fff}
  .ev-info{display:flex;flex-direction:column;gap:6px;min-width:0}
  .ev-info b.t{font-size:1.08rem;color:var(--slate-900);font-weight:700;line-height:1.3}
  .ev-info .ev-sub{color:var(--slate-600);font-size:.92rem;line-height:1.45}
  .ev-info .ev-meta{font-size:.9rem;color:var(--slate-600);display:flex;flex-wrap:wrap;gap:6px 16px;align-items:center;margin-top:2px}
  .ev-info .ev-meta span{display:inline-flex;align-items:center;gap:6px}
  .ev-info .ev-meta svg{width:14px;height:14px;color:var(--slate-400);flex:none}
  .ev-tag{display:inline-flex;align-items:center;padding:8px 16px;border-radius:99px;font-size:.88rem;font-weight:700;white-space:nowrap;align-self:flex-start}
  .ev-tag.t-prax{background:var(--accent-50);color:var(--accent-600)}
  .ev-tag.t-theo{background:var(--primary-50);color:var(--primary)}
  .ev-tag.t-pruef{background:var(--success-50);color:var(--success)}
  @media (max-width:680px){
    .event{grid-template-columns:80px 1fr;gap:14px;padding:16px}
    .ev-tag{grid-column:2;justify-self:start;margin-top:-2px}
  }

  @media print{
    .topbar,.sidebar,.month-bar,.actions,.help{display:none !important}
    .shell{grid-template-columns:1fr}
    body{background:#fff}
    .event{break-inside:avoid;border:1px solid #999}
  }
</style>
<?php
dash_topbar($currentUser);
dash_sidebar_open($currentUser, 'schedule');
?>

<!-- Seitenkopf -->
<div class="page-head">
  <div class="pt">
    <h1 data-i18n="st.page_h1">Mein Stundenplan</h1>
    <p data-i18n="st.page_lead">Hier sehen Sie alle Ihre Termine — Theorie, Praxis und Prüfungen. Klicken Sie unten auf einen Monat, um zwischen den Zeiträumen zu wechseln.</p>
  </div>
  <div class="actions">
    <a class="btn" href="javascript:window.print()" title="Drucken" data-i18n-attr="title:st.btn_print">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
      <span data-i18n="st.btn_print">Drucken</span>
    </a>
    <a class="btn btn-acc" href="stundenplan.php?export=ics" title="In Outlook / Google Kalender importieren">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
      <span data-i18n="st.btn_ics">In Kalender speichern</span>
    </a>
  </div>
</div>

<!-- Monats-Navigation + Filter -->
<div class="month-bar">
  <div class="month-nav" data-i18n-attr="aria-label:st.aria_monthnav" aria-label="Monatsnavigation">
    <a href="?ym=<?= e($prevMonth) ?>&type=<?= e($filter) ?>" data-i18n-attr="aria-label:st.aria_prev" aria-label="Vorheriger Monat">←</a>
    <span class="current"><span data-i18n="st.mon_<?= $monthSel ?>"><?= e($monthLabels[$monthSel]) ?></span> <?= $yearSel ?></span>
    <a href="?ym=<?= e($nextMonth) ?>&type=<?= e($filter) ?>" data-i18n-attr="aria-label:st.aria_next" aria-label="Nächster Monat">→</a>
    <a class="today-link" href="?ym=<?= e(date('Y-m')) ?>&type=<?= e($filter) ?>" data-i18n="st.today">Heute</a>
  </div>
  <div class="filter-pills" role="group" data-i18n-attr="aria-label:st.aria_filter" aria-label="Termin-Filter">
    <a class="pill <?= $filter === 'all' ? 'active' : '' ?>"      href="?ym=<?= e($ym) ?>&type=all"><span data-i18n="st.filter_all">Alle</span> <span class="count"><?= $totalCountByType['all'] ?></span></a>
    <a class="pill <?= $filter === 'theory' ? 'active' : '' ?>"   href="?ym=<?= e($ym) ?>&type=theory"><span data-i18n="st.tag_theory">Theorie</span> <span class="count"><?= $totalCountByType['theory'] ?></span></a>
    <a class="pill <?= $filter === 'practice' ? 'active' : '' ?>" href="?ym=<?= e($ym) ?>&type=practice"><span data-i18n="st.tag_practice">Praxis</span> <span class="count"><?= $totalCountByType['practice'] ?></span></a>
    <a class="pill <?= $filter === 'exam' ? 'active' : '' ?>"     href="?ym=<?= e($ym) ?>&type=exam"><span data-i18n="st.tag_exam">Prüfung</span> <span class="count"><?= $totalCountByType['exam'] ?></span></a>
  </div>
</div>

<!-- Tagesgruppen oder Empty State -->
<?php if (empty($byDate)): ?>
  <div class="empty">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
    <b data-i18n="st.empty_h">Keine Termine in diesem Monat</b>
    <p>
      <?php if ($totalCountByType['all'] === 0 && $filter === 'all'): ?>
        <span data-i18n-html="st.empty_all_html">Für diesen Monat sind keine Termine eingetragen. Wechseln Sie zu einem anderen Monat oder <a href="booking.php">buchen Sie eine Schulung</a>.</span>
      <?php else: ?>
        <span data-i18n="st.empty_filter_html">Mit diesem Filter sind keine Termine sichtbar.</span> <a href="?ym=<?= e($ym) ?>&type=all" data-i18n="st.empty_filter_link">Alle Termine anzeigen</a>.
      <?php endif; ?>
    </p>
  </div>
<?php else: ?>
  <style>
    /* Kompakte Agenda-Liste — alles auf einen Blick */
    .ag-summary{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:2px 2px 12px;color:var(--slate-600);font-size:.92rem;font-weight:600}
    .agenda{background:#fff;border:1.5px solid var(--rule);border-radius:var(--r);overflow:hidden;box-shadow:var(--shadow-1)}
    .ag-row{display:grid;grid-template-columns:108px 116px 1fr auto;gap:18px;align-items:center;padding:13px 20px;border-bottom:1px solid var(--rule);transition:background .12s var(--ease)}
    .ag-row:last-child{border-bottom:0}
    .ag-row:hover{background:var(--slate-50)}
    .ag-row.today{background:var(--accent-50)}
    .ag-date{display:flex;align-items:center;gap:8px;white-space:nowrap;flex-wrap:wrap}
    .ag-date .wd{color:var(--slate-500);font-weight:700;font-size:.76rem;text-transform:uppercase;letter-spacing:.03em}
    .ag-date .dt{color:var(--slate-900);font-weight:800;font-size:.98rem;letter-spacing:-.01em}
    .ag-date .ag-today{display:inline-flex;align-items:center;padding:2px 8px;background:var(--accent);color:#fff;border-radius:99px;font-size:.62rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em}
    .ag-time{font-variant-numeric:tabular-nums;color:var(--slate-700);font-size:.92rem;font-weight:700;white-space:nowrap}
    .ag-time .ag-mute{color:var(--slate-400);font-weight:600;font-style:italic}
    .ag-title{min-width:0}
    .ag-title b{display:block;font-size:.98rem;color:var(--slate-900);font-weight:700;line-height:1.3;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .ag-title .ag-meta{display:block;color:var(--slate-500);font-size:.82rem;line-height:1.4;margin-top:1px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .ag-tag{display:inline-flex;align-items:center;gap:7px;padding:6px 13px;border-radius:99px;font-size:.82rem;font-weight:700;white-space:nowrap}
    .ag-tag::before{content:"";width:8px;height:8px;border-radius:50%;background:currentColor}
    .ag-tag.t-theo{background:var(--primary-50);color:var(--primary)}
    .ag-tag.t-prax{background:var(--accent-50);color:var(--accent-600)}
    .ag-tag.t-pruef{background:var(--success-50);color:var(--success)}
    @media (max-width:680px){
      .ag-row{grid-template-columns:1fr auto;gap:5px 12px;padding:12px 15px}
      .ag-date{grid-column:1;grid-row:1}
      .ag-tag{grid-column:2;grid-row:1;justify-self:end}
      .ag-time{grid-column:1;grid-row:2;font-size:.86rem}
      .ag-title{grid-column:1 / -1;grid-row:3}
      .ag-title b{white-space:normal}
    }
    @media print{
      .ag-row{break-inside:avoid}
      .ag-row:hover,.ag-row.today{background:#fff}
    }
  </style>

  <?php
    $shownTotal = 0; foreach ($byDate as $de) { $shownTotal += count($de); }
    $monthName = $monthLabels[$monthSel] ?? '';
  ?>
  <div class="ag-summary">
    <span><b style="color:var(--slate-900)"><?= $shownTotal ?></b>
      <span data-i18n="<?= $shownTotal === 1 ? 'st.count_one' : 'st.count_more' ?>"><?= $shownTotal === 1 ? 'Termin' : 'Termine' ?></span>
      · <span data-i18n="st.mon_<?= $monthSel ?>"><?= e($monthName) ?></span> <?= $yearSel ?></span>
  </div>

  <div class="agenda" role="list">
    <?php foreach ($byDate as $date => $dayEvents):
      $ts = strtotime((string)$date);
      $weekdayIdx = (int)date('N', $ts);
      $weekdays = ['Mo','Di','Mi','Do','Fr','Sa','So'];
      $weekday = $weekdays[$weekdayIdx - 1];
      $isToday = ($date === $today);
      $firstOfDay = true;
      foreach ($dayEvents as $ev):
        $tagClass = 't-prax'; $tagLabel = 'Praxis'; $tagKey = 'st.tag_practice';
        if ($ev['event_type'] === 'theory') { $tagClass = 't-theo'; $tagLabel = 'Theorie'; $tagKey = 'st.tag_theory'; }
        elseif ($ev['event_type'] === 'exam') { $tagClass = 't-pruef'; $tagLabel = 'Prüfung'; $tagKey = 'st.tag_exam'; }
    ?>
      <div class="ag-row<?= $isToday ? ' today' : '' ?>" role="listitem">
        <div class="ag-date">
          <?php if ($firstOfDay): ?>
            <span class="wd" data-i18n="st.wd_<?= $weekdayIdx ?>"><?= e($weekday) ?></span>
            <span class="dt"><?= e(date('d.m.', $ts)) ?></span>
            <?php if ($isToday): ?><span class="ag-today" data-i18n="st.today">Heute</span><?php endif; ?>
          <?php endif; ?>
        </div>
        <div class="ag-time">
          <?php if (!empty($ev['start_time'])): ?>
            <?= e(fmtTime($ev['start_time'])) ?><?php if (!empty($ev['end_time'])): ?>–<?= e(fmtTime($ev['end_time'])) ?><?php endif; ?>
          <?php else: ?>
            <span class="ag-mute" data-i18n="st.allday">ganztägig</span>
          <?php endif; ?>
        </div>
        <div class="ag-title">
          <b><?= e($ev['title']) ?></b>
          <?php
            $meta = [];
            if (!empty($ev['subtitle']))  $meta[] = e($ev['subtitle']);
            if (!empty($ev['location']))  $meta[] = '📍 ' . e($ev['location']);
            if (!empty($ev['module_id'])) $meta[] = '<span data-i18n="st.module">Modul</span> ' . e($ev['module_id']);
          ?>
          <?php if ($meta): ?><span class="ag-meta"><?= implode(' · ', $meta) ?></span><?php endif; ?>
        </div>
        <span class="ag-tag <?= $tagClass ?>" data-i18n="<?= $tagKey ?>"><?= e($tagLabel) ?></span>
      </div>
    <?php $firstOfDay = false; endforeach; ?>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="notice n-info">
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
  <div>
    <b data-i18n="st.notice_h">Termin verschoben oder krank?</b>
    <span data-i18n="st.notice_p">Termine werden von Ihren Ausbildern eingetragen. Bei Verschiebungen oder wenn Sie nicht kommen können, rufen Sie uns bitte an oder schreiben eine E-Mail.</span>
  </div>
</div>

<?php dash_help_close(); ?>
