<?php
// =====================================================================
// upload.php — Datei-Upload für Lernmaterialien & Zertifikate
// =====================================================================
require __DIR__ . '/auth_check.php';
require __DIR__ . '/_helpers.php';

$uid = (int)$currentUser['id'];
$flash = ''; $flashType = 'ok';

const ALLOWED = [
    'application/pdf' => 'pdf',
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
];
const MAX_BYTES = 10 * 1024 * 1024;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $kind = $_POST['kind'] ?? '';
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        $flash = 'Bitte wählen Sie eine Datei aus.'; $flashType = 'error';
    } else {
        $f = $_FILES['file'];
        if ($f['size'] > MAX_BYTES) {
            $flash = 'Datei ist zu groß. Maximal 10 MB erlaubt.'; $flashType = 'error';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($f['tmp_name']);
            if (!isset(ALLOWED[$mime])) {
                $flash = 'Dateityp nicht erlaubt. Bitte nur PDF, JPG oder PNG hochladen.'; $flashType = 'error';
            } else {
                $ext = ALLOWED[$mime];
                $subdir = $kind === 'cert' ? 'certs' : 'materials';
                $base = __DIR__ . '/uploads/' . $subdir;
                if (!is_dir($base)) mkdir($base, 0755, true);
                $filename = $kind . '-' . $uid . '-' . time() . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
                $dest = $base . '/' . $filename;
                if (!move_uploaded_file($f['tmp_name'], $dest)) {
                    $flash = 'Datei konnte nicht gespeichert werden. Bitte erneut versuchen.'; $flashType = 'error';
                } else {
                    $relPath = 'uploads/' . $subdir . '/' . $filename;
                    $sizeKb = (int)round($f['size'] / 1024);

                    if ($kind === 'material') {
                        $modId = trim((string)($_POST['module_id'] ?? ''));
                        $title = trim((string)($_POST['title'] ?? '')) ?: basename($f['name']);
                        $desc  = trim((string)($_POST['description'] ?? ''));
                        $stmt = $pdo->prepare('INSERT INTO materials (module_id, title, description, file_path, file_type, file_size_kb, is_public) VALUES (?,?,?,?,?,?,1)');
                        $stmt->execute([$modId ?: 'M1', $title, $desc ?: null, $relPath, $ext, $sizeKb]);
                        $flash = 'Datei „' . $title . '" wurde gespeichert.';
                    } elseif ($kind === 'cert' && $currentUser['user_type'] === 'company') {
                        $empId  = (int)($_POST['employee_id'] ?? 0);
                        $title  = trim((string)($_POST['title'] ?? '')) ?: basename($f['name']);
                        $norm   = trim((string)($_POST['norm_ref'] ?? ''));
                        $issued = trim((string)($_POST['issued_date'] ?? ''));
                        $valid  = trim((string)($_POST['valid_until'] ?? ''));
                        $check = $pdo->prepare('SELECT 1 FROM employees WHERE id=? AND company_user_id=?');
                        $check->execute([$empId, $uid]);
                        if (!$check->fetch()) {
                            @unlink($dest);
                            $flash = 'Diese Mitarbeiterin/dieser Mitarbeiter gehört nicht zu Ihrem Konto.'; $flashType = 'error';
                        } else {
                            $stmt = $pdo->prepare('INSERT INTO employee_certificates (employee_id, cert_type, title, norm_ref, issued_date, valid_until, status, file_path) VALUES (?,?,?,?,?,?,?,?)');
                            $stmt->execute([$empId, 'tuv', $title, $norm ?: null, $issued ?: null, $valid ?: null, 'valid', $relPath]);
                            $flash = 'Zertifikat „' . $title . '" wurde gespeichert.';
                        }
                    } elseif ($kind === 'cert' && $currentUser['user_type'] === 'participant') {
                        $modId  = trim((string)($_POST['module_id'] ?? ''));
                        $title  = trim((string)($_POST['title'] ?? '')) ?: basename($f['name']);
                        $issued = trim((string)($_POST['issued_date'] ?? ''));
                        $stmt = $pdo->prepare('INSERT INTO certificates (user_id, module_id, cert_type, title, issued_date, status, file_path) VALUES (?,?,?,?,?,?,?)');
                        $stmt->execute([$uid, $modId ?: null, 'completion', $title, $issued ?: null, 'issued', $relPath]);
                        $flash = 'Zertifikat „' . $title . '" wurde gespeichert.';
                    } else {
                        $flash = 'Unbekannter Upload-Typ.'; $flashType = 'error';
                    }
                }
            }
        }
    }
}

$employees = [];
if ($currentUser['user_type'] === 'company') {
    $stmt = $pdo->prepare('SELECT id, firstname, lastname FROM employees WHERE company_user_id = ? ORDER BY lastname, firstname');
    $stmt->execute([$uid]);
    $employees = $stmt->fetchAll();
}
$modules = $pdo->query('SELECT id, name_de, name_en, name_tr, name_ru, name_ar, name_fr, name_es FROM modules ORDER BY sort_order')->fetchAll();
$csrf = csrfToken();
$isCompany = $currentUser['user_type'] === 'company';

// Modul-Namen für JS
$modNames = [];
foreach ($modules as $m) {
    $modNames[$m['id']] = [
        'de'=>$m['name_de']??'','en'=>$m['name_en']??($m['name_de']??''),'tr'=>$m['name_tr']??($m['name_de']??''),
        'ru'=>$m['name_ru']??($m['name_de']??''),'ar'=>$m['name_ar']??($m['name_de']??''),
        'fr'=>$m['name_fr']??($m['name_de']??''),'es'=>$m['name_es']??($m['name_de']??''),
    ];
}

require __DIR__ . '/_dashboard_shell.php';

dash_i18n_add([
    'up.page_h1'         => ['de'=>'Dokument hochladen','en'=>'Upload Document','tr'=>'Belge yükle','ru'=>'Загрузить документ','ar'=>'رفع مستند','fr'=>'Téléverser un document','es'=>'Subir documento'],
    'up.page_lead_html'  => ['de'=>'Laden Sie hier Lernmaterialien oder Zertifikate hoch. Erlaubt sind <strong>PDF, JPG und PNG</strong> bis zu 10 MB pro Datei.','en'=>'Upload learning materials or certificates here. Allowed: <strong>PDF, JPG, PNG</strong> up to 10 MB per file.','tr'=>'Burada öğrenme materyalleri veya sertifikalar yükleyebilirsiniz. İzin verilen: <strong>PDF, JPG, PNG</strong>, dosya başına 10 MB\'a kadar.','ru'=>'Загружайте здесь учебные материалы или сертификаты. Разрешены <strong>PDF, JPG, PNG</strong> до 10 МБ на файл.','ar'=>'ارفع مواد التعلم أو الشهادات هنا. مسموح: <strong>PDF, JPG, PNG</strong> حتى 10 ميغابايت لكل ملف.','fr'=>'Téléversez ici des supports d\'apprentissage ou des certificats. Autorisés : <strong>PDF, JPG, PNG</strong> jusqu\'à 10 Mo par fichier.','es'=>'Suba aquí materiales de aprendizaje o certificados. Permitidos: <strong>PDF, JPG, PNG</strong> hasta 10 MB por archivo.'],
    'up.flash_ok'        => ['de'=>'Datei gespeichert','en'=>'File saved','tr'=>'Dosya kaydedildi','ru'=>'Файл сохранён','ar'=>'تم حفظ الملف','fr'=>'Fichier enregistré','es'=>'Archivo guardado'],
    'up.flash_err'       => ['de'=>'Hochladen nicht möglich','en'=>'Upload not possible','tr'=>'Yükleme yapılamadı','ru'=>'Загрузка невозможна','ar'=>'الرفع غير ممكن','fr'=>'Téléversement impossible','es'=>'No se pudo subir'],
    'up.tab_material'    => ['de'=>'Lernmaterial','en'=>'Learning Material','tr'=>'Öğrenme Materyali','ru'=>'Учебный материал','ar'=>'مواد التعلم','fr'=>'Matériel d\'apprentissage','es'=>'Material de estudio'],
    'up.tab_cert'        => ['de'=>'Zertifikat','en'=>'Certificate','tr'=>'Sertifika','ru'=>'Сертификат','ar'=>'شهادة','fr'=>'Certificat','es'=>'Certificado'],
    'up.m_section_h'     => ['de'=>'Lernmaterial hochladen','en'=>'Upload learning material','tr'=>'Öğrenme materyali yükle','ru'=>'Загрузить учебный материал','ar'=>'رفع مواد تعلم','fr'=>'Téléverser un matériel','es'=>'Subir material de estudio'],
    'up.m_q1'            => ['de'=>'1. Zu welchem Modul gehört die Datei?','en'=>'1. Which module does this file belong to?','tr'=>'1. Dosya hangi modüle ait?','ru'=>'1. К какому модулю относится файл?','ar'=>'1. إلى أي وحدة ينتمي الملف؟','fr'=>'1. À quel module appartient le fichier ?','es'=>'1. ¿A qué módulo pertenece el archivo?'],
    'up.m_q2'            => ['de'=>'2. Titel','en'=>'2. Title','tr'=>'2. Başlık','ru'=>'2. Название','ar'=>'2. العنوان','fr'=>'2. Titre','es'=>'2. Título'],
    'up.m_q2_ph'         => ['de'=>'z. B. Schweißanweisung Position PA','en'=>'e.g. Welding instruction position PA','tr'=>'örn. Kaynak talimatı pozisyon PA','ru'=>'напр. Инструкция по сварке позиция PA','ar'=>'مثال: تعليمات اللحام للوضع PA','fr'=>'p.ex. Instruction de soudage position PA','es'=>'p. ej. Instrucción de soldadura posición PA'],
    'up.m_q3'            => ['de'=>'3. Kurze Beschreibung (optional)','en'=>'3. Short description (optional)','tr'=>'3. Kısa açıklama (isteğe bağlı)','ru'=>'3. Краткое описание (необязательно)','ar'=>'3. وصف قصير (اختياري)','fr'=>'3. Brève description (optionnel)','es'=>'3. Breve descripción (opcional)'],
    'up.m_q3_ph'         => ['de'=>'z. B. Werkstoffkunde · Klassifikation','en'=>'e.g. Materials science · classification','tr'=>'örn. Malzeme bilimi · sınıflandırma','ru'=>'напр. Материаловедение · классификация','ar'=>'مثال: علم المواد · التصنيف','fr'=>'p.ex. Sciences des matériaux · classification','es'=>'p. ej. Ciencia de materiales · clasificación'],
    'up.m_q3_hint'       => ['de'=>'Hilft beim Wiederfinden, ist aber nicht zwingend nötig.','en'=>'Helps when searching, but not required.','tr'=>'Aramada yardımcı olur, gerekli değildir.','ru'=>'Помогает при поиске, но не обязательно.','ar'=>'يساعد في البحث، ولكنه غير مطلوب.','fr'=>'Aide à la recherche, mais pas obligatoire.','es'=>'Ayuda al buscar, pero no es obligatorio.'],
    'up.m_note_html'     => ['de'=>'Die Datei wird nach dem Hochladen sofort gespeichert. Sie kann später unter <a href="lernmaterialien.php">Lernmaterial</a> abgerufen werden.','en'=>'The file is saved immediately after upload. You can find it later under <a href="lernmaterialien.php">Learning Materials</a>.','tr'=>'Dosya yüklendikten sonra hemen kaydedilir. Daha sonra <a href="lernmaterialien.php">Öğrenme Materyali</a> altında bulabilirsiniz.','ru'=>'Файл сохраняется сразу после загрузки. Позже вы найдёте его в разделе <a href="lernmaterialien.php">Учебные материалы</a>.','ar'=>'يتم حفظ الملف فور رفعه. يمكنك العثور عليه لاحقاً في <a href="lernmaterialien.php">مواد التعلم</a>.','fr'=>'Le fichier est enregistré immédiatement après le téléversement. Vous le trouverez sous <a href="lernmaterialien.php">Matériel d\'apprentissage</a>.','es'=>'El archivo se guarda inmediatamente. Puede encontrarlo después en <a href="lernmaterialien.php">Material de estudio</a>.'],
    'up.fd_title'        => ['de'=>'Datei zum Hochladen auswählen','en'=>'Choose file to upload','tr'=>'Yüklenecek dosyayı seç','ru'=>'Выберите файл для загрузки','ar'=>'اختر ملفاً للرفع','fr'=>'Choisir un fichier à téléverser','es'=>'Seleccionar archivo para subir'],
    'up.fd_hint'         => ['de'=>'PDF, JPG oder PNG · maximal 10 MB','en'=>'PDF, JPG or PNG · max 10 MB','tr'=>'PDF, JPG veya PNG · maksimum 10 MB','ru'=>'PDF, JPG или PNG · до 10 МБ','ar'=>'PDF أو JPG أو PNG · بحد أقصى 10 ميغابايت','fr'=>'PDF, JPG ou PNG · max 10 Mo','es'=>'PDF, JPG o PNG · máximo 10 MB'],
    'up.fd_pdf_title'    => ['de'=>'PDF zum Hochladen auswählen','en'=>'Choose PDF to upload','tr'=>'Yüklenecek PDF seç','ru'=>'Выберите PDF для загрузки','ar'=>'اختر PDF للرفع','fr'=>'Choisir un PDF à téléverser','es'=>'Seleccionar PDF para subir'],
    'up.fd_pdf_hint'     => ['de'=>'Nur PDF-Dateien · maximal 10 MB','en'=>'PDF only · max 10 MB','tr'=>'Yalnızca PDF · maksimum 10 MB','ru'=>'Только PDF · до 10 МБ','ar'=>'PDF فقط · بحد أقصى 10 ميغابايت','fr'=>'PDF uniquement · max 10 Mo','es'=>'Solo PDF · máximo 10 MB'],
    'up.fd_section_h'    => ['de'=>'4. Datei auswählen','en'=>'4. Choose file','tr'=>'4. Dosya seç','ru'=>'4. Выбрать файл','ar'=>'4. اختر ملفاً','fr'=>'4. Choisir le fichier','es'=>'4. Seleccionar archivo'],
    'up.btn_upload'      => ['de'=>'Hochladen','en'=>'Upload','tr'=>'Yükle','ru'=>'Загрузить','ar'=>'رفع','fr'=>'Téléverser','es'=>'Subir'],
    'up.c_section_h'     => ['de'=>'Zertifikat hochladen','en'=>'Upload certificate','tr'=>'Sertifika yükle','ru'=>'Загрузить сертификат','ar'=>'رفع شهادة','fr'=>'Téléverser un certificat','es'=>'Subir certificado'],
    'up.c_no_emp_h'      => ['de'=>'Erst Mitarbeitende anlegen','en'=>'Add employees first','tr'=>'Önce çalışan ekle','ru'=>'Сначала добавьте сотрудников','ar'=>'أضف الموظفين أولاً','fr'=>'Ajoutez d\'abord des employés','es'=>'Añada empleados primero'],
    'up.c_no_emp_p_html' => ['de'=>'Sie können Zertifikate nur Mitarbeitenden zuordnen. <a href="employees.php">Hier Mitarbeiter hinzufügen</a>.','en'=>'You can only assign certificates to employees. <a href="employees.php">Add employees here</a>.','tr'=>'Sertifikalar yalnızca çalışanlara atanabilir. <a href="employees.php">Buradan ekle</a>.','ru'=>'Сертификаты можно привязать только к сотрудникам. <a href="employees.php">Добавьте сотрудников</a>.','ar'=>'يمكن تعيين الشهادات للموظفين فقط. <a href="employees.php">أضف موظفين هنا</a>.','fr'=>'Vous ne pouvez attribuer des certificats qu\'aux employés. <a href="employees.php">Ajoutez ici</a>.','es'=>'Solo puede asignar certificados a empleados. <a href="employees.php">Añada aquí</a>.'],
    'up.c_q1_emp'        => ['de'=>'1. Für welche Mitarbeiterin / welchen Mitarbeiter?','en'=>'1. For which employee?','tr'=>'1. Hangi çalışan için?','ru'=>'1. Для какого сотрудника?','ar'=>'1. لأي موظف؟','fr'=>'1. Pour quel employé ?','es'=>'1. ¿Para qué empleado?'],
    'up.c_q1_emp_ph'     => ['de'=>'— bitte wählen —','en'=>'— please choose —','tr'=>'— lütfen seçin —','ru'=>'— выберите —','ar'=>'— يرجى الاختيار —','fr'=>'— veuillez choisir —','es'=>'— por favor elija —'],
    'up.c_q1_mod'        => ['de'=>'1. Zu welchem Modul gehört das Zertifikat?','en'=>'1. Which module does the certificate belong to?','tr'=>'1. Sertifika hangi modüle ait?','ru'=>'1. К какому модулю относится сертификат?','ar'=>'1. إلى أي وحدة تنتمي الشهادة؟','fr'=>'1. À quel module appartient le certificat ?','es'=>'1. ¿A qué módulo pertenece el certificado?'],
    'up.c_q1_mod_ph'     => ['de'=>'— optional, kein bestimmtes Modul —','en'=>'— optional, no specific module —','tr'=>'— isteğe bağlı, belirli bir modül yok —','ru'=>'— необязательно, без конкретного модуля —','ar'=>'— اختياري، بدون وحدة محددة —','fr'=>'— optionnel, pas de module spécifique —','es'=>'— opcional, sin módulo específico —'],
    'up.c_q2'            => ['de'=>'2. Titel des Zertifikats','en'=>'2. Certificate title','tr'=>'2. Sertifika başlığı','ru'=>'2. Название сертификата','ar'=>'2. عنوان الشهادة','fr'=>'2. Titre du certificat','es'=>'2. Título del certificado'],
    'up.c_q2_ph'         => ['de'=>'z. B. Schweißerprüfung MAG · PB','en'=>'e.g. Welder exam MAG · PB','tr'=>'örn. Kaynakçı sınavı MAG · PB','ru'=>'напр. Экзамен сварщика MAG · PB','ar'=>'مثال: امتحان لحام MAG · PB','fr'=>'p.ex. Examen soudeur MAG · PB','es'=>'p. ej. Examen de soldador MAG · PB'],
    'up.c_q3'            => ['de'=>'3. Norm / Referenz (optional)','en'=>'3. Norm / reference (optional)','tr'=>'3. Norm / referans (isteğe bağlı)','ru'=>'3. Норма / ссылка (необязательно)','ar'=>'3. المعيار / المرجع (اختياري)','fr'=>'3. Norme / référence (optionnel)','es'=>'3. Norma / referencia (opcional)'],
    'up.c_q3_ph'         => ['de'=>'z. B. EN ISO 9606 · 135 · PB · Stahl','en'=>'e.g. EN ISO 9606 · 135 · PB · steel','tr'=>'örn. EN ISO 9606 · 135 · PB · çelik','ru'=>'напр. EN ISO 9606 · 135 · PB · сталь','ar'=>'مثال: EN ISO 9606 · 135 · PB · فولاذ','fr'=>'p.ex. EN ISO 9606 · 135 · PB · acier','es'=>'p. ej. EN ISO 9606 · 135 · PB · acero'],
    'up.c_q4'            => ['de'=>'4. Ausgestellt am','en'=>'4. Issued on','tr'=>'4. Veriliş tarihi','ru'=>'4. Дата выдачи','ar'=>'4. تاريخ الإصدار','fr'=>'4. Délivré le','es'=>'4. Emitido el'],
    'up.c_q5'            => ['de'=>'5. Gültig bis','en'=>'5. Valid until','tr'=>'5. Geçerlilik sonu','ru'=>'5. Действителен до','ar'=>'5. صالح حتى','fr'=>'5. Valide jusqu\'au','es'=>'5. Válido hasta'],
    'up.c_q5_hint'       => ['de'=>'Lassen Sie leer, wenn das Zertifikat unbegrenzt gültig ist.','en'=>'Leave empty if the certificate is valid indefinitely.','tr'=>'Sertifika süresiz geçerliyse boş bırakın.','ru'=>'Оставьте пустым, если сертификат бессрочный.','ar'=>'اتركه فارغاً إذا كانت الشهادة صالحة بدون انتهاء.','fr'=>'Laissez vide si le certificat est valide indéfiniment.','es'=>'Deje vacío si el certificado es válido indefinidamente.'],
    'up.c_q6'            => ['de'=>'6. Zertifikats-Datei (PDF)','en'=>'6. Certificate file (PDF)','tr'=>'6. Sertifika dosyası (PDF)','ru'=>'6. Файл сертификата (PDF)','ar'=>'6. ملف الشهادة (PDF)','fr'=>'6. Fichier du certificat (PDF)','es'=>'6. Archivo del certificado (PDF)'],
    'up.c_note_html_comp' => ['de'=>'Das Zertifikat erscheint danach in <a href="dashboard-unternehmen.php#sec-certs">der Zertifikats-Übersicht</a>.','en'=>'The certificate will then appear in <a href="dashboard-unternehmen.php#sec-certs">the certificate overview</a>.','tr'=>'Sertifika daha sonra <a href="dashboard-unternehmen.php#sec-certs">sertifika listesinde</a> görünür.','ru'=>'Сертификат появится в <a href="dashboard-unternehmen.php#sec-certs">обзоре сертификатов</a>.','ar'=>'ستظهر الشهادة بعد ذلك في <a href="dashboard-unternehmen.php#sec-certs">نظرة عامة على الشهادات</a>.','fr'=>'Le certificat apparaîtra ensuite dans <a href="dashboard-unternehmen.php#sec-certs">l\'aperçu des certificats</a>.','es'=>'El certificado aparecerá en <a href="dashboard-unternehmen.php#sec-certs">la lista de certificados</a>.'],
    'up.c_note_html_part' => ['de'=>'Das Zertifikat erscheint danach in <a href="pruefungen.php">der Zertifikats-Übersicht</a>.','en'=>'The certificate will then appear in <a href="pruefungen.php">the certificate overview</a>.','tr'=>'Sertifika daha sonra <a href="pruefungen.php">sertifika listesinde</a> görünür.','ru'=>'Сертификат появится в <a href="pruefungen.php">обзоре сертификатов</a>.','ar'=>'ستظهر الشهادة بعد ذلك في <a href="pruefungen.php">نظرة عامة على الشهادات</a>.','fr'=>'Le certificat apparaîtra ensuite dans <a href="pruefungen.php">l\'aperçu des certificats</a>.','es'=>'El certificado aparecerá en <a href="pruefungen.php">la lista de certificados</a>.'],
]);

dash_head('Dokument hochladen');
?>
<style>
  /* Datei-Eingabefeld groß und freundlich */
  .file-drop{position:relative;border:2.5px dashed var(--slate-300);border-radius:var(--r);padding:32px 24px;text-align:center;background:var(--slate-50);transition:border-color .15s var(--ease),background .15s var(--ease);cursor:pointer}
  .file-drop:hover{border-color:var(--primary);background:var(--primary-50)}
  .file-drop input[type=file]{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%}
  .file-drop .fd-ico{display:grid;place-items:center;width:64px;height:64px;background:#fff;color:var(--primary);border-radius:16px;margin:0 auto 12px;border:1.5px solid var(--primary-100)}
  .file-drop .fd-ico svg{width:32px;height:32px}
  .file-drop b{display:block;color:var(--slate-900);font-size:1.05rem;font-weight:700;margin-bottom:4px}
  .file-drop small{display:block;color:var(--slate-500);font-size:.88rem;line-height:1.5}
  .file-drop.has-file{border-style:solid;border-color:var(--success);background:var(--success-50)}
  .file-drop.has-file .fd-ico{background:var(--success);color:#fff;border-color:var(--success)}
  .file-name{margin-top:10px;font-weight:700;color:var(--success);font-size:.94rem;display:none}
  .file-drop.has-file .file-name{display:block}

  /* Submit-Bereich */
  .submit-row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding-top:18px;margin-top:8px;border-top:1.5px solid var(--rule);flex-wrap:wrap}
  .submit-row .note{color:var(--slate-500);font-size:.88rem;line-height:1.5;max-width:46ch}
  .submit-row .btn{padding:14px 24px;font-size:1rem;min-height:52px}

  /* Tab-Wechsler */
  .tabs{display:flex;gap:8px;flex-wrap:wrap;background:#fff;padding:8px;border-radius:99px;border:1.5px solid var(--rule);width:fit-content}
  .tabs button{padding:10px 20px;border:0;background:transparent;color:var(--slate-700);border-radius:99px;font-size:.95rem;font-weight:700;cursor:pointer;transition:background .15s var(--ease),color .15s var(--ease);min-height:42px}
  .tabs button:hover{color:var(--primary)}
  .tabs button.active{background:var(--primary);color:#fff}
  .tab-panel{display:none}
  .tab-panel.active{display:block}
</style>
<?php
dash_topbar($currentUser);
dash_sidebar_open($currentUser, 'upload');
?>

<div class="page-head">
  <div class="pt">
    <h1 data-i18n="up.page_h1">Dokument hochladen</h1>
    <p data-i18n-html="up.page_lead_html">Laden Sie hier Lernmaterialien oder Zertifikate hoch. Erlaubt sind <strong>PDF, JPG und PNG</strong> bis zu 10 MB pro Datei.</p>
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
      <b data-i18n="<?= $flashType === 'ok' ? 'up.flash_ok' : 'up.flash_err' ?>"><?= $flashType === 'ok' ? 'Datei gespeichert' : 'Hochladen nicht möglich' ?></b>
      <span><?= e($flash) ?></span>
    </div>
  </div>
<?php endif; ?>

<!-- Tab-Wechsler -->
<div class="tabs" role="tablist">
  <button type="button" class="active" data-tab="material" role="tab" data-i18n="up.tab_material">Lernmaterial</button>
  <button type="button" data-tab="cert" role="tab" data-i18n="up.tab_cert">Zertifikat</button>
</div>

<!-- Tab 1: Material -->
<section class="panel tab-panel active" id="tab-material" role="tabpanel">
  <header class="panel-head">
    <h2>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
      <span data-i18n="up.m_section_h">Lernmaterial hochladen</span>
    </h2>
  </header>
  <div class="panel-body">
    <form method="post" enctype="multipart/form-data" class="form-grid">
      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
      <input type="hidden" name="kind" value="material">

      <div class="form-row">
        <div class="field">
          <label for="m_module" data-i18n="up.m_q1">1. Zu welchem Modul gehört die Datei?</label>
          <select id="m_module" name="module_id" required>
            <?php foreach ($modules as $m): ?>
              <option value="<?= e($m['id']) ?>" class="mod-opt" data-mod-id="<?= e($m['id']) ?>"><?= e($m['id'].' · '.$m['name_de']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="m_title"><span data-i18n="up.m_q2">2. Titel</span> <span class="req">*</span></label>
          <input type="text" id="m_title" name="title" placeholder="z. B. Schweißanweisung Position PA" required data-i18n-attr="placeholder:up.m_q2_ph">
        </div>
      </div>

      <div class="field">
        <label for="m_desc" data-i18n="up.m_q3">3. Kurze Beschreibung (optional)</label>
        <input type="text" id="m_desc" name="description" placeholder="z. B. Werkstoffkunde · Klassifikation" data-i18n-attr="placeholder:up.m_q3_ph">
        <span class="hint" data-i18n="up.m_q3_hint">Hilft beim Wiederfinden, ist aber nicht zwingend nötig.</span>
      </div>

      <div class="field">
        <label><span data-i18n="up.fd_section_h">4. Datei auswählen</span> <span class="req">*</span></label>
        <div class="file-drop">
          <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
          <div class="fd-ico">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M17 8l-5-5-5 5M12 3v12"/></svg>
          </div>
          <b data-i18n="up.fd_title">Datei zum Hochladen auswählen</b>
          <small data-i18n="up.fd_hint">PDF, JPG oder PNG · maximal 10 MB</small>
          <div class="file-name"></div>
        </div>
      </div>

      <div class="submit-row">
        <span class="note" data-i18n-html="up.m_note_html">Die Datei wird nach dem Hochladen sofort gespeichert. Sie kann später unter <a href="lernmaterialien.php">Lernmaterial</a> abgerufen werden.</span>
        <button type="submit" class="btn btn-primary">
          <span data-i18n="up.btn_upload">Hochladen</span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M17 8l-5-5-5 5M12 3v12"/></svg>
        </button>
      </div>
    </form>
  </div>
</section>

<!-- Tab 2: Zertifikat -->
<section class="panel tab-panel" id="tab-cert" role="tabpanel">
  <header class="panel-head">
    <h2>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
      <span data-i18n="up.c_section_h">Zertifikat hochladen</span>
    </h2>
  </header>
  <div class="panel-body">
    <?php if ($isCompany && empty($employees)): ?>
      <div class="notice n-info">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <div>
          <b data-i18n="up.c_no_emp_h">Erst Mitarbeitende anlegen</b>
          <span data-i18n-html="up.c_no_emp_p_html">Sie können Zertifikate nur Mitarbeitenden zuordnen. <a href="employees.php">Hier Mitarbeiter hinzufügen</a>.</span>
        </div>
      </div>
    <?php else: ?>
    <form method="post" enctype="multipart/form-data" class="form-grid">
      <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
      <input type="hidden" name="kind" value="cert">

      <?php if ($isCompany): ?>
      <div class="field">
        <label for="c_employee"><span data-i18n="up.c_q1_emp">1. Für welche Mitarbeiterin / welchen Mitarbeiter?</span> <span class="req">*</span></label>
        <select id="c_employee" name="employee_id" required>
          <option value="" data-i18n="up.c_q1_emp_ph">— bitte wählen —</option>
          <?php foreach ($employees as $emp): ?>
            <option value="<?= (int)$emp['id'] ?>"><?= e($emp['firstname'].' '.$emp['lastname']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php else: ?>
      <div class="field">
        <label for="c_module" data-i18n="up.c_q1_mod">1. Zu welchem Modul gehört das Zertifikat?</label>
        <select id="c_module" name="module_id">
          <option value="" data-i18n="up.c_q1_mod_ph">— optional, kein bestimmtes Modul —</option>
          <?php foreach ($modules as $m): ?>
            <option value="<?= e($m['id']) ?>" class="mod-opt" data-mod-id="<?= e($m['id']) ?>"><?= e($m['id'].' · '.$m['name_de']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>

      <div class="form-row">
        <div class="field">
          <label for="c_title"><span data-i18n="up.c_q2">2. Titel des Zertifikats</span> <span class="req">*</span></label>
          <input type="text" id="c_title" name="title" placeholder="z. B. Schweißerprüfung MAG · PB" required data-i18n-attr="placeholder:up.c_q2_ph">
        </div>
        <div class="field">
          <label for="c_norm" data-i18n="up.c_q3">3. Norm / Referenz (optional)</label>
          <input type="text" id="c_norm" name="norm_ref" placeholder="z. B. EN ISO 9606 · 135 · PB · Stahl" data-i18n-attr="placeholder:up.c_q3_ph">
        </div>
      </div>

      <div class="form-row">
        <div class="field">
          <label for="c_issued" data-i18n="up.c_q4">4. Ausgestellt am</label>
          <input type="date" id="c_issued" name="issued_date">
        </div>
        <div class="field">
          <label for="c_valid" data-i18n="up.c_q5">5. Gültig bis</label>
          <input type="date" id="c_valid" name="valid_until">
          <span class="hint" data-i18n="up.c_q5_hint">Lassen Sie leer, wenn das Zertifikat unbegrenzt gültig ist.</span>
        </div>
      </div>

      <div class="field">
        <label><span data-i18n="up.c_q6">6. Zertifikats-Datei (PDF)</span> <span class="req">*</span></label>
        <div class="file-drop">
          <input type="file" name="file" accept=".pdf,application/pdf" required>
          <div class="fd-ico">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
          </div>
          <b data-i18n="up.fd_pdf_title">PDF zum Hochladen auswählen</b>
          <small data-i18n="up.fd_pdf_hint">Nur PDF-Dateien · maximal 10 MB</small>
          <div class="file-name"></div>
        </div>
      </div>

      <div class="submit-row">
        <span class="note" data-i18n-html="<?= $isCompany ? 'up.c_note_html_comp' : 'up.c_note_html_part' ?>">Das Zertifikat erscheint danach in <a href="<?= $isCompany ? 'dashboard-unternehmen.php#sec-certs' : 'pruefungen.php' ?>">der Zertifikats-Übersicht</a>.</span>
        <button type="submit" class="btn btn-primary">
          <span data-i18n="up.btn_upload">Hochladen</span>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M17 8l-5-5-5 5M12 3v12"/></svg>
        </button>
      </div>
    </form>
    <?php endif; ?>
  </div>
</section>

<script>
  /* Modul-Namen in Selects übersetzen */
  window.MODULE_NAMES = <?= json_encode($modNames, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  (function(){
    function apply(){
      var lang = document.documentElement.lang || 'de';
      document.querySelectorAll('option.mod-opt[data-mod-id]').forEach(function(el){
        var id = el.getAttribute('data-mod-id');
        var entry = window.MODULE_NAMES[id];
        if (!entry) return;
        el.textContent = id + ' · ' + (entry[lang] || entry.de || '');
      });
    }
    apply();
    document.addEventListener('click', function(e){
      if (e.target.closest('[data-lang]')) setTimeout(apply, 50);
    });
  })();
</script>

<script>
  // Tab-Wechsler
  (function(){
    var tabs = document.querySelectorAll('.tabs button');
    var panels = document.querySelectorAll('.tab-panel');
    tabs.forEach(function(btn){
      btn.addEventListener('click', function(){
        var target = btn.dataset.tab;
        tabs.forEach(function(b){ b.classList.toggle('active', b === btn); });
        panels.forEach(function(p){ p.classList.toggle('active', p.id === 'tab-' + target); });
      });
    });

    // File-drop: zeige Dateinamen an
    document.querySelectorAll('.file-drop input[type=file]').forEach(function(input){
      input.addEventListener('change', function(){
        var drop = input.closest('.file-drop');
        var name = drop.querySelector('.file-name');
        if (input.files.length > 0) {
          drop.classList.add('has-file');
          name.textContent = '✓ ' + input.files[0].name;
        } else {
          drop.classList.remove('has-file');
          name.textContent = '';
        }
      });
    });
  })();
</script>

<?php dash_help_close(); ?>
