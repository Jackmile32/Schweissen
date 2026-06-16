<?php
// =====================================================================
// dashboard.php — Teilnehmer-Dashboard (vereinfacht & freundlich)
// Zielgruppe: Menschen, die wenig mit Computern arbeiten.
// Prinzipien: viel Weißraum · große Texte · einfache Sprache · klare Icons
// Read-only — Mutationen passieren auf separaten Seiten/zukünftig Admin
// =====================================================================
$REQUIRED_USER_TYPE = 'participant';
require __DIR__ . '/auth_check.php';
require __DIR__ . '/_helpers.php';

$uid = (int)$currentUser['id'];

// ---------- Module + Enrollments (alle Sprach-Spalten für i18n) ----------
$stmt = $pdo->prepare(
    'SELECT m.id, m.iso_code, m.name_de, m.name_en, m.name_tr, m.name_ru, m.name_ar, m.name_fr, m.name_es, m.sort_order,
            e.status, e.progress_percent, e.start_date, e.expected_end_date, e.completed_date
       FROM modules m
       LEFT JOIN enrollments e ON e.module_id = m.id AND e.user_id = ?
       ORDER BY m.sort_order'
);
$stmt->execute([$uid]);
$moduleRows = $stmt->fetchAll();

// Aktuelles Hauptmodul (Erstes "active" ohne M6)
$currentModule = null;
$activeCount = 0;
foreach ($moduleRows as $r) {
    if ($r['status'] === 'active') {
        $activeCount++;
        if (!$currentModule && $r['id'] !== 'M6') $currentModule = $r;
    }
}
if (!$currentModule) {
    foreach ($moduleRows as $r) {
        if ($r['status'] === 'active') { $currentModule = $r; break; }
    }
}

// Gesamtfortschritt über alle Module (für großen Kreis-Indikator)
$totalPct = 0;
$cnt = 0;
foreach ($moduleRows as $r) {
    if ($r['status'] === 'completed') { $totalPct += 100; $cnt++; }
    elseif ($r['status'] === 'active')  { $totalPct += (int)$r['progress_percent']; $cnt++; }
}
$overallProgress = $cnt > 0 ? (int)round($totalPct / $cnt) : 0;

$completedCount = count(array_filter($moduleRows, fn($r) => $r['status'] === 'completed'));

// ---------- Nächste Termine (max 3) ----------
$stmt = $pdo->prepare(
    'SELECT * FROM events
      WHERE user_id = ? AND event_date >= CURDATE()
      ORDER BY event_date ASC, start_time ASC
      LIMIT 3'
);
$stmt->execute([$uid]);
$events = $stmt->fetchAll();
$nextEvent = $events[0] ?? null;

// ---------- Anzahl Materialien (aktiv + public) ----------
$activeModIds = array_values(array_filter(array_map(fn($r) => $r['status'] === 'active' ? $r['id'] : null, $moduleRows)));
if ($activeModIds) {
    $in = implode(',', array_fill(0, count($activeModIds), '?'));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM materials WHERE is_public = 1 OR module_id IN ($in)");
    $stmt->execute($activeModIds);
} else {
    $stmt = $pdo->query('SELECT COUNT(*) FROM materials WHERE is_public = 1');
}
$materialsCount = (int)$stmt->fetchColumn();

// ---------- Zertifikate ----------
$stmt = $pdo->prepare('SELECT * FROM certificates WHERE user_id = ? ORDER BY status, issued_date DESC LIMIT 4');
$stmt->execute([$uid]);
$certs = $stmt->fetchAll();
$stmt = $pdo->prepare("SELECT COUNT(*) FROM certificates WHERE user_id = ? AND status = 'issued'");
$stmt->execute([$uid]);
$certsIssued = (int)$stmt->fetchColumn();

$showSeededMsg = !empty($_GET['seeded']);

// Greeting nach Tageszeit (Default-DE; JS überschreibt via data-i18n)
$hour = (int)date('H');
if     ($hour < 11) { $greeting = 'Guten Morgen';  $greetingKey = 'dsh.greet_morning'; }
elseif ($hour < 17) { $greeting = 'Hallo';         $greetingKey = 'dsh.greet_hello'; }
else                { $greeting = 'Guten Abend';   $greetingKey = 'dsh.greet_evening'; }

require __DIR__ . '/_dashboard_shell.php';

// ============== i18n: Seiten-eigene Übersetzungen ==============
dash_i18n_add([
    'dsh.greet_morning'   => ['de'=>'Guten Morgen','en'=>'Good morning','tr'=>'Günaydın','ru'=>'Доброе утро','ar'=>'صباح الخير','fr'=>'Bonjour','es'=>'Buenos días'],
    'dsh.greet_hello'     => ['de'=>'Hallo','en'=>'Hello','tr'=>'Merhaba','ru'=>'Здравствуйте','ar'=>'مرحبا','fr'=>'Bonjour','es'=>'Hola'],
    'dsh.greet_evening'   => ['de'=>'Guten Abend','en'=>'Good evening','tr'=>'İyi akşamlar','ru'=>'Добрый вечер','ar'=>'مساء الخير','fr'=>'Bonsoir','es'=>'Buenas noches'],
    'dsh.lead_today'      => ['de'=>'Sie haben <strong>heute</strong> einen Termin. Viel Erfolg!','en'=>'You have an appointment <strong>today</strong>. Good luck!','tr'=>'<strong>Bugün</strong> bir randevunuz var. Başarılar!','ru'=>'У вас <strong>сегодня</strong> назначен срок. Удачи!','ar'=>'لديك موعد <strong>اليوم</strong>. حظاً موفقاً!','fr'=>'Vous avez un rendez-vous <strong>aujourd\'hui</strong>. Bonne chance !','es'=>'Tiene una cita <strong>hoy</strong>. ¡Mucho éxito!'],
    'dsh.lead_tomorrow'   => ['de'=>'Ihr nächster Termin ist <strong>morgen</strong>. Schauen Sie sich gerne den Stundenplan an.','en'=>'Your next appointment is <strong>tomorrow</strong>. Feel free to check the schedule.','tr'=>'Sıradaki randevunuz <strong>yarın</strong>. Programa göz atabilirsiniz.','ru'=>'Ваша следующая встреча — <strong>завтра</strong>. Загляните в расписание.','ar'=>'موعدك التالي <strong>غداً</strong>. ألقِ نظرة على الجدول.','fr'=>'Votre prochain rendez-vous est <strong>demain</strong>. Consultez l\'emploi du temps.','es'=>'Su próxima cita es <strong>mañana</strong>. Revise el horario.'],
    'dsh.lead_back'       => ['de'=>'Schön, dass Sie wieder da sind. Schauen Sie sich Ihre Module an oder werfen Sie einen Blick in den Stundenplan.','en'=>'Welcome back. Check your modules or take a look at your schedule.','tr'=>'Tekrar hoş geldiniz. Modüllerinize bakın veya programa göz atın.','ru'=>'С возвращением. Посмотрите ваши модули или загляните в расписание.','ar'=>'مرحباً بعودتك. اطّلع على وحداتك أو ألقِ نظرة على الجدول.','fr'=>'Heureux de vous revoir. Consultez vos modules ou votre emploi du temps.','es'=>'Bienvenido de nuevo. Revise sus módulos o consulte su horario.'],
    'dsh.lead_first'      => ['de'=>'Schön, dass Sie da sind! Buchen Sie hier Ihre erste Schulung, um zu starten.','en'=>'Welcome! Book your first training here to get started.','tr'=>'Hoş geldiniz! Başlamak için ilk eğitiminizi buradan rezerve edin.','ru'=>'Добро пожаловать! Забронируйте свой первый курс здесь, чтобы начать.','ar'=>'مرحباً بك! احجز أول تدريب لك من هنا للبدء.','fr'=>'Bienvenue ! Réservez votre première formation ici pour commencer.','es'=>'¡Bienvenido! Reserve aquí su primera formación para comenzar.'],
    'dsh.cta_next'        => ['de'=>'Nächster Termin','en'=>'Next appointment','tr'=>'Sıradaki randevu','ru'=>'Следующая встреча','ar'=>'الموعد القادم','fr'=>'Prochain rendez-vous','es'=>'Próxima cita'],
    'dsh.cta_book'        => ['de'=>'Schulung buchen','en'=>'Book training','tr'=>'Eğitim rezerve et','ru'=>'Записаться на обучение','ar'=>'حجز تدريب','fr'=>'Réserver une formation','es'=>'Reservar formación'],
    'dsh.seeded_h'        => ['de'=>'Beispiel-Daten geladen','en'=>'Demo data loaded','tr'=>'Örnek veriler yüklendi','ru'=>'Загружены примеры данных','ar'=>'تم تحميل بيانات تجريبية','fr'=>'Données de démonstration chargées','es'=>'Datos de demostración cargados'],
    'dsh.seeded_p'        => ['de'=>'So sieht Ihr Bereich aus, wenn Sie eine Schulung machen. Sie sehen jetzt einen Demo-Stand.','en'=>'This is how your area looks when you take a training. You\'re viewing a demo state.','tr'=>'Bir eğitim aldığınızda alanınız böyle görünür. Şu anda demo durumundasınız.','ru'=>'Так будет выглядеть ваш раздел, когда вы пройдёте обучение. Сейчас это демо.','ar'=>'هكذا تبدو منطقتك عند الالتحاق بدورة تدريبية. أنت ترى عرضاً توضيحياً الآن.','fr'=>'Voilà à quoi ressemble votre espace lors d\'une formation. Vous voyez une démo.','es'=>'Así se ve su área cuando hace una formación. Está viendo una demostración.'],
    'dsh.empty_h'         => ['de'=>'Sie haben noch keine Schulung gebucht','en'=>'You haven\'t booked a training yet','tr'=>'Henüz eğitim rezerve etmediniz','ru'=>'Вы ещё не записались на обучение','ar'=>'لم تحجز تدريباً بعد','fr'=>'Vous n\'avez pas encore réservé de formation','es'=>'Aún no ha reservado ninguna formación'],
    'dsh.empty_p_html'    => ['de'=>'<a href="booking.php">Hier können Sie eine Schulung buchen</a> — oder zum Ausprobieren <a href="seed_demo.php">Beispiel-Daten laden</a>.','en'=>'<a href="booking.php">Book a training here</a> — or <a href="seed_demo.php">load demo data</a> to try it out.','tr'=>'<a href="booking.php">Burada bir eğitim rezerve edebilirsiniz</a> — veya denemek için <a href="seed_demo.php">örnek veri yükleyin</a>.','ru'=>'<a href="booking.php">Запишитесь на обучение</a> — или <a href="seed_demo.php">загрузите пример данных</a>, чтобы попробовать.','ar'=>'<a href="booking.php">احجز تدريباً من هنا</a> — أو <a href="seed_demo.php">حمّل بيانات تجريبية</a> للتجربة.','fr'=>'<a href="booking.php">Réservez une formation ici</a> — ou <a href="seed_demo.php">chargez des données de démo</a> pour essayer.','es'=>'<a href="booking.php">Reserve aquí una formación</a> — o <a href="seed_demo.php">cargue datos de demo</a> para probar.'],
    // Quick-Cards
    'dsh.qc_schedule_h'   => ['de'=>'Mein Stundenplan','en'=>'My Schedule','tr'=>'Ders Programım','ru'=>'Моё расписание','ar'=>'جدولي','fr'=>'Mon emploi du temps','es'=>'Mi horario'],
    'dsh.qc_schedule_p'   => ['de'=>'Wann finden meine Schulungen statt?','en'=>'When are my trainings?','tr'=>'Eğitimlerim ne zaman?','ru'=>'Когда у меня обучение?','ar'=>'متى تتم تدريباتي؟','fr'=>'Quand ont lieu mes formations ?','es'=>'¿Cuándo son mis formaciones?'],
    'dsh.qc_mat_h'        => ['de'=>'Lernmaterial','en'=>'Learning Materials','tr'=>'Öğrenme Materyali','ru'=>'Учебные материалы','ar'=>'مواد التعلم','fr'=>'Matériel d\'apprentissage','es'=>'Material de estudio'],
    'dsh.qc_mat_p'        => ['de'=>'Skripte, Übungen und Anleitungen zum Herunterladen.','en'=>'Scripts, exercises and guides to download.','tr'=>'İndirilebilir dokümanlar, alıştırmalar ve kılavuzlar.','ru'=>'Конспекты, упражнения и инструкции для скачивания.','ar'=>'مذكرات وتمارين وأدلة قابلة للتنزيل.','fr'=>'Cours, exercices et guides à télécharger.','es'=>'Apuntes, ejercicios y guías para descargar.'],
    'dsh.qc_certs_h'      => ['de'=>'Meine Zertifikate','en'=>'My Certificates','tr'=>'Sertifikalarım','ru'=>'Мои сертификаты','ar'=>'شهاداتي','fr'=>'Mes certificats','es'=>'Mis certificados'],
    'dsh.qc_certs_p'      => ['de'=>'Ihre Prüfungen und ausgestellten Nachweise.','en'=>'Your exams and issued certificates.','tr'=>'Sınavlarınız ve verilen belgeleriniz.','ru'=>'Ваши экзамены и выданные сертификаты.','ar'=>'اختباراتك والشهادات الصادرة.','fr'=>'Vos examens et attestations délivrées.','es'=>'Sus exámenes y certificados emitidos.'],
    'dsh.no_events'       => ['de'=>'Keine Termine','en'=>'No appointments','tr'=>'Randevu yok','ru'=>'Нет встреч','ar'=>'لا توجد مواعيد','fr'=>'Pas de rendez-vous','es'=>'Sin citas'],
    // Module-Sektion
    'dsh.modules_h'       => ['de'=>'Meine Module','en'=>'My Modules','tr'=>'Modüllerim','ru'=>'Мои модули','ar'=>'وحداتي','fr'=>'Mes modules','es'=>'Mis módulos'],
    'dsh.module_done'     => ['de'=>'✓ Fertig','en'=>'✓ Done','tr'=>'✓ Tamamlandı','ru'=>'✓ Готово','ar'=>'✓ تم','fr'=>'✓ Terminé','es'=>'✓ Hecho'],
    'dsh.module_active'   => ['de'=>'▶ Läuft','en'=>'▶ Active','tr'=>'▶ Devam ediyor','ru'=>'▶ Идёт','ar'=>'▶ نشط','fr'=>'▶ En cours','es'=>'▶ Activo'],
    'dsh.module_planned'  => ['de'=>'Geplant','en'=>'Planned','tr'=>'Planlandı','ru'=>'Запланировано','ar'=>'مخطط','fr'=>'Planifié','es'=>'Planificado'],
    'dsh.mod_completed'   => ['de'=>'Abgeschlossen','en'=>'Completed','tr'=>'Tamamlandı','ru'=>'Завершено','ar'=>'مكتمل','fr'=>'Achevé','es'=>'Completado'],
    'dsh.mod_progress'    => ['de'=>'Fortschritt','en'=>'Progress','tr'=>'İlerleme','ru'=>'Прогресс','ar'=>'التقدم','fr'=>'Progression','es'=>'Progreso'],
    'dsh.mod_notstarted'  => ['de'=>'Noch nicht begonnen','en'=>'Not yet started','tr'=>'Henüz başlanmadı','ru'=>'Ещё не начато','ar'=>'لم يبدأ بعد','fr'=>'Pas encore commencé','es'=>'Aún no iniciado'],
    // Termine
    'dsh.events_h'        => ['de'=>'Nächste Termine','en'=>'Upcoming Appointments','tr'=>'Sıradaki Randevular','ru'=>'Ближайшие встречи','ar'=>'المواعيد القادمة','fr'=>'Prochains rendez-vous','es'=>'Próximas citas'],
    'dsh.events_more'     => ['de'=>'Alle anzeigen','en'=>'Show all','tr'=>'Tümünü göster','ru'=>'Показать все','ar'=>'عرض الكل','fr'=>'Tout afficher','es'=>'Ver todos'],
    'dsh.events_empty_h'  => ['de'=>'Sie haben gerade keine Termine','en'=>'You have no appointments right now','tr'=>'Şu anda randevunuz yok','ru'=>'У вас сейчас нет встреч','ar'=>'لا توجد مواعيد حالياً','fr'=>'Vous n\'avez pas de rendez-vous','es'=>'No tiene citas en este momento'],
    'dsh.events_empty_p'  => ['de'=>'Sobald eine Schulung gebucht ist, sehen Sie Ihre Termine hier.','en'=>'As soon as a training is booked, your appointments will appear here.','tr'=>'Bir eğitim rezerve edildiğinde randevularınız burada görünecek.','ru'=>'Как только обучение будет забронировано, ваши встречи появятся здесь.','ar'=>'بمجرد حجز تدريب، ستظهر مواعيدك هنا.','fr'=>'Dès qu\'une formation sera réservée, vos rendez-vous apparaîtront ici.','es'=>'En cuanto reserve una formación, sus citas aparecerán aquí.'],
    'dsh.ev_tag_practice' => ['de'=>'Praxis','en'=>'Practice','tr'=>'Uygulama','ru'=>'Практика','ar'=>'تطبيق','fr'=>'Pratique','es'=>'Práctica'],
    'dsh.ev_tag_theory'   => ['de'=>'Theorie','en'=>'Theory','tr'=>'Teori','ru'=>'Теория','ar'=>'نظري','fr'=>'Théorie','es'=>'Teoría'],
    'dsh.ev_tag_exam'     => ['de'=>'Prüfung','en'=>'Exam','tr'=>'Sınav','ru'=>'Экзамен','ar'=>'امتحان','fr'=>'Examen','es'=>'Examen'],
    'dsh.ev_oclock'       => ['de'=>'Uhr','en'=>'','tr'=>'','ru'=>'','ar'=>'','fr'=>'h','es'=>''],
    // Zertifikate-Sektion
    'dsh.certs_h'         => ['de'=>'Meine Zertifikate','en'=>'My Certificates','tr'=>'Sertifikalarım','ru'=>'Мои сертификаты','ar'=>'شهاداتي','fr'=>'Mes certificats','es'=>'Mis certificados'],
    'dsh.cert_issued'     => ['de'=>'Ausgestellt:','en'=>'Issued:','tr'=>'Verildi:','ru'=>'Выдан:','ar'=>'صادر بتاريخ:','fr'=>'Délivré :','es'=>'Emitido:'],
    'dsh.cert_pending'    => ['de'=>'In Vorbereitung','en'=>'In preparation','tr'=>'Hazırlanıyor','ru'=>'В подготовке','ar'=>'قيد التحضير','fr'=>'En préparation','es'=>'En preparación'],
    'dsh.cert_download'   => ['de'=>'Herunterladen','en'=>'Download','tr'=>'İndir','ru'=>'Скачать','ar'=>'تنزيل','fr'=>'Télécharger','es'=>'Descargar'],
    'dsh.cert_not_ready'  => ['de'=>'noch nicht fertig','en'=>'not ready yet','tr'=>'henüz hazır değil','ru'=>'ещё не готов','ar'=>'غير جاهز بعد','fr'=>'pas encore prêt','es'=>'aún no listo'],
    // Hero — Modul-Fortschritt
    'dsh.lead_current_t1' => ['de'=>'Sie lernen gerade','en'=>'You are currently learning','tr'=>'Şu anda öğreniyorsunuz','ru'=>'Сейчас вы изучаете','ar'=>'أنت تتعلم حالياً','fr'=>'Vous apprenez actuellement','es'=>'Está aprendiendo actualmente'],
    'dsh.lead_current_t2' => ['de'=>'Ihr Fortschritt:','en'=>'Your progress:','tr'=>'İlerlemeniz:','ru'=>'Ваш прогресс:','ar'=>'تقدمك:','fr'=>'Votre progression :','es'=>'Su progreso:'],
    'dsh.lead_module'     => ['de'=>'Modul','en'=>'Module','tr'=>'Modül','ru'=>'Модуль','ar'=>'الوحدة','fr'=>'Module','es'=>'Módulo'],
    // Plurale & Counts
    'dsh.count_files_one' => ['de'=>'Datei','en'=>'file','tr'=>'dosya','ru'=>'файл','ar'=>'ملف','fr'=>'fichier','es'=>'archivo'],
    'dsh.count_files_more'=> ['de'=>'Dateien','en'=>'files','tr'=>'dosya','ru'=>'файлов','ar'=>'ملفات','fr'=>'fichiers','es'=>'archivos'],
    'dsh.count_certs_one' => ['de'=>'Zertifikat','en'=>'certificate','tr'=>'sertifika','ru'=>'сертификат','ar'=>'شهادة','fr'=>'certificat','es'=>'certificado'],
    'dsh.count_certs_more'=> ['de'=>'Zertifikate','en'=>'certificates','tr'=>'sertifika','ru'=>'сертификатов','ar'=>'شهادات','fr'=>'certificats','es'=>'certificados'],
    // Modul-Zähler
    'dsh.modules_meta'    => ['de'=>'von 6 abgeschlossen','en'=>'of 6 completed','tr'=>'/ 6 tamamlandı','ru'=>'из 6 завершено','ar'=>'من 6 مكتمل','fr'=>'sur 6 terminés','es'=>'de 6 completados'],
    'dsh.modules_running' => ['de'=>'laufen gerade','en'=>'in progress','tr'=>'devam ediyor','ru'=>'идут сейчас','ar'=>'قيد التنفيذ','fr'=>'en cours','es'=>'en curso'],
]);

// ---- Modul-Namen aus DB: alle Sprachen für JS bereitstellen ----
$modNames = [];
foreach ($moduleRows as $m) {
    $modNames[$m['id']] = [
        'de' => $m['name_de'] ?? '',
        'en' => $m['name_en'] ?? ($m['name_de'] ?? ''),
        'tr' => $m['name_tr'] ?? ($m['name_de'] ?? ''),
        'ru' => $m['name_ru'] ?? ($m['name_de'] ?? ''),
        'ar' => $m['name_ar'] ?? ($m['name_de'] ?? ''),
        'fr' => $m['name_fr'] ?? ($m['name_de'] ?? ''),
        'es' => $m['name_es'] ?? ($m['name_de'] ?? ''),
    ];
}

dash_head('Mein Bereich');
?>
<style>
    /* Seiten-spezifisches CSS für dashboard.php
       (Topbar, Sidebar, Notice, Empty, Panel, Help werden vom Shell bereitgestellt) */

    /* ============== Begrüßung — sehr groß und einladend ============== */
    .hello{background:linear-gradient(135deg, var(--primary) 0%, var(--primary-800) 100%);color:#fff;border-radius:var(--r);padding:36px 38px;display:grid;grid-template-columns:1fr auto;gap:24px;align-items:center;box-shadow:var(--shadow-2);position:relative;overflow:hidden}
    .hello::before{content:"";position:absolute;top:-60px;right:-60px;width:320px;height:320px;background:radial-gradient(ellipse, rgba(217,119,6,.35) 0%, transparent 65%);pointer-events:none}
    .hello .h-text{position:relative;z-index:1;max-width:60ch}
    .hello h1{margin:0 0 10px;font-size:clamp(1.6rem,1.5vw + 1rem,2.1rem);font-weight:700;letter-spacing:-.015em;line-height:1.2;color:#fff}
    .hello .lead{margin:0 0 4px;color:rgba(255,255,255,.92);font-size:1.05rem;line-height:1.5}
    .hello .lead a{color:#fff;text-decoration:underline;font-weight:600}
    .hello .next-event{position:relative;z-index:1;display:flex;flex-direction:column;align-items:flex-end;gap:8px;text-align:right}
    .hello .next-event small{font-size:.74rem;color:rgba(255,255,255,.7);letter-spacing:.08em;text-transform:uppercase;font-weight:700}
    .hello .next-event b{font-size:1.1rem;color:#fff;font-weight:700}
    .hello .h-cta{display:inline-flex;align-items:center;gap:9px;padding:13px 22px;background:#fff;color:var(--primary);border-radius:99px;font-size:1rem;font-weight:700;text-decoration:none;transition:transform .15s var(--ease),box-shadow .15s var(--ease)}
    .hello .h-cta:hover{transform:translateY(-1px);box-shadow:0 8px 20px rgba(0,0,0,.18);color:var(--primary);text-decoration:none}
    .hello .h-cta svg{width:16px;height:16px}
    @media (max-width:760px){
      .hello{grid-template-columns:1fr;padding:28px 24px;text-align:left}
      .hello .next-event{align-items:flex-start;text-align:left}
    }

    /* ============== Schnellzugriff — 3 große Karten ============== */
    .quick{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}
    @media (max-width:860px){.quick{grid-template-columns:1fr}}
    .qcard{background:#fff;border:1px solid var(--rule);border-radius:var(--r);padding:24px;text-decoration:none;color:inherit;display:flex;flex-direction:column;gap:14px;transition:transform .15s var(--ease),box-shadow .15s var(--ease),border-color .15s var(--ease);min-height:170px}
    .qcard:hover{transform:translateY(-2px);box-shadow:var(--shadow-3);border-color:var(--primary-100);color:inherit;text-decoration:none}
    .qcard .q-ico{display:grid;place-items:center;width:56px;height:56px;background:var(--primary-50);color:var(--primary);border-radius:14px}
    .qcard .q-ico svg{width:28px;height:28px}
    .qcard.q-acc .q-ico{background:var(--accent-50);color:var(--accent-600)}
    .qcard.q-ok  .q-ico{background:var(--success-50);color:var(--success)}
    .qcard h3{margin:0;font-size:1.15rem;color:var(--slate-900);font-weight:700;letter-spacing:-.005em;line-height:1.25}
    .qcard p{margin:0;color:var(--slate-600);font-size:.95rem;line-height:1.5}
    .qcard .q-foot{display:flex;align-items:center;justify-content:space-between;margin-top:auto;padding-top:10px;border-top:1px dashed var(--slate-200)}
    .qcard .q-foot b{color:var(--slate-900);font-size:.92rem;font-weight:700}
    .qcard .q-foot .arr{color:var(--slate-400);transition:transform .15s var(--ease),color .15s var(--ease)}
    .qcard:hover .q-foot .arr{transform:translateX(4px);color:var(--primary)}
    .qcard .q-foot .arr svg{width:18px;height:18px;display:block}

    /* ============== Meine Module — 6 große bunte Karten ============== */
    .modules{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
    @media (max-width:860px){.modules{grid-template-columns:repeat(2,1fr)}}
    @media (max-width:520px){.modules{grid-template-columns:1fr}}
    .mod{position:relative;background:var(--slate-50);border:1.5px solid var(--slate-200);border-radius:var(--r-sm);padding:18px;display:flex;flex-direction:column;gap:10px;min-height:140px;transition:border-color .15s var(--ease)}
    .mod:hover{border-color:var(--primary-100)}
    .mod .mod-top{display:flex;align-items:flex-start;justify-content:space-between;gap:10px}
    .mod .m-id{display:inline-grid;place-items:center;width:42px;height:42px;background:#fff;border:1.5px solid var(--slate-200);color:var(--slate-700);font-weight:800;border-radius:10px;font-size:.95rem;letter-spacing:-.02em}
    .mod .m-state{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:99px;font-size:.74rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;white-space:nowrap}
    .mod h4{margin:0;font-size:.98rem;color:var(--slate-900);font-weight:700;letter-spacing:-.005em;line-height:1.3}
    .mod .m-iso{font-size:.78rem;color:var(--slate-500)}
    .mod .m-bar{position:relative;height:8px;background:#fff;border:1px solid var(--slate-200);border-radius:99px;overflow:hidden;margin-top:auto}
    .mod .m-bar > i{display:block;height:100%;background:var(--slate-300);border-radius:99px;transition:width .35s var(--ease)}
    .mod .m-pct{display:flex;align-items:center;justify-content:space-between;font-size:.84rem;color:var(--slate-600);font-weight:600}
    .mod .m-pct b{color:var(--slate-900);font-size:.95rem;font-weight:700}

    /* Modul Status-Varianten — VOLLE FARBE für sofortige visuelle Klarheit */
    .mod.s-done{background:#f0fdf4;border-color:var(--success-100)}
    .mod.s-done .m-id{background:var(--success);color:#fff;border-color:var(--success)}
    .mod.s-done .m-state{background:var(--success);color:#fff}
    .mod.s-done .m-bar > i{background:var(--success);width:100% !important}
    .mod.s-done .m-pct b{color:var(--success)}

    .mod.s-active{background:#eff6ff;border-color:var(--primary-100)}
    .mod.s-active .m-id{background:var(--primary);color:#fff;border-color:var(--primary)}
    .mod.s-active .m-state{background:var(--primary);color:#fff}
    .mod.s-active .m-bar > i{background:var(--primary)}
    .mod.s-active .m-pct b{color:var(--primary)}

    .mod.s-planned .m-state{background:var(--slate-100);color:var(--slate-600);border:1px solid var(--slate-200)}

    /* ============== Termine — sehr klar, groß ============== */
    .events{display:flex;flex-direction:column;gap:12px}
    .event{display:grid;grid-template-columns:auto 1fr auto;gap:18px;align-items:center;background:var(--slate-50);border:1.5px solid var(--slate-200);border-radius:var(--r-sm);padding:18px 20px;transition:border-color .15s var(--ease),background .15s var(--ease)}
    .event:hover{border-color:var(--primary-100);background:#fff}
    .ev-date{display:flex;flex-direction:column;align-items:center;justify-content:center;width:72px;background:#fff;border:1.5px solid var(--slate-200);border-radius:var(--r-sm);padding:10px 6px;text-align:center;line-height:1}
    .ev-date b{font-size:1.5rem;color:var(--slate-900);font-weight:800;letter-spacing:-.02em}
    .ev-date span{font-size:.7rem;color:var(--slate-500);letter-spacing:.1em;text-transform:uppercase;font-weight:700;margin-top:3px}
    .event.today .ev-date{background:var(--accent);border-color:var(--accent)}
    .event.today .ev-date b, .event.today .ev-date span{color:#fff}
    .ev-info{display:flex;flex-direction:column;gap:6px;min-width:0}
    .ev-info b.t{font-size:1.05rem;color:var(--slate-900);font-weight:700;line-height:1.3}
    .ev-info .ev-meta{font-size:.92rem;color:var(--slate-600);display:flex;flex-wrap:wrap;gap:6px 16px;align-items:center}
    .ev-info .ev-meta span{display:inline-flex;align-items:center;gap:6px}
    .ev-info .ev-meta svg{width:14px;height:14px;color:var(--slate-400);flex:none}
    .ev-tag{display:inline-flex;align-items:center;gap:5px;padding:7px 14px;border-radius:99px;font-size:.82rem;font-weight:700;white-space:nowrap}
    .ev-tag.t-prax{background:var(--accent-50);color:var(--accent-600)}
    .ev-tag.t-theo{background:var(--primary-50);color:var(--primary)}
    .ev-tag.t-pruef{background:var(--success-50);color:var(--success)}
    @media (max-width:600px){
      .event{grid-template-columns:auto 1fr;gap:14px;padding:14px}
      .ev-tag{grid-column:2;justify-self:start;margin-top:-2px}
    }

    /* ============== Zertifikate — als große Karten ============== */
    .certs{display:grid;grid-template-columns:repeat(2,1fr);gap:14px}
    @media (max-width:680px){.certs{grid-template-columns:1fr}}
    .cert{display:flex;align-items:center;gap:16px;padding:18px;background:var(--slate-50);border:1.5px solid var(--slate-200);border-radius:var(--r-sm)}
    .cert .c-ico{flex:none;display:grid;place-items:center;width:56px;height:56px;background:#fff;border:1.5px solid var(--slate-200);border-radius:14px;color:var(--slate-400)}
    .cert .c-ico svg{width:28px;height:28px}
    .cert.valid{background:#f0fdf4;border-color:var(--success-100)}
    .cert.valid .c-ico{background:var(--success-50);border-color:var(--success-100);color:var(--success)}
    .cert .c-info{flex:1;min-width:0}
    .cert .c-info b{display:block;color:var(--slate-900);font-size:1rem;font-weight:700;line-height:1.3;margin-bottom:3px}
    .cert .c-info small{display:block;color:var(--slate-600);font-size:.85rem;line-height:1.4}
    .cert .c-act{display:inline-flex;align-items:center;gap:6px;padding:10px 14px;background:#fff;border:1.5px solid var(--rule);border-radius:99px;color:var(--slate-700);text-decoration:none;font-size:.85rem;font-weight:700;transition:border-color .15s var(--ease),color .15s var(--ease);flex:none}
    .cert .c-act:hover{border-color:var(--primary);color:var(--primary);text-decoration:none}
    .cert .c-act svg{width:14px;height:14px}
    .cert.valid .c-act{background:var(--success);color:#fff;border-color:var(--success)}
    .cert.valid .c-act:hover{background:#166534;border-color:#166534;color:#fff}
    .cert .c-pending{color:var(--slate-500);font-size:.85rem;font-weight:600;font-style:italic}

  </style>
<?php
dash_topbar($currentUser);
dash_sidebar_open($currentUser, 'home');
?>
      <!-- ============== Begrüßung ============== -->
      <section class="hello">
        <div class="h-text">
          <h1><span data-i18n="<?= $greetingKey ?>"><?= e($greeting) ?></span>, <?= e($currentUser['first_name_only'] ?: $currentUser['display_name']) ?>!</h1>
          <p class="lead">
            <?php if ($nextEvent && daysUntil($nextEvent['event_date']) === 0): ?>
              <span data-i18n-html="dsh.lead_today">Sie haben <strong>heute</strong> einen Termin. Viel Erfolg!</span>
            <?php elseif ($nextEvent && daysUntil($nextEvent['event_date']) === 1): ?>
              <span data-i18n-html="dsh.lead_tomorrow">Ihr nächster Termin ist <strong>morgen</strong>. Schauen Sie sich gerne den Stundenplan an.</span>
            <?php elseif ($currentModule): ?>
              <span data-i18n="dsh.lead_current_t1">Sie lernen gerade</span> <strong><span data-i18n="dsh.lead_module">Modul</span> <?= e($currentModule['id']) ?></strong> — <span data-i18n="dsh.lead_current_t2">Ihr Fortschritt:</span> <strong><?= (int)$currentModule['progress_percent'] ?>&nbsp;%</strong>.
            <?php elseif (count(array_filter($moduleRows, fn($r) => $r['status'] !== null)) === 0): ?>
              <span data-i18n="dsh.lead_first">Schön, dass Sie da sind! Buchen Sie hier Ihre erste Schulung, um zu starten.</span>
            <?php else: ?>
              <span data-i18n="dsh.lead_back">Schön, dass Sie wieder da sind. Schauen Sie sich Ihre Module an oder werfen Sie einen Blick in den Stundenplan.</span>
            <?php endif; ?>
          </p>
        </div>
        <?php if ($nextEvent): ?>
        <a href="stundenplan.php" class="h-cta">
          <span><span data-i18n="dsh.cta_next">Nächster Termin</span>: <?= e(fmtTodayLabel($nextEvent['event_date'], $nextEvent['start_time'])) ?></span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
        </a>
        <?php else: ?>
        <a href="booking.php" class="h-cta">
          <span data-i18n="dsh.cta_book">Schulung buchen</span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
        </a>
        <?php endif; ?>
      </section>

      <?php if ($showSeededMsg): ?>
        <div class="notice n-ok" role="status">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
          <div>
            <b data-i18n="dsh.seeded_h">Beispiel-Daten geladen</b>
            <span data-i18n="dsh.seeded_p">So sieht Ihr Bereich aus, wenn Sie eine Schulung machen. Sie sehen jetzt einen Demo-Stand.</span>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($activeCount === 0 && count(array_filter($moduleRows, fn($r)=>$r['status'] !== null)) === 0): ?>
        <div class="notice n-info" role="status">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <div>
            <b data-i18n="dsh.empty_h">Sie haben noch keine Schulung gebucht</b>
            <span data-i18n-html="dsh.empty_p_html"><a href="booking.php">Hier können Sie eine Schulung buchen</a> — oder zum Ausprobieren <a href="seed_demo.php">Beispiel-Daten laden</a>.</span>
          </div>
        </div>
      <?php endif; ?>

      <!-- ============== Schnellzugriff (3 große Karten) ============== -->
      <div class="quick">
        <a class="qcard" href="stundenplan.php">
          <span class="q-ico">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          </span>
          <h3 data-i18n="dsh.qc_schedule_h">Mein Stundenplan</h3>
          <p data-i18n="dsh.qc_schedule_p">Wann finden meine Schulungen statt?</p>
          <div class="q-foot">
            <b><?= $nextEvent ? e(fmtTodayLabel($nextEvent['event_date'], $nextEvent['start_time'])) : '<span data-i18n="dsh.no_events">Keine Termine</span>' ?></b>
            <span class="arr"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg></span>
          </div>
        </a>
        <a class="qcard q-acc" href="lernmaterialien.php">
          <span class="q-ico">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 014 4v14a3 3 0 00-3-3H2z"/><path d="M22 3h-6a4 4 0 00-4 4v14a3 3 0 013-3h7z"/></svg>
          </span>
          <h3 data-i18n="dsh.qc_mat_h">Lernmaterial</h3>
          <p data-i18n="dsh.qc_mat_p">Skripte, Übungen und Anleitungen zum Herunterladen.</p>
          <div class="q-foot">
            <b><?= $materialsCount ?> <span data-i18n="<?= $materialsCount === 1 ? 'dsh.count_files_one' : 'dsh.count_files_more' ?>"><?= $materialsCount === 1 ? 'Datei' : 'Dateien' ?></span></b>
            <span class="arr"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg></span>
          </div>
        </a>
        <a class="qcard q-ok" href="pruefungen.php">
          <span class="q-ico">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
          </span>
          <h3 data-i18n="dsh.qc_certs_h">Meine Zertifikate</h3>
          <p data-i18n="dsh.qc_certs_p">Ihre Prüfungen und ausgestellten Nachweise.</p>
          <div class="q-foot">
            <b><?= $certsIssued ?> <span data-i18n="<?= $certsIssued === 1 ? 'dsh.count_certs_one' : 'dsh.count_certs_more' ?>"><?= $certsIssued === 1 ? 'Zertifikat' : 'Zertifikate' ?></span></b>
            <span class="arr"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg></span>
          </div>
        </a>
      </div>

      <!-- ============== Meine Module ============== -->
      <section class="panel">
        <header class="panel-head">
          <h2>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <span data-i18n="dsh.modules_h">Meine Module</span>
          </h2>
          <span style="color:var(--slate-500);font-size:.92rem"><?= $completedCount ?> <span data-i18n="dsh.modules_meta">von 6 abgeschlossen</span> · <?= $activeCount ?> <span data-i18n="dsh.modules_running">laufen gerade</span></span>
        </header>
        <div class="panel-body">
          <div class="modules">
            <?php foreach ($moduleRows as $m):
              $status = $m['status'] ?? null;
              $pct = (int)$m['progress_percent'];
              if ($status === 'completed') { $cls = 's-done';   $stateLabel = '✓ Fertig';      $stateKey = 'dsh.module_done';    $pctShown = 100;       $pctKey = 'dsh.mod_completed';   $pctLabel = 'Abgeschlossen'; }
              elseif ($status === 'active')  { $cls = 's-active'; $stateLabel = '▶ Läuft';       $stateKey = 'dsh.module_active';  $pctShown = $pct;      $pctKey = 'dsh.mod_progress';    $pctLabel = 'Fortschritt'; }
              else                            { $cls = 's-planned';$stateLabel = 'Geplant';       $stateKey = 'dsh.module_planned'; $pctShown = 0;         $pctKey = 'dsh.mod_notstarted';  $pctLabel = 'Noch nicht begonnen'; }
            ?>
            <div class="mod <?= $cls ?>">
              <div class="mod-top">
                <span class="m-id"><?= e($m['id']) ?></span>
                <span class="m-state" data-i18n="<?= $stateKey ?>"><?= e($stateLabel) ?></span>
              </div>
              <h4 class="mod-name" data-mod-id="<?= e($m['id']) ?>"><?= e($m['name_de']) ?></h4>
              <?php if (!empty($m['iso_code'])): ?>
                <small class="m-iso"><?= e($m['iso_code']) ?></small>
              <?php endif; ?>
              <div class="m-bar"><i style="width:<?= $pctShown ?>%"></i></div>
              <div class="m-pct">
                <span data-i18n="<?= $pctKey ?>"><?= $pctLabel ?></span>
                <b><?= $status === 'planned' || $status === null ? '–' : $pctShown.'%' ?></b>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </section>

      <!-- ============== Nächste Termine ============== -->
      <section class="panel">
        <header class="panel-head">
          <h2>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            <span data-i18n="dsh.events_h">Nächste Termine</span>
          </h2>
          <a class="more" href="stundenplan.php"><span data-i18n="dsh.events_more">Alle anzeigen</span>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
          </a>
        </header>
        <div class="panel-body">
          <?php if (empty($events)): ?>
            <div class="empty">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
              <b data-i18n="dsh.events_empty_h">Sie haben gerade keine Termine</b>
              <p data-i18n="dsh.events_empty_p">Sobald eine Schulung gebucht ist, sehen Sie Ihre Termine hier.</p>
            </div>
          <?php else: ?>
          <div class="events">
            <?php foreach ($events as $ev):
              $tagClass = 't-prax'; $tagLabel = 'Praxis';   $tagKey = 'dsh.ev_tag_practice';
              if ($ev['event_type'] === 'theory') { $tagClass = 't-theo'; $tagLabel = 'Theorie'; $tagKey = 'dsh.ev_tag_theory'; }
              elseif ($ev['event_type'] === 'exam') { $tagClass = 't-pruef'; $tagLabel = 'Prüfung'; $tagKey = 'dsh.ev_tag_exam'; }
              $isToday = daysUntil($ev['event_date']) === 0;
            ?>
            <article class="event<?= $isToday ? ' today' : '' ?>">
              <div class="ev-date">
                <b><?= e(dayNum($ev['event_date'])) ?></b>
                <span><?= e(monthShortDe($ev['event_date'])) ?></span>
              </div>
              <div class="ev-info">
                <b class="t"><?= e($ev['title']) ?></b>
                <div class="ev-meta">
                  <?php if (!empty($ev['start_time'])): ?>
                    <span>
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
                      <?= e(fmtTimeRange($ev['start_time'], $ev['end_time'])) ?> <span data-i18n="dsh.ev_oclock">Uhr</span>
                    </span>
                  <?php endif; ?>
                  <?php if (!empty($ev['location'])): ?>
                    <span>
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 1118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                      <?= e($ev['location']) ?>
                    </span>
                  <?php endif; ?>
                </div>
              </div>
              <span class="ev-tag <?= $tagClass ?>" data-i18n="<?= $tagKey ?>"><?= e($tagLabel) ?></span>
            </article>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </section>

      <!-- ============== Zertifikate ============== -->
      <?php if (!empty($certs)): ?>
      <section class="panel">
        <header class="panel-head">
          <h2>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
            <span data-i18n="dsh.certs_h">Meine Zertifikate</span>
          </h2>
          <a class="more" href="pruefungen.php"><span data-i18n="dsh.events_more">Alle anzeigen</span>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
          </a>
        </header>
        <div class="panel-body">
          <div class="certs">
            <?php foreach ($certs as $c):
              $isIssued = $c['status'] === 'issued';
            ?>
            <div class="cert <?= $isIssued ? 'valid' : '' ?>">
              <span class="c-ico">
                <?php if ($isIssued): ?>
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="9"/></svg>
                <?php else: ?>
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                <?php endif; ?>
              </span>
              <div class="c-info">
                <b><?= e($c['title']) ?></b>
                <small>
                  <?php if ($isIssued): ?>
                    <span data-i18n="dsh.cert_issued">Ausgestellt:</span> <?= e(fmtDate($c['issued_date'])) ?>
                  <?php else: ?>
                    <span data-i18n="dsh.cert_pending">In Vorbereitung</span>
                  <?php endif; ?>
                </small>
              </div>
              <?php if ($isIssued && $c['file_path']): ?>
                <a class="c-act" href="<?= e($c['file_path']) ?>" download>
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
                  <span data-i18n="dsh.cert_download">Herunterladen</span>
                </a>
              <?php else: ?>
                <span class="c-pending" data-i18n="dsh.cert_not_ready">noch nicht fertig</span>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </section>
      <?php endif; ?>

<script>
  /* Modul-Namen aus DB übersetzen — wird vom i18n-Engine getriggert */
  window.MODULE_NAMES = <?= json_encode($modNames, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  (function(){
    function applyModNames(){
      var lang = document.documentElement.lang || 'de';
      document.querySelectorAll('.mod-name[data-mod-id]').forEach(function(el){
        var id = el.getAttribute('data-mod-id');
        var entry = window.MODULE_NAMES[id];
        if (!entry) return;
        el.textContent = entry[lang] || entry.de || el.textContent;
      });
    }
    applyModNames();
    // Bei Sprachwechsel (Click auf [data-lang]) erneut anwenden
    document.addEventListener('click', function(e){
      if (e.target.closest('[data-lang]')) {
        setTimeout(applyModNames, 50);
      }
    });
  })();
</script>

<?php dash_help_close(); ?>
