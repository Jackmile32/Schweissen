<?php
// =====================================================================
// lernmaterialien.php — Lernmaterialien für Teilnehmende (read-only)
// Zeigt: öffentliche Materialien + Materialien der belegten Module
// =====================================================================
$REQUIRED_USER_TYPE = 'participant';
require __DIR__ . '/auth_check.php';
require __DIR__ . '/_helpers.php';

$uid = (int)$currentUser['id'];

// ---------- Filter aus Query ----------
$moduleFilter = $_GET['module'] ?? 'all';
$sort         = $_GET['sort']   ?? 'module';

// ---------- Module-Lookup ----------
$moduleNames = [];
$moduleOrder = [];
foreach ($pdo->query('SELECT id, iso_code, name_de, sort_order FROM modules ORDER BY sort_order') as $m) {
    $moduleNames[$m['id']] = $m;
    $moduleOrder[$m['id']] = (int)$m['sort_order'];
}

// ---------- Belegte/aktive Module ----------
$stmt = $pdo->prepare('SELECT module_id, status FROM enrollments WHERE user_id = ?');
$stmt->execute([$uid]);
$enrolledStatusByMod = [];
$activeModIds = [];
$enrolledModIds = [];
foreach ($stmt as $r) {
    $enrolledStatusByMod[$r['module_id']] = $r['status'];
    $enrolledModIds[] = $r['module_id'];
    if (in_array($r['status'], ['active','completed'], true)) {
        $activeModIds[] = $r['module_id'];
    }
}

// ---------- Materialien laden ----------
$conds  = [];
$params = [];
if (!empty($enrolledModIds)) {
    $in = implode(',', array_fill(0, count($enrolledModIds), '?'));
    $conds[] = "(is_public = 1 OR module_id IN ($in))";
    $params = array_merge($params, $enrolledModIds);
} else {
    $conds[] = 'is_public = 1';
}
if (preg_match('/^M[1-6]$/', $moduleFilter)) {
    $conds[] = 'module_id = ?';
    $params[] = $moduleFilter;
} elseif ($moduleFilter === 'active') {
    if (!empty($activeModIds)) {
        $in = implode(',', array_fill(0, count($activeModIds), '?'));
        $conds[] = "module_id IN ($in)";
        $params = array_merge($params, $activeModIds);
    } else {
        $conds[] = '1 = 0';
    }
}

switch ($sort) {
    case 'newest': $orderBy = 'created_at DESC, id DESC'; break;
    case 'name':   $orderBy = 'title ASC'; break;
    case 'size':   $orderBy = 'file_size_kb DESC, title ASC'; break;
    default:       $orderBy = 'module_id ASC, title ASC';
}

$sql = 'SELECT * FROM materials WHERE ' . implode(' AND ', $conds) . ' ORDER BY ' . $orderBy;
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$materials = $stmt->fetchAll();

$byModule = [];
foreach ($materials as $m) $byModule[$m['module_id']][] = $m;
uksort($byModule, fn($a, $b) => ($moduleOrder[$a] ?? 99) <=> ($moduleOrder[$b] ?? 99));

// Counts pro Modul
$countByModule = ['all' => 0, 'active' => 0];
foreach (['M1','M2','M3','M4','M5','M6'] as $mid) $countByModule[$mid] = 0;
$stmtA = $pdo->prepare('SELECT module_id, COUNT(*) AS c FROM materials WHERE ' . (empty($enrolledModIds) ? 'is_public = 1' : '(is_public = 1 OR module_id IN (' . implode(',', array_fill(0, count($enrolledModIds), '?')) . '))') . ' GROUP BY module_id');
$stmtA->execute(empty($enrolledModIds) ? [] : $enrolledModIds);
foreach ($stmtA as $r) {
    $countByModule[$r['module_id']] = (int)$r['c'];
    $countByModule['all'] += (int)$r['c'];
    if (in_array($r['module_id'], $activeModIds, true)) {
        $countByModule['active'] += (int)$r['c'];
    }
}

function fileIconSvg(string $type): string {
    $type = strtolower($type);
    if (in_array($type, ['jpg','jpeg','png','gif','webp'], true)) {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>';
    }
    if (in_array($type, ['mp4','mov','avi','mkv'], true)) {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>';
    }
    if (in_array($type, ['zip','rar','7z'], true)) {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 00-1-1.73l-7-4a2 2 0 00-2 0l-7 4A2 2 0 003 8v8a2 2 0 001 1.73l7 4a2 2 0 002 0l7-4A2 2 0 0021 16z"/></svg>';
    }
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="13" x2="15" y2="13"/><line x1="9" y1="17" x2="15" y2="17"/></svg>';
}
function fileColor(string $type): string {
    $type = strtolower($type);
    if ($type === 'pdf') return '#dc2626';
    if (in_array($type, ['doc','docx'], true)) return '#2563eb';
    if (in_array($type, ['xls','xlsx','csv'], true)) return '#16a34a';
    if (in_array($type, ['jpg','jpeg','png','gif','webp'], true)) return '#7c3aed';
    if (in_array($type, ['mp4','mov','avi','mkv'], true)) return '#ea580c';
    return '#64748b';
}

// Module-Namen aller Sprachen für JS bereitstellen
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
    'lm.page_h1'         => ['de'=>'Lernmaterial','en'=>'Learning Materials','tr'=>'Öğrenme Materyali','ru'=>'Учебные материалы','ar'=>'مواد التعلم','fr'=>'Matériel d\'apprentissage','es'=>'Material de estudio'],
    'lm.page_lead'       => ['de'=>'Hier finden Sie Skripte, Übungen und Sicherheits­unterlagen zum Herunterladen. Klicken Sie einfach auf eine Datei, um sie zu speichern.','en'=>'Here you\'ll find scripts, exercises and safety documents to download. Just click a file to save it.','tr'=>'Burada indirilebilir dokümanlar, alıştırmalar ve güvenlik belgeleri bulabilirsiniz. Kaydetmek için bir dosyaya tıklayın.','ru'=>'Здесь вы найдёте конспекты, упражнения и документы по безопасности для скачивания. Просто нажмите на файл, чтобы сохранить.','ar'=>'هنا تجد المذكرات والتمارين ومستندات السلامة للتنزيل. انقر على ملف لحفظه.','fr'=>'Vous trouverez ici des cours, exercices et documents de sécurité à télécharger. Cliquez sur un fichier pour l\'enregistrer.','es'=>'Aquí encuentra apuntes, ejercicios y documentos de seguridad para descargar. Haga clic en un archivo para guardarlo.'],
    'lm.search_ph'       => ['de'=>'Suchen…','en'=>'Search…','tr'=>'Ara…','ru'=>'Поиск…','ar'=>'بحث…','fr'=>'Rechercher…','es'=>'Buscar…'],
    'lm.search_aria'     => ['de'=>'Materialien durchsuchen','en'=>'Search materials','tr'=>'Materyalleri ara','ru'=>'Поиск материалов','ar'=>'البحث في المواد','fr'=>'Rechercher dans les matériels','es'=>'Buscar materiales'],
    'lm.filter_aria'     => ['de'=>'Modul-Filter','en'=>'Module filter','tr'=>'Modül filtresi','ru'=>'Фильтр модулей','ar'=>'تصفية الوحدات','fr'=>'Filtre de modules','es'=>'Filtro de módulos'],
    'lm.filter_all'      => ['de'=>'Alle','en'=>'All','tr'=>'Tümü','ru'=>'Все','ar'=>'الكل','fr'=>'Tous','es'=>'Todos'],
    'lm.filter_mine'     => ['de'=>'Meine Module','en'=>'My Modules','tr'=>'Modüllerim','ru'=>'Мои модули','ar'=>'وحداتي','fr'=>'Mes modules','es'=>'Mis módulos'],
    'lm.empty_h'         => ['de'=>'Noch keine Materialien','en'=>'No materials yet','tr'=>'Henüz materyal yok','ru'=>'Материалов пока нет','ar'=>'لا توجد مواد بعد','fr'=>'Pas encore de matériel','es'=>'Aún no hay materiales'],
    'lm.empty_filter_html'=> ['de'=>'Für diesen Filter gibt es keine Dateien. <a href="?module=all">Alle anzeigen</a>.','en'=>'No files for this filter. <a href="?module=all">Show all</a>.','tr'=>'Bu filtre için dosya yok. <a href="?module=all">Tümünü göster</a>.','ru'=>'Для этого фильтра файлов нет. <a href="?module=all">Показать все</a>.','ar'=>'لا توجد ملفات لهذا التصفية. <a href="?module=all">عرض الكل</a>.','fr'=>'Aucun fichier pour ce filtre. <a href="?module=all">Tout afficher</a>.','es'=>'No hay archivos para este filtro. <a href="?module=all">Mostrar todos</a>.'],
    'lm.empty_p'         => ['de'=>'Ihr Ausbilder lädt die Unterlagen bald hoch. Sobald etwas da ist, sehen Sie es hier.','en'=>'Your trainer will upload the documents soon. As soon as something is available, you\'ll see it here.','tr'=>'Eğitmeniniz belgeleri yakında yükleyecek. Bir şey eklenir eklenmez burada görünecek.','ru'=>'Ваш инструктор скоро загрузит документы. Как только что-то появится, вы увидите это здесь.','ar'=>'سيقوم مدربك بتحميل المستندات قريباً. ستراها هنا بمجرد توفرها.','fr'=>'Votre formateur téléversera bientôt les documents. Dès que quelque chose sera disponible, vous le verrez ici.','es'=>'Su formador subirá los documentos pronto. En cuanto haya algo, lo verá aquí.'],
    'lm.count_one'       => ['de'=>'Datei','en'=>'file','tr'=>'dosya','ru'=>'файл','ar'=>'ملف','fr'=>'fichier','es'=>'archivo'],
    'lm.count_more'      => ['de'=>'Dateien','en'=>'files','tr'=>'dosya','ru'=>'файлов','ar'=>'ملفات','fr'=>'fichiers','es'=>'archivos'],
    'lm.dl_aria'         => ['de'=>'Herunterladen','en'=>'Download','tr'=>'İndir','ru'=>'Скачать','ar'=>'تنزيل','fr'=>'Télécharger','es'=>'Descargar'],
    'lm.search_empty_t1' => ['de'=>'Keine Dateien gefunden für','en'=>'No files found for','tr'=>'Şunun için dosya bulunamadı:','ru'=>'Файлы не найдены для','ar'=>'لا توجد ملفات للبحث عن','fr'=>'Aucun fichier trouvé pour','es'=>'No se encontraron archivos para'],
    'lm.notice_h'        => ['de'=>'Eine Datei fehlt?','en'=>'Missing a file?','tr'=>'Dosya eksik mi?','ru'=>'Не хватает файла?','ar'=>'يفتقد ملف؟','fr'=>'Un fichier manquant ?','es'=>'¿Falta algún archivo?'],
    'lm.notice_p'        => ['de'=>'Falls Sie ein bestimmtes Dokument vermissen, fragen Sie einfach Ihren Ausbilder oder rufen Sie uns an. Wir helfen Ihnen gerne weiter.','en'=>'If you\'re missing a specific document, just ask your trainer or call us. We\'ll be glad to help.','tr'=>'Belirli bir belgeyi göremiyorsanız eğitmeninize sorun veya bizi arayın. Yardımcı olmaktan memnuniyet duyarız.','ru'=>'Если не хватает какого-то документа, спросите у инструктора или позвоните нам. Мы поможем.','ar'=>'إذا كان ينقصك مستند معين، فاسأل مدربك أو اتصل بنا. سنساعدك بكل سرور.','fr'=>'S\'il vous manque un document précis, demandez à votre formateur ou appelez-nous. Nous vous aiderons volontiers.','es'=>'Si le falta algún documento, pregunte a su formador o llámenos. Le ayudaremos con gusto.'],
]);

dash_head('Lernmaterial');
?>
<style>
  /* Such- + Filter-Toolbar */
  .toolbar{background:#fff;border:1.5px solid var(--rule);border-radius:var(--r);padding:18px 22px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;box-shadow:var(--shadow-1)}
  .search-box{position:relative;flex:1;min-width:260px;max-width:520px}
  .search-box svg{position:absolute;left:16px;top:50%;transform:translateY(-50%);width:18px;height:18px;color:var(--slate-400);pointer-events:none}
  .search-box input{width:100%;padding:14px 16px 14px 46px;font-size:1rem;border:1.5px solid var(--slate-300);border-radius:99px;background:#fff;color:var(--slate-900);transition:border-color .15s var(--ease),box-shadow .15s var(--ease);min-height:50px}
  .search-box input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(0,56,116,.15)}
  .filter-pills{display:flex;gap:8px;flex-wrap:wrap}
  .pill{display:inline-flex;align-items:center;gap:7px;padding:10px 16px;background:#fff;border:1.5px solid var(--slate-200);border-radius:99px;color:var(--slate-700);text-decoration:none;font-size:.92rem;font-weight:700;transition:background .15s var(--ease),color .15s var(--ease),border-color .15s var(--ease)}
  .pill:hover{background:var(--primary-50);color:var(--primary);border-color:var(--primary-100);text-decoration:none}
  .pill .count{display:inline-grid;place-items:center;min-width:22px;height:22px;padding:0 7px;background:var(--slate-100);color:var(--slate-600);border-radius:99px;font-size:.78rem;font-weight:700}
  .pill.active{background:var(--primary);color:#fff;border-color:var(--primary)}
  .pill.active .count{background:rgba(255,255,255,.25);color:#fff}

  /* Modul-Sektion */
  .mod-section{display:flex;flex-direction:column;gap:14px}
  .mod-head{display:flex;align-items:center;gap:14px;padding:18px 4px 8px;border-bottom:1.5px solid var(--rule);flex-wrap:wrap}
  .mod-head .mtag{display:inline-grid;place-items:center;height:32px;padding:0 14px;background:var(--primary);color:#fff;border-radius:99px;font-size:.86rem;font-weight:700;letter-spacing:.02em}
  .mod-head h3{margin:0;font-size:1.1rem;color:var(--slate-900);font-weight:700;letter-spacing:-.005em}
  .mod-head .mod-iso{font-size:.86rem;color:var(--slate-500)}
  .mod-head .mod-sub{font-size:.92rem;color:var(--slate-500);margin-left:auto}

  /* Material-Karten */
  .mat-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
  @media (max-width:760px){.mat-grid{grid-template-columns:1fr}}

  .mat-card{display:grid;grid-template-columns:64px 1fr auto;gap:16px;align-items:center;background:#fff;border:1.5px solid var(--rule);border-radius:var(--r);padding:18px;text-decoration:none;color:inherit;transition:border-color .15s var(--ease),box-shadow .15s var(--ease)}
  .mat-card:hover{border-color:var(--primary-100);box-shadow:var(--shadow-2);text-decoration:none;color:inherit}
  .mat-ico{flex:none;display:grid;place-items:center;width:64px;height:64px;background:var(--slate-50);border:1.5px solid var(--slate-200);border-radius:14px}
  .mat-ico svg{width:32px;height:32px}
  .mat-info{display:flex;flex-direction:column;gap:5px;min-width:0}
  .mat-info b{font-size:1rem;color:var(--slate-900);font-weight:700;line-height:1.3;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
  .mat-info small{font-size:.86rem;color:var(--slate-600);line-height:1.45;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
  .mat-meta{display:inline-flex;align-items:center;gap:8px;font-size:.78rem;color:var(--slate-500);margin-top:3px;flex-wrap:wrap}
  .mat-meta .file-pill{padding:3px 9px;background:var(--slate-100);color:var(--slate-700);border-radius:99px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;font-size:.7rem}
  .mat-dl{flex:none;display:inline-grid;place-items:center;width:48px;height:48px;color:var(--slate-400);border-radius:50%;background:var(--slate-50);transition:background .15s var(--ease),color .15s var(--ease)}
  .mat-card:hover .mat-dl{background:var(--primary);color:#fff}
  .mat-dl svg{width:22px;height:22px}

  .mat-card.hidden{display:none}
  .mod-section.empty-by-search{display:none}
  .search-empty{display:none;padding:32px;text-align:center;color:var(--slate-500);background:#fff;border:1.5px dashed var(--rule);border-radius:var(--r);font-size:1rem}
  .search-empty.show{display:block}
</style>
<?php
dash_topbar($currentUser);
dash_sidebar_open($currentUser, 'materials');
?>

<div class="page-head">
  <div class="pt">
    <h1 data-i18n="lm.page_h1">Lernmaterial</h1>
    <p data-i18n="lm.page_lead">Hier finden Sie Skripte, Übungen und Sicherheits­unterlagen zum Herunterladen. Klicken Sie einfach auf eine Datei, um sie zu speichern.</p>
  </div>
</div>

<!-- Such- und Filter-Toolbar -->
<div class="toolbar">
  <div class="search-box">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
    <input type="search" id="searchInput" placeholder="Suchen…" autocomplete="off" aria-label="Materialien durchsuchen" data-i18n-attr="placeholder:lm.search_ph|aria-label:lm.search_aria">
  </div>
  <div class="filter-pills" role="group" aria-label="Modul-Filter" data-i18n-attr="aria-label:lm.filter_aria">
    <a class="pill <?= $moduleFilter === 'all' ? 'active' : '' ?>" href="?module=all&sort=<?= e($sort) ?>"><span data-i18n="lm.filter_all">Alle</span> <span class="count"><?= $countByModule['all'] ?></span></a>
    <a class="pill <?= $moduleFilter === 'active' ? 'active' : '' ?>" href="?module=active&sort=<?= e($sort) ?>"><span data-i18n="lm.filter_mine">Meine Module</span> <span class="count"><?= $countByModule['active'] ?></span></a>
    <?php foreach (['M1','M2','M3','M4','M5','M6'] as $mid):
      if (!isset($countByModule[$mid]) || $countByModule[$mid] === 0) continue;
    ?>
      <a class="pill <?= $moduleFilter === $mid ? 'active' : '' ?>" href="?module=<?= e($mid) ?>&sort=<?= e($sort) ?>"><?= e($mid) ?> <span class="count"><?= $countByModule[$mid] ?></span></a>
    <?php endforeach; ?>
  </div>
</div>

<div id="resultsArea">
<?php if (empty($materials)): ?>
  <div class="empty">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
    <b data-i18n="lm.empty_h">Noch keine Materialien</b>
    <p>
      <?php if ($moduleFilter !== 'all'): ?>
        <span data-i18n-html="lm.empty_filter_html">Für diesen Filter gibt es keine Dateien. <a href="?module=all">Alle anzeigen</a>.</span>
      <?php else: ?>
        <span data-i18n="lm.empty_p">Ihr Ausbilder lädt die Unterlagen bald hoch. Sobald etwas da ist, sehen Sie es hier.</span>
      <?php endif; ?>
    </p>
  </div>
<?php else: ?>
  <?php foreach ($byModule as $modId => $mats):
    $modInfo  = $moduleNames[$modId] ?? null;
    $modName  = $modInfo['name_de'] ?? $modId;
    $modIso   = $modInfo['iso_code'] ?? '';
  ?>
  <section class="mod-section" data-module="<?= e($modId) ?>">
    <header class="mod-head">
      <span class="mtag"><?= e($modId) ?></span>
      <h3 class="mod-name" data-mod-id="<?= e($modId) ?>"><?= e($modName) ?></h3>
      <?php if ($modIso): ?><span class="mod-iso"><?= e($modIso) ?></span><?php endif; ?>
      <span class="mod-sub"><?= count($mats) ?> <span data-i18n="<?= count($mats) === 1 ? 'lm.count_one' : 'lm.count_more' ?>"><?= count($mats) === 1 ? 'Datei' : 'Dateien' ?></span></span>
    </header>
    <div class="mat-grid">
      <?php foreach ($mats as $mat):
        $type = strtolower($mat['file_type'] ?? 'pdf');
        $color = fileColor($type);
        $searchData = strtolower(($mat['title'] ?? '') . ' ' . ($mat['description'] ?? '') . ' ' . $type . ' ' . $modName);
      ?>
      <a class="mat-card" href="<?= e($mat['file_path']) ?>" download data-search="<?= e($searchData) ?>">
        <span class="mat-ico" style="color:<?= e($color) ?>"><?= fileIconSvg($type) ?></span>
        <div class="mat-info">
          <b><?= e($mat['title']) ?></b>
          <?php if (!empty($mat['description'])): ?><small><?= e($mat['description']) ?></small><?php endif; ?>
          <span class="mat-meta">
            <span class="file-pill"><?= e(strtoupper($type)) ?></span>
            <?php if (!empty($mat['file_size_kb'])): ?>
              <span>·</span><span><?= e(fmtFileSize((int)$mat['file_size_kb'])) ?></span>
            <?php endif; ?>
          </span>
        </div>
        <span class="mat-dl" aria-label="Herunterladen" data-i18n-attr="aria-label:lm.dl_aria">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M7 10l5 5 5-5M12 15V3"/></svg>
        </span>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endforeach; ?>

  <div id="searchEmpty" class="search-empty">
    <span data-i18n="lm.search_empty_t1">Keine Dateien gefunden für</span> „<span id="searchTerm"></span>".
  </div>
<?php endif; ?>
</div>

<div class="notice n-info">
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
  <div>
    <b data-i18n="lm.notice_h">Eine Datei fehlt?</b>
    <span data-i18n="lm.notice_p">Falls Sie ein bestimmtes Dokument vermissen, fragen Sie einfach Ihren Ausbilder oder rufen Sie uns an. Wir helfen Ihnen gerne weiter.</span>
  </div>
</div>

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

<script>
  // Client-seitige Suche
  (function(){
    var input = document.getElementById('searchInput');
    var cards = document.querySelectorAll('.mat-card');
    var sections = document.querySelectorAll('.mod-section');
    var emptyMsg = document.getElementById('searchEmpty');
    var termOut = document.getElementById('searchTerm');
    if (!input) return;
    function filter() {
      var q = input.value.trim().toLowerCase();
      var anyVisible = false;
      cards.forEach(function(c){
        var data = c.getAttribute('data-search') || '';
        var match = q === '' || data.indexOf(q) !== -1;
        c.classList.toggle('hidden', !match);
        if (match) anyVisible = true;
      });
      sections.forEach(function(s){
        var visibleInSection = s.querySelectorAll('.mat-card:not(.hidden)').length;
        s.classList.toggle('empty-by-search', visibleInSection === 0);
      });
      if (emptyMsg && termOut) {
        termOut.textContent = q;
        emptyMsg.classList.toggle('show', q !== '' && !anyVisible);
      }
    }
    input.addEventListener('input', filter);
  })();
</script>

<?php dash_help_close(); ?>
