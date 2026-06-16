<?php
// =====================================================================
// booking.php — Schulungs-Buchung (für beide User-Typen)
// =====================================================================
require __DIR__ . '/auth_check.php';
require __DIR__ . '/_helpers.php';

$uid = (int)$currentUser['id'];
$flash = ''; $flashType = 'ok';

// ---------- POST: Buchung speichern ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $moduleId     = trim((string)($_POST['module_id'] ?? ''));
    $participants = max(1, (int)($_POST['participant_count'] ?? 1));
    $start        = trim((string)($_POST['start_date'] ?? ''));
    $end          = trim((string)($_POST['end_date']   ?? ''));
    $notes        = trim((string)($_POST['notes']      ?? ''));

    if ($moduleId === '') {
        $flash = 'Bitte wählen Sie zuerst eine Schulung aus.'; $flashType = 'error';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM modules WHERE id=?');
        $stmt->execute([$moduleId]);
        if (!$stmt->fetch()) {
            $flash = 'Unbekannte Schulung.'; $flashType = 'error';
        } else {
            if ($currentUser['user_type'] === 'participant') $participants = 1;
            $stmt = $pdo->prepare('INSERT INTO bookings (company_user_id, module_id, participant_count, start_date, end_date, status, notes) VALUES (?,?,?,?,?,?,?)');
            $stmt->execute([
                $uid, $moduleId, $participants,
                $start ?: null, $end ?: null,
                'requested', $notes ?: null
            ]);
            $flash = 'Vielen Dank! Ihre Anfrage ist bei uns eingegangen. Wir melden uns innerhalb von 1–2 Werktagen.'; $flashType = 'ok';
        }
    }
}

// ---------- Modul-Liste ----------
$modules = $pdo->query('SELECT id, iso_code, name_de FROM modules ORDER BY sort_order')->fetchAll();

// ---------- Bestehende Buchungen ----------
$stmt = $pdo->prepare(
    'SELECT b.*, m.name_de AS module_name
       FROM bookings b
       JOIN modules m ON m.id = b.module_id
      WHERE b.company_user_id = ?
      ORDER BY b.created_at DESC
      LIMIT 20'
);
$stmt->execute([$uid]);
$myBookings = $stmt->fetchAll();

$csrf = csrfToken();
$isCompany = $currentUser['user_type'] === 'company';

// Modul-Namen aller Sprachen
$modNames = [];
foreach ($pdo->query('SELECT id, name_de, name_en, name_tr, name_ru, name_ar, name_fr, name_es FROM modules ORDER BY sort_order') as $m) {
    $modNames[$m['id']] = [
        'de'=>$m['name_de']??'','en'=>$m['name_en']??($m['name_de']??''),'tr'=>$m['name_tr']??($m['name_de']??''),
        'ru'=>$m['name_ru']??($m['name_de']??''),'ar'=>$m['name_ar']??($m['name_de']??''),
        'fr'=>$m['name_fr']??($m['name_de']??''),'es'=>$m['name_es']??($m['name_de']??''),
    ];
}

require __DIR__ . '/_dashboard_shell.php';

dash_i18n_add([
    'bk.page_h1'         => ['de'=>'Schulung buchen','en'=>'Book training','tr'=>'Eğitim rezerve et','ru'=>'Записаться на обучение','ar'=>'حجز تدريب','fr'=>'Réserver une formation','es'=>'Reservar formación'],
    'bk.page_lead_html'  => ['de'=>'Wählen Sie eine Schulung aus und füllen Sie das Formular aus. <strong>Wir antworten innerhalb von 1–2 Werktagen</strong> mit der Bestätigung und einem Terminvorschlag.','en'=>'Choose a training and fill out the form. <strong>We reply within 1–2 working days</strong> with confirmation and a proposed date.','tr'=>'Bir eğitim seçin ve formu doldurun. <strong>1–2 iş günü içinde</strong> onay ve tarih önerisiyle yanıtlıyoruz.','ru'=>'Выберите курс и заполните форму. <strong>Мы ответим в течение 1–2 рабочих дней</strong> с подтверждением и предложением даты.','ar'=>'اختر دورة تدريبية واملأ النموذج. <strong>سنرد خلال 1–2 يوم عمل</strong> بالتأكيد واقتراح موعد.','fr'=>'Choisissez une formation et remplissez le formulaire. <strong>Nous répondons sous 1–2 jours ouvrés</strong> avec confirmation et proposition de date.','es'=>'Elija una formación y rellene el formulario. <strong>Respondemos en 1–2 días laborables</strong> con confirmación y propuesta de fecha.'],
    'bk.flash_ok'        => ['de'=>'Anfrage gesendet','en'=>'Request sent','tr'=>'Talep gönderildi','ru'=>'Заявка отправлена','ar'=>'تم إرسال الطلب','fr'=>'Demande envoyée','es'=>'Solicitud enviada'],
    'bk.flash_err'       => ['de'=>'Bitte prüfen','en'=>'Please check','tr'=>'Lütfen kontrol edin','ru'=>'Проверьте, пожалуйста','ar'=>'يرجى التحقق','fr'=>'Veuillez vérifier','es'=>'Por favor revise'],
    'bk.flash_thanks'    => ['de'=>'Vielen Dank! Ihre Anfrage ist bei uns eingegangen. Wir melden uns innerhalb von 1–2 Werktagen.','en'=>'Thank you! Your request has been received. We\'ll get back to you within 1–2 working days.','tr'=>'Teşekkürler! Talebiniz bize ulaştı. 1–2 iş günü içinde size dönüş yapacağız.','ru'=>'Спасибо! Ваша заявка получена. Мы свяжемся с вами в течение 1–2 рабочих дней.','ar'=>'شكراً لك! تم استلام طلبك. سنرد عليك خلال 1–2 يوم عمل.','fr'=>'Merci ! Votre demande a bien été reçue. Nous reviendrons vers vous sous 1–2 jours ouvrés.','es'=>'¡Gracias! Hemos recibido su solicitud. Le responderemos en 1–2 días laborables.'],
    // Form
    'bk.section_h'       => ['de'=>'Neue Schulung anfragen','en'=>'Request new training','tr'=>'Yeni eğitim talep et','ru'=>'Запросить новое обучение','ar'=>'طلب تدريب جديد','fr'=>'Demander une nouvelle formation','es'=>'Solicitar nueva formación'],
    'bk.q1'              => ['de'=>'1. Welche Schulung möchten Sie machen?','en'=>'1. Which training would you like?','tr'=>'1. Hangi eğitimi almak istiyorsunuz?','ru'=>'1. Какое обучение вы хотите пройти?','ar'=>'1. أي تدريب تريد؟','fr'=>'1. Quelle formation souhaitez-vous ?','es'=>'1. ¿Qué formación quiere realizar?'],
    'bk.q_pick_aria'     => ['de'=>'Schulung wählen','en'=>'Choose training','tr'=>'Eğitim seç','ru'=>'Выбрать обучение','ar'=>'اختر التدريب','fr'=>'Choisir la formation','es'=>'Elegir formación'],
    'bk.default_iso'     => ['de'=>'Schweißtechnik · Modul','en'=>'Welding technology · Module','tr'=>'Kaynak teknolojisi · Modül','ru'=>'Сварочная техника · Модуль','ar'=>'تقنية اللحام · وحدة','fr'=>'Technique de soudage · Module','es'=>'Técnica de soldadura · Módulo'],
    'bk.q2'              => ['de'=>'2. Wie viele Teilnehmende?','en'=>'2. How many participants?','tr'=>'2. Kaç katılımcı?','ru'=>'2. Сколько участников?','ar'=>'2. كم عدد المشاركين؟','fr'=>'2. Combien de participants ?','es'=>'2. ¿Cuántos participantes?'],
    'bk.q2_hint'         => ['de'=>'Anzahl der Mitarbeitenden, die geschult werden sollen.','en'=>'Number of employees to be trained.','tr'=>'Eğitilecek çalışan sayısı.','ru'=>'Количество сотрудников для обучения.','ar'=>'عدد الموظفين الذين سيتم تدريبهم.','fr'=>'Nombre d\'employés à former.','es'=>'Número de empleados a formar.'],
    'bk.q3_start'        => ['de'=>'Wunschtermin (Beginn)','en'=>'Preferred date (start)','tr'=>'Tercih edilen tarih (başlangıç)','ru'=>'Желаемая дата (начало)','ar'=>'التاريخ المفضل (البداية)','fr'=>'Date souhaitée (début)','es'=>'Fecha preferida (inicio)'],
    'bk.q3_hint'         => ['de'=>'Wann soll es ungefähr losgehen? Lassen Sie das Feld leer, wenn Sie flexibel sind.','en'=>'When should it roughly start? Leave empty if you\'re flexible.','tr'=>'Yaklaşık ne zaman başlamalı? Esnek iseniz boş bırakın.','ru'=>'Когда примерно начать? Оставьте пустым, если вы гибки.','ar'=>'متى يبدأ تقريباً؟ اتركه فارغاً إذا كنت مرناً.','fr'=>'Quand environ ? Laissez vide si vous êtes flexible.','es'=>'¿Cuándo aproximadamente? Deje vacío si es flexible.'],
    'bk.q4_end'          => ['de'=>'Wunschtermin (Ende)','en'=>'Preferred date (end)','tr'=>'Tercih edilen tarih (bitiş)','ru'=>'Желаемая дата (конец)','ar'=>'التاريخ المفضل (النهاية)','fr'=>'Date souhaitée (fin)','es'=>'Fecha preferida (fin)'],
    'bk.q4_hint'         => ['de'=>'Optional — wir schlagen Ihnen sonst einen passenden Zeitraum vor.','en'=>'Optional — otherwise we\'ll suggest a suitable period.','tr'=>'İsteğe bağlı — aksi takdirde size uygun bir dönem öneririz.','ru'=>'Необязательно — иначе мы предложим подходящий период.','ar'=>'اختياري — وإلا سنقترح فترة مناسبة.','fr'=>'Optionnel — sinon nous vous proposerons une période adaptée.','es'=>'Opcional — de lo contrario sugeriremos un período adecuado.'],
    'bk.q5_notes'        => ['de'=>'Möchten Sie uns noch etwas mitteilen?','en'=>'Anything else you want to tell us?','tr'=>'Bize başka bir şey iletmek ister misiniz?','ru'=>'Хотите ещё что-то сообщить?','ar'=>'هل تريد إخبارنا بشيء آخر؟','fr'=>'Souhaitez-vous nous dire autre chose ?','es'=>'¿Quiere comunicarnos algo más?'],
    'bk.q5_ph'           => ['de'=>'Z.B. „Wir bevorzugen Vormittage", „Bereits Vorkenntnisse vorhanden" oder besondere Wünsche zu Werkstoffen / Positionen','en'=>'E.g. "We prefer mornings", "Some prior knowledge" or special requests regarding materials / positions','tr'=>'Örn. "Sabahları tercih ederiz", "Önceden bilgimiz var" veya malzeme / pozisyon özel istekleri','ru'=>'Например: «Предпочитаем утра», «Уже есть базовые знания» или особые пожелания по материалам / позициям','ar'=>'مثال: "نفضل الصباح"، "لدينا معرفة مسبقة" أو طلبات خاصة بالمواد / المواضع','fr'=>'Ex : "Nous préférons les matins", "Connaissances préalables" ou souhaits spécifiques sur matériaux / positions','es'=>'Ej.: "Preferimos por las mañanas", "Tenemos conocimientos previos" o solicitudes especiales sobre materiales / posiciones'],
    'bk.q5_hint'         => ['de'=>'Optional — gerne mit Wünschen oder Hinweisen zu Vorkenntnissen.','en'=>'Optional — feel free to mention requests or prior knowledge.','tr'=>'İsteğe bağlı — istekleri veya önbilgiyi belirtebilirsiniz.','ru'=>'Необязательно — укажите пожелания или предварительные знания.','ar'=>'اختياري — يمكنك ذكر الطلبات أو المعرفة المسبقة.','fr'=>'Optionnel — n\'hésitez pas à mentionner souhaits ou connaissances préalables.','es'=>'Opcional — mencione solicitudes o conocimientos previos.'],
    'bk.next_h'          => ['de'=>'Was passiert danach?','en'=>'What happens next?','tr'=>'Sonra ne olur?','ru'=>'Что будет дальше?','ar'=>'ماذا يحدث بعد ذلك؟','fr'=>'Que se passe-t-il ensuite ?','es'=>'¿Qué pasa después?'],
    'bk.next_p'          => ['de'=>'Sie erhalten eine Bestätigung per E-Mail. Wir antworten in 1–2 Werktagen mit einem Terminvorschlag — Sie können dann zusagen oder eine Verschiebung vorschlagen.','en'=>'You\'ll get a confirmation by email. We reply within 1–2 working days with a proposed date — you can accept or suggest a change.','tr'=>'E-posta ile onay alacaksınız. 1–2 iş günü içinde bir tarih önerisi gönderiyoruz — kabul edebilir veya değişiklik önerebilirsiniz.','ru'=>'Вы получите подтверждение по электронной почте. Мы ответим в течение 1–2 рабочих дней с предложением даты — вы сможете согласиться или предложить изменение.','ar'=>'ستتلقى تأكيداً بالبريد الإلكتروني. سنرد خلال 1–2 يوم عمل باقتراح موعد — يمكنك القبول أو اقتراح تغيير.','fr'=>'Vous recevrez une confirmation par e-mail. Nous répondons sous 1–2 jours ouvrés avec une proposition de date — vous pourrez accepter ou proposer un changement.','es'=>'Recibirá una confirmación por correo. Respondemos en 1–2 días laborables con una propuesta de fecha — puede aceptar o sugerir un cambio.'],
    'bk.btn_submit'      => ['de'=>'Anfrage absenden','en'=>'Send request','tr'=>'Talep gönder','ru'=>'Отправить заявку','ar'=>'إرسال الطلب','fr'=>'Envoyer la demande','es'=>'Enviar solicitud'],
    // Liste
    'bk.list_h'          => ['de'=>'Meine Anfragen & Buchungen','en'=>'My requests & bookings','tr'=>'Taleplerim ve rezervasyonlarım','ru'=>'Мои заявки и бронирования','ar'=>'طلباتي وحجوزاتي','fr'=>'Mes demandes & réservations','es'=>'Mis solicitudes y reservas'],
    'bk.list_meta'       => ['de'=>'insgesamt','en'=>'in total','tr'=>'toplam','ru'=>'всего','ar'=>'الإجمالي','fr'=>'au total','es'=>'en total'],
    'bk.list_empty_h'    => ['de'=>'Sie haben noch keine Anfrage gestellt','en'=>'You haven\'t made any requests yet','tr'=>'Henüz talep oluşturmadınız','ru'=>'Вы ещё не отправляли заявки','ar'=>'لم تقدم أي طلب بعد','fr'=>'Vous n\'avez pas encore fait de demande','es'=>'Aún no ha hecho ninguna solicitud'],
    'bk.list_empty_p'    => ['de'=>'Wählen Sie oben eine Schulung aus und füllen Sie das Formular aus. Wir helfen Ihnen schnell weiter.','en'=>'Pick a training above and fill out the form. We\'ll help you quickly.','tr'=>'Yukarıdan bir eğitim seçin ve formu doldurun. Hızlıca yardımcı oluruz.','ru'=>'Выберите курс выше и заполните форму. Мы быстро поможем.','ar'=>'اختر تدريباً أعلاه واملأ النموذج. سنساعدك بسرعة.','fr'=>'Choisissez une formation ci-dessus et remplissez le formulaire. Nous vous aiderons rapidement.','es'=>'Elija una formación arriba y rellene el formulario. Le ayudaremos rápidamente.'],
    'bk.list_participants_one'  => ['de'=>'Teilnehmer','en'=>'participant','tr'=>'katılımcı','ru'=>'участник','ar'=>'مشارك','fr'=>'participant','es'=>'participante'],
    'bk.list_participants_more' => ['de'=>'Teilnehmer:innen','en'=>'participants','tr'=>'katılımcı','ru'=>'участников','ar'=>'مشاركون','fr'=>'participants','es'=>'participantes'],
    'bk.list_requested_on'      => ['de'=>'Angefragt am','en'=>'Requested on','tr'=>'Talep tarihi','ru'=>'Запрос от','ar'=>'تم الطلب في','fr'=>'Demandé le','es'=>'Solicitado el'],
    'bk.list_open'              => ['de'=>'offen','en'=>'open','tr'=>'açık','ru'=>'открыто','ar'=>'مفتوح','fr'=>'ouvert','es'=>'abierto'],
    'bk.list_until'             => ['de'=>'bis','en'=>'until','tr'=>'kadar','ru'=>'до','ar'=>'حتى','fr'=>'jusqu\'à','es'=>'hasta'],
    // Status-Pills
    'bk.st_requested'    => ['de'=>'angefragt','en'=>'requested','tr'=>'talep edildi','ru'=>'запрошено','ar'=>'تم الطلب','fr'=>'demandé','es'=>'solicitado'],
    'bk.st_confirmed'    => ['de'=>'bestätigt','en'=>'confirmed','tr'=>'onaylandı','ru'=>'подтверждено','ar'=>'مؤكد','fr'=>'confirmé','es'=>'confirmado'],
    'bk.st_running'      => ['de'=>'läuft','en'=>'running','tr'=>'devam ediyor','ru'=>'идёт','ar'=>'قيد التنفيذ','fr'=>'en cours','es'=>'en curso'],
    'bk.st_completed'    => ['de'=>'abgeschlossen','en'=>'completed','tr'=>'tamamlandı','ru'=>'завершено','ar'=>'مكتمل','fr'=>'terminé','es'=>'completado'],
    'bk.st_cancelled'    => ['de'=>'storniert','en'=>'cancelled','tr'=>'iptal edildi','ru'=>'отменено','ar'=>'ملغى','fr'=>'annulé','es'=>'cancelado'],
]);

dash_head('Schulung buchen');
?>
<style>
  /* Modul-Auswahl als visuelle Karten */
  .modules-pick{display:grid;grid-template-columns:repeat(2,1fr);gap:12px;margin-bottom:8px}
  @media (max-width:760px){.modules-pick{grid-template-columns:1fr}}
  .mod-pick{position:relative;display:flex;align-items:center;gap:14px;padding:16px 18px;background:#fff;border:2px solid var(--slate-200);border-radius:var(--r-sm);cursor:pointer;transition:border-color .15s var(--ease),background .15s var(--ease)}
  .mod-pick:hover{border-color:var(--primary-100);background:var(--primary-50)}
  .mod-pick input[type=radio]{position:absolute;opacity:0;pointer-events:none}
  .mod-pick .mp-tag{display:inline-grid;place-items:center;width:46px;height:46px;background:var(--slate-100);color:var(--slate-700);font-weight:800;border-radius:12px;font-size:1rem;letter-spacing:-.02em;flex:none;transition:background .15s var(--ease),color .15s var(--ease)}
  .mod-pick .mp-info{display:flex;flex-direction:column;min-width:0}
  .mod-pick .mp-info b{font-size:.98rem;color:var(--slate-900);font-weight:700;line-height:1.3}
  .mod-pick .mp-info small{font-size:.84rem;color:var(--slate-500);margin-top:2px}
  .mod-pick .mp-check{margin-left:auto;flex:none;display:grid;place-items:center;width:24px;height:24px;border-radius:50%;border:2px solid var(--slate-300);background:#fff;transition:all .15s var(--ease)}
  .mod-pick .mp-check svg{width:14px;height:14px;color:#fff;opacity:0;transition:opacity .15s var(--ease)}
  .mod-pick input[type=radio]:checked + .mp-tag{background:var(--primary);color:#fff}
  .mod-pick:has(input:checked){border-color:var(--primary);background:var(--primary-50);box-shadow:0 0 0 3px rgba(0,56,116,.1)}
  .mod-pick:has(input:checked) .mp-check{background:var(--primary);border-color:var(--primary)}
  .mod-pick:has(input:checked) .mp-check svg{opacity:1}

  /* Buchungs-Liste */
  .booking-list{display:flex;flex-direction:column;gap:12px}
  .booking-row{display:grid;grid-template-columns:auto 1fr auto auto;gap:18px;align-items:center;padding:18px 20px;background:#fff;border:1.5px solid var(--rule);border-radius:var(--r-sm)}
  .b-tag{display:inline-grid;place-items:center;width:48px;height:48px;background:var(--primary);color:#fff;border-radius:12px;font-size:.96rem;font-weight:800;letter-spacing:-.02em}
  .b-info{display:flex;flex-direction:column;gap:4px;min-width:0}
  .b-info b{color:var(--slate-900);font-size:1rem;font-weight:700;line-height:1.3}
  .b-info small{color:var(--slate-600);font-size:.86rem}
  .b-time{font-size:.88rem;color:var(--slate-700);text-align:right;font-weight:600}
  .b-pill{display:inline-flex;align-items:center;padding:6px 14px;font-size:.78rem;font-weight:700;border-radius:99px;letter-spacing:.04em;text-transform:uppercase;white-space:nowrap}
  .b-pill.requested{background:var(--warn-50);color:var(--warn);border:1px solid var(--warn-100)}
  .b-pill.confirmed{background:var(--primary-50);color:var(--primary);border:1px solid var(--primary-100)}
  .b-pill.running  {background:var(--success-50);color:var(--success);border:1px solid var(--success-100)}
  .b-pill.completed{background:var(--slate-100);color:var(--slate-700);border:1px solid var(--slate-200)}
  .b-pill.cancelled{background:var(--danger-50);color:var(--danger);border:1px solid var(--danger-100)}
  @media (max-width:760px){
    .booking-row{grid-template-columns:auto 1fr;gap:14px;padding:14px}
    .b-time,.b-pill{grid-column:2}
  }

  /* Submit-Bereich */
  .submit-row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding-top:14px;margin-top:8px;border-top:1.5px solid var(--rule);flex-wrap:wrap}
  .submit-row .note{color:var(--slate-500);font-size:.88rem;line-height:1.5;max-width:46ch}
  .submit-row .btn{padding:14px 24px;font-size:1rem;min-height:52px}
</style>
<?php
dash_topbar($currentUser);
dash_sidebar_open($currentUser, 'booking');
?>

<div class="page-head">
  <div class="pt">
    <h1 data-i18n="bk.page_h1">Schulung buchen</h1>
    <p data-i18n-html="bk.page_lead_html">Wählen Sie eine Schulung aus und füllen Sie das Formular aus. <strong>Wir antworten innerhalb von 1–2 Werktagen</strong> mit der Bestätigung und einem Terminvorschlag.</p>
  </div>
</div>

<?php if ($flash): ?>
  <div class="notice <?= $flashType === 'ok' ? 'n-ok' : 'n-error' ?>" role="status">
    <?php if ($flashType === 'ok'): ?>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="10"/></svg>
    <?php else: ?>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <?php endif; ?>
    <div>
      <b data-i18n="<?= $flashType === 'ok' ? 'bk.flash_ok' : 'bk.flash_err' ?>"><?= $flashType === 'ok' ? 'Anfrage gesendet' : 'Bitte prüfen' ?></b>
      <span><?= e($flash) ?></span>
    </div>
  </div>
<?php endif; ?>

<!-- Buchungs-Formular -->
<section class="panel">
  <header class="panel-head">
    <h2>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="12" y1="14" x2="12" y2="18"/><line x1="10" y1="16" x2="14" y2="16"/></svg>
      <span data-i18n="bk.section_h">Neue Schulung anfragen</span>
    </h2>
  </header>
  <div class="panel-body">
    <form method="post" action="booking.php" class="form-grid">
      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">

      <div class="field">
        <label><span data-i18n="bk.q1">1. Welche Schulung möchten Sie machen?</span> <span class="req">*</span></label>
        <div class="modules-pick" role="radiogroup" data-i18n-attr="aria-label:bk.q_pick_aria" aria-label="Schulung wählen">
          <?php foreach ($modules as $m): ?>
          <label class="mod-pick">
            <input type="radio" name="module_id" value="<?= e($m['id']) ?>" required>
            <span class="mp-tag"><?= e($m['id']) ?></span>
            <span class="mp-info">
              <b class="mod-name" data-mod-id="<?= e($m['id']) ?>"><?= e($m['name_de']) ?></b>
              <small><?= $m['iso_code'] ? e($m['iso_code']) : '<span data-i18n="bk.default_iso">Schweißtechnik · Modul</span>' ?></small>
            </span>
            <span class="mp-check" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
            </span>
          </label>
          <?php endforeach; ?>
        </div>
      </div>

      <?php if ($isCompany): ?>
      <div class="field">
        <label for="participant_count" data-i18n="bk.q2">2. Wie viele Teilnehmende?</label>
        <input type="number" id="participant_count" name="participant_count" min="1" max="50" value="1">
        <span class="hint" data-i18n="bk.q2_hint">Anzahl der Mitarbeitenden, die geschult werden sollen.</span>
      </div>
      <?php endif; ?>

      <div class="form-row">
        <div class="field">
          <label for="start_date"><?= $isCompany ? '3.' : '2.' ?> <span data-i18n="bk.q3_start">Wunschtermin (Beginn)</span></label>
          <input type="date" id="start_date" name="start_date" min="<?= e(date('Y-m-d')) ?>">
          <span class="hint" data-i18n="bk.q3_hint">Wann soll es ungefähr losgehen? Lassen Sie das Feld leer, wenn Sie flexibel sind.</span>
        </div>
        <div class="field">
          <label for="end_date"><?= $isCompany ? '4.' : '3.' ?> <span data-i18n="bk.q4_end">Wunschtermin (Ende)</span></label>
          <input type="date" id="end_date" name="end_date" min="<?= e(date('Y-m-d')) ?>">
          <span class="hint" data-i18n="bk.q4_hint">Optional — wir schlagen Ihnen sonst einen passenden Zeitraum vor.</span>
        </div>
      </div>

      <div class="field">
        <label for="notes"><?= $isCompany ? '5.' : '4.' ?> <span data-i18n="bk.q5_notes">Möchten Sie uns noch etwas mitteilen?</span></label>
        <textarea id="notes" name="notes" placeholder="Z.B. „Wir bevorzugen Vormittage", „Bereits Vorkenntnisse vorhanden" oder besondere Wünsche zu Werkstoffen / Positionen" data-i18n-attr="placeholder:bk.q5_ph"></textarea>
        <span class="hint" data-i18n="bk.q5_hint">Optional — gerne mit Wünschen oder Hinweisen zu Vorkenntnissen.</span>
      </div>

      <div class="submit-row">
        <span class="note">
          <strong data-i18n="bk.next_h">Was passiert danach?</strong><br>
          <span data-i18n="bk.next_p">Sie erhalten eine Bestätigung per E-Mail. Wir antworten in 1–2 Werktagen mit einem Terminvorschlag — Sie können dann zusagen oder eine Verschiebung vorschlagen.</span>
        </span>
        <button type="submit" class="btn btn-primary">
          <span data-i18n="bk.btn_submit">Anfrage absenden</span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
        </button>
      </div>
    </form>
  </div>
</section>

<!-- Bestehende Buchungen -->
<section class="panel">
  <header class="panel-head">
    <h2>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 4 12 14.01 9 11.01"/><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/></svg>
      <span data-i18n="bk.list_h">Meine Anfragen & Buchungen</span>
    </h2>
    <span class="head-meta"><?= count($myBookings) ?> <span data-i18n="bk.list_meta">insgesamt</span></span>
  </header>
  <div class="panel-body">
    <?php if (empty($myBookings)): ?>
      <div class="empty">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        <b data-i18n="bk.list_empty_h">Sie haben noch keine Anfrage gestellt</b>
        <p data-i18n="bk.list_empty_p">Wählen Sie oben eine Schulung aus und füllen Sie das Formular aus. Wir helfen Ihnen schnell weiter.</p>
      </div>
    <?php else: ?>
    <div class="booking-list">
      <?php foreach ($myBookings as $b):
        $statusLabel = ['requested'=>'angefragt','confirmed'=>'bestätigt','running'=>'läuft','completed'=>'abgeschlossen','cancelled'=>'storniert'];
        $statusKey   = 'bk.st_' . $b['status'];
      ?>
      <div class="booking-row">
        <span class="b-tag"><?= e($b['module_id']) ?></span>
        <div class="b-info">
          <b class="mod-name" data-mod-id="<?= e($b['module_id']) ?>"><?= e($b['module_name']) ?></b>
          <small>
            <?php if ($isCompany): ?>
              <?= (int)$b['participant_count'] ?> <span data-i18n="<?= (int)$b['participant_count'] === 1 ? 'bk.list_participants_one' : 'bk.list_participants_more' ?>"><?= (int)$b['participant_count'] === 1 ? 'Teilnehmer' : 'Teilnehmer:innen' ?></span> ·
            <?php endif; ?>
            <span data-i18n="bk.list_requested_on">Angefragt am</span> <?= e(fmtDate(substr((string)$b['created_at'],0,10))) ?>
            <?php if (!empty($b['notes'])): ?> · <?= e(mb_substr($b['notes'], 0, 60)) ?><?= mb_strlen($b['notes']) > 60 ? '…' : '' ?><?php endif; ?>
          </small>
        </div>
        <span class="b-time">
          <?= $b['start_date'] ? e(fmtDate($b['start_date'])) : '<span style="color:var(--slate-400)" data-i18n="bk.list_open">offen</span>' ?>
          <?php if ($b['end_date']): ?><br><small style="color:var(--slate-500);font-weight:500"><span data-i18n="bk.list_until">bis</span> <?= e(fmtDate($b['end_date'])) ?></small><?php endif; ?>
        </span>
        <span class="b-pill <?= e($b['status']) ?>" data-i18n="<?= $statusKey ?>"><?= e($statusLabel[$b['status']] ?? $b['status']) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<script>
  /* Modul-Namen übersetzen */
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
    document.addEventListener('click', function(e){
      if (e.target.closest('[data-lang]')) setTimeout(applyModNames, 50);
    });
  })();
</script>

<?php dash_help_close(); ?>
