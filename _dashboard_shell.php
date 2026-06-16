<?php
// =====================================================================
// _dashboard_shell.php — App-Shell-Layout (fixe Sidebar, Topbar)
//
// Verwendung in einer Seite (nach auth_check + _helpers):
//   dash_head('Mein Bereich');         // <head> + Basis-CSS
//   echo '<style>...page-css...</style>'; // optional: eigenes CSS
//   dash_topbar($currentUser);          // App-Topbar (Brand + Suche + User)
//   dash_sidebar_open($currentUser, 'home'); // Sidebar + öffnet <main>
//   // → eigener Content hier
//   dash_i18n_add([...]);               // optional: Seiten-eigene Übersetzungen
//   dash_help_close();                  // schließt main + shell + body + i18n-JS
// =====================================================================
declare(strict_types=1);

// =====================================================================
// i18n — Globale Wörterbuch-Sammlung
// Format: $GLOBALS['dash_i18n'][LANG][KEY] = "Übersetzung"
// Sprachen: de, en, tr, ru, ar, fr, es
// =====================================================================
if (!isset($GLOBALS['dash_i18n'])) {
    $GLOBALS['dash_i18n'] = [
        'de' => [], 'en' => [], 'tr' => [], 'ru' => [], 'ar' => [], 'fr' => [], 'es' => [],
    ];
}

/**
 * Fügt Übersetzungs-Keys hinzu (mergt mit vorhandenen).
 * @param array $dict Format: ['key.name' => ['de'=>..., 'en'=>..., 'tr'=>..., 'ru'=>..., 'ar'=>..., 'fr'=>..., 'es'=>...], ...]
 */
function dash_i18n_add(array $dict): void {
    foreach ($dict as $key => $values) {
        foreach (['de','en','tr','ru','ar','fr','es'] as $lang) {
            if (isset($values[$lang])) {
                $GLOBALS['dash_i18n'][$lang][$key] = $values[$lang];
            }
        }
    }
}

// ---- Standard-Wörterbuch (Sidebar, Account, gemeinsame Labels) ----
dash_i18n_add([
    // Account
    'sh.account_h'        => ['de'=>'Konto','en'=>'Account','tr'=>'Hesap','ru'=>'Аккаунт','ar'=>'الحساب','fr'=>'Compte','es'=>'Cuenta'],
    'sh.status_active'    => ['de'=>'Status: Aktiv','en'=>'Status: Active','tr'=>'Durum: Aktif','ru'=>'Статус: Активен','ar'=>'الحالة: نشط','fr'=>'Statut : Actif','es'=>'Estado: Activo'],
    'sh.status_admin'     => ['de'=>'Status: Admin','en'=>'Status: Admin','tr'=>'Durum: Yönetici','ru'=>'Статус: Админ','ar'=>'الحالة: مشرف','fr'=>'Statut : Admin','es'=>'Estado: Admin'],
    // Portal-Group
    'sh.group_portal'     => ['de'=>'Portal','en'=>'Portal','tr'=>'Portal','ru'=>'Портал','ar'=>'البوابة','fr'=>'Portail','es'=>'Portal'],
    'sh.group_admin'      => ['de'=>'Verwaltung','en'=>'Administration','tr'=>'Yönetim','ru'=>'Управление','ar'=>'الإدارة','fr'=>'Administration','es'=>'Administración'],
    'sh.group_acc_mgmt'   => ['de'=>'Konto-Verwaltung','en'=>'Account Management','tr'=>'Hesap Yönetimi','ru'=>'Управление аккаунтом','ar'=>'إدارة الحساب','fr'=>'Gestion du compte','es'=>'Gestión de cuenta'],
    // Sidebar-Nav (Teilnehmer)
    'sh.nav_overview'     => ['de'=>'Übersicht','en'=>'Overview','tr'=>'Genel Bakış','ru'=>'Обзор','ar'=>'نظرة عامة','fr'=>'Vue d\'ensemble','es'=>'Resumen'],
    'sh.nav_schedule'     => ['de'=>'Stundenplan','en'=>'Schedule','tr'=>'Ders Programı','ru'=>'Расписание','ar'=>'الجدول','fr'=>'Emploi du temps','es'=>'Horario'],
    'sh.nav_materials'    => ['de'=>'Lernmaterial','en'=>'Learning Materials','tr'=>'Öğrenme Materyali','ru'=>'Учебные материалы','ar'=>'مواد التعلم','fr'=>'Matériel d\'apprentissage','es'=>'Material de estudio'],
    'sh.nav_certs'        => ['de'=>'Zertifikate','en'=>'Certificates','tr'=>'Sertifikalar','ru'=>'Сертификаты','ar'=>'الشهادات','fr'=>'Certificats','es'=>'Certificados'],
    'sh.nav_booking'      => ['de'=>'Schulung buchen','en'=>'Book Training','tr'=>'Eğitim rezerve et','ru'=>'Записаться на обучение','ar'=>'حجز تدريب','fr'=>'Réserver une formation','es'=>'Reservar formación'],
    'sh.nav_upload'       => ['de'=>'Dokument hochladen','en'=>'Upload Document','tr'=>'Belge yükle','ru'=>'Загрузить документ','ar'=>'رفع مستند','fr'=>'Téléverser un document','es'=>'Subir documento'],
    'sh.nav_profile'      => ['de'=>'Profil','en'=>'Profile','tr'=>'Profil','ru'=>'Профиль','ar'=>'الملف الشخصي','fr'=>'Profil','es'=>'Perfil'],
    'sh.nav_settings'     => ['de'=>'Einstellungen','en'=>'Settings','tr'=>'Ayarlar','ru'=>'Настройки','ar'=>'الإعدادات','fr'=>'Paramètres','es'=>'Ajustes'],
    // Firmenkonto-spezifisch
    'sh.nav_employees'    => ['de'=>'Mitarbeitende','en'=>'Employees','tr'=>'Çalışanlar','ru'=>'Сотрудники','ar'=>'الموظفون','fr'=>'Employés','es'=>'Empleados'],
    'sh.nav_trainings'    => ['de'=>'Aktive Schulungen','en'=>'Active Trainings','tr'=>'Aktif Eğitimler','ru'=>'Активные тренинги','ar'=>'التدريبات النشطة','fr'=>'Formations actives','es'=>'Formaciones activas'],
    'sh.nav_invoices'     => ['de'=>'Rechnungen','en'=>'Invoices','tr'=>'Faturalar','ru'=>'Счета','ar'=>'الفواتير','fr'=>'Factures','es'=>'Facturas'],
    // Bottom-Sidebar
    'sh.bottom_help'      => ['de'=>'Hilfe & Kontakt','en'=>'Help & Contact','tr'=>'Yardım & İletişim','ru'=>'Помощь и контакты','ar'=>'مساعدة واتصال','fr'=>'Aide & Contact','es'=>'Ayuda y contacto'],
    'sh.bottom_logout'    => ['de'=>'Abmelden','en'=>'Log Out','tr'=>'Çıkış yap','ru'=>'Выйти','ar'=>'تسجيل الخروج','fr'=>'Se déconnecter','es'=>'Cerrar sesión'],
    'sh.badge_soon'       => ['de'=>'Bald','en'=>'Soon','tr'=>'Yakında','ru'=>'Скоро','ar'=>'قريباً','fr'=>'Bientôt','es'=>'Pronto'],
    // Hilfe-Sektion am Seitenende
    'sh.help_h'           => ['de'=>'Brauchen Sie Hilfe?','en'=>'Need help?','tr'=>'Yardıma mı ihtiyacınız var?','ru'=>'Нужна помощь?','ar'=>'هل تحتاج إلى مساعدة؟','fr'=>'Besoin d\'aide ?','es'=>'¿Necesita ayuda?'],
    'sh.help_p'           => ['de'=>'Rufen Sie uns an oder schreiben Sie eine E-Mail — wir antworten in 1–2 Werktagen.','en'=>'Call us or send an email — we reply within 1–2 working days.','tr'=>'Bizi arayın veya e-posta gönderin — 1–2 iş günü içinde yanıtlıyoruz.','ru'=>'Позвоните нам или напишите — мы отвечаем в течение 1–2 рабочих дней.','ar'=>'اتصل بنا أو راسلنا بالبريد الإلكتروني — نرد خلال 1–2 يوم عمل.','fr'=>'Appelez-nous ou écrivez-nous — réponse sous 1 à 2 jours ouvrés.','es'=>'Llámenos o envíenos un correo — respondemos en 1–2 días hábiles.'],
    'sh.help_call'        => ['de'=>'Anrufen','en'=>'Call','tr'=>'Ara','ru'=>'Позвонить','ar'=>'اتصل','fr'=>'Appeler','es'=>'Llamar'],
    'sh.help_mail'        => ['de'=>'E-Mail schreiben','en'=>'Send Email','tr'=>'E-posta gönder','ru'=>'Написать e-mail','ar'=>'إرسال بريد','fr'=>'Écrire un e-mail','es'=>'Enviar correo'],
    // Topbar
    'sh.lang_label'       => ['de'=>'Sprache','en'=>'Language','tr'=>'Dil','ru'=>'Язык','ar'=>'اللغة','fr'=>'Langue','es'=>'Idioma'],
]);

/** Gibt den <head> inkl. Basis-Styles aus. */
function dash_head(string $title): void {
    $titleEsc = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    ?>
<!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
  <meta name="theme-color" content="#003874" />
  <meta name="robots" content="noindex, nofollow" />
  <title><?= $titleEsc ?> · BC BildungsCenter Cologne</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />
  <link rel="icon" href="data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'><rect width='64' height='64' rx='4' fill='%23003874'/><text x='50%25' y='56%25' text-anchor='middle' font-family='Inter,Arial,sans-serif' font-size='26' font-weight='800' fill='%23ffffff' dominant-baseline='middle' letter-spacing='-1'>BC</text></svg>" />
  <style>
    *,*::before,*::after{box-sizing:border-box}
    :root{
      --primary:#003874;--primary-700:#002a5a;--primary-800:#001e42;
      --primary-50:#e8f0f8;--primary-100:#d1e1f0;
      --accent:#d97706;--accent-600:#b45309;--accent-50:#fef3e2;--accent-100:#fde5c4;
      --success:#15803d;--success-50:#dcfce7;--success-100:#bbf7d0;
      --warn:#b45309;--warn-50:#fffbeb;--warn-100:#fde68a;
      --danger:#b91c1c;--danger-50:#fee2e2;--danger-100:#fecaca;
      --slate-900:#0f172a;--slate-800:#1e293b;--slate-700:#334155;--slate-600:#475569;
      --slate-500:#64748b;--slate-400:#94a3b8;--slate-300:#cbd5e1;--slate-200:#e2e8f0;
      --slate-100:#f1f5f9;--slate-50:#f8fafc;
      --tone:#f8fafc;--rule:#e2e8f0;
      --r:12px;--r-sm:8px;--r-xs:6px;
      --shadow-1:0 1px 2px rgba(15,23,42,.04),0 1px 3px rgba(15,23,42,.06);
      --shadow-2:0 4px 14px rgba(15,23,42,.08);
      --shadow-3:0 8px 24px rgba(15,23,42,.10);
      --ease:cubic-bezier(.4,0,.2,1);
      --side-w: 264px;
      --top-h: 56px;
    }

    html{font-size:16px}
    body{font-family:Inter,system-ui,-apple-system,BlinkMacSystemFont,sans-serif;background:var(--tone);color:var(--slate-900);margin:0;line-height:1.55;-webkit-font-smoothing:antialiased}
    a{color:var(--primary);text-decoration:none}
    a:hover{color:var(--accent-600);text-decoration:underline}
    button,a,input,select,textarea{font-family:inherit}

    .skip{position:absolute;left:-9999px;top:8px;background:var(--primary);color:#fff;padding:10px 16px;border-radius:6px;font-weight:700;z-index:1000}
    .skip:focus{left:8px}

    /* ============== App-Shell Layout ============== */
    .app-shell{
      display:grid;
      grid-template-columns:var(--side-w) 1fr;
      grid-template-rows:var(--top-h) 1fr;
      grid-template-areas:
        "side top"
        "side main";
      min-height:100vh;
    }

    /* Top-Bar — kompakt mit Page-Title + Kontext + User-Pille */
    .app-top{
      grid-area:top;
      background:#fff;
      border-bottom:1px solid var(--rule);
      display:flex;align-items:center;gap:12px;
      padding:0 18px 0 0;  /* links kein Padding — Brand sitzt direkt in Sidebar-Spalte */
      position:sticky;top:0;z-index:30;
    }

    /* Page-Title-Block: Hauptinhalt der Topbar */
    .app-top .app-page{
      display:flex;flex-direction:column;justify-content:center;line-height:1.15;
      padding-left:20px;min-width:0;flex:1;
    }
    .app-top .app-page .p-context{
      display:inline-flex;align-items:center;gap:6px;
      color:var(--slate-500);font-size:.7rem;font-weight:700;
      letter-spacing:.08em;text-transform:uppercase;margin-bottom:2px;
    }
    .app-top .app-page .p-context svg{width:12px;height:12px;color:var(--slate-300);flex:none}
    .app-top .app-page .p-title{
      font-size:.98rem;color:var(--slate-900);font-weight:700;
      letter-spacing:-.01em;
      overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
    }

    .app-top .app-right{display:flex;align-items:center;gap:8px;margin-left:auto;flex:none}

    /* Sprach-Schalter */
    .lang-switch{position:relative}
    .lang-toggle{display:inline-flex;align-items:center;gap:7px;padding:6px 12px 6px 10px;background:#fff;border:1px solid var(--slate-200);border-radius:99px;color:var(--slate-700);font:inherit;font-size:.82rem;font-weight:600;cursor:pointer;transition:border-color .15s var(--ease),background .15s var(--ease)}
    .lang-toggle:hover{border-color:var(--primary);background:var(--slate-50)}
    .lang-toggle svg{width:15px;height:15px;color:var(--slate-500)}
    .lang-toggle .lang-current{letter-spacing:.04em}
    .lang-menu{position:absolute;top:calc(100% + 6px);right:0;background:#fff;border:1px solid var(--slate-200);border-radius:10px;box-shadow:var(--shadow-3);padding:6px;display:flex;flex-direction:column;gap:1px;min-width:170px;z-index:50}
    .lang-menu[hidden]{display:none}
    .lang-menu button{text-align:left;padding:9px 12px;background:transparent;border:0;border-radius:6px;color:var(--slate-700);font:inherit;font-size:.88rem;font-weight:500;cursor:pointer;transition:background .12s var(--ease)}
    .lang-menu button:hover{background:var(--slate-100);color:var(--slate-900)}
    .lang-menu button[aria-current="true"]{background:var(--primary-50);color:var(--primary);font-weight:700}
    /* RTL (Arabisch) — Layout-Anpassung */
    html[dir="rtl"] .lang-menu{left:0;right:auto}
    html[dir="rtl"] .app-top .app-right{margin-left:0;margin-right:auto}

    /* User-Pille — schlank, zeigt Name + Rolle */
    .app-top .user-pill{
      display:inline-flex;align-items:center;gap:9px;
      padding:4px 14px 4px 4px;background:#fff;border:1px solid var(--slate-200);
      border-radius:99px;color:var(--slate-700);text-decoration:none;
      transition:border-color .15s var(--ease),background .15s var(--ease);
    }
    .app-top .user-pill:hover{border-color:var(--primary);background:var(--slate-50);text-decoration:none;color:var(--slate-900)}
    .app-top .user-pill .avatar{
      display:grid;place-items:center;width:28px;height:28px;border-radius:50%;
      background:linear-gradient(135deg,#3b82f6,#06b6d4);
      color:#fff;font-weight:700;font-size:.74rem;letter-spacing:-.02em;flex:none;
    }
    .app-top .user-pill .user-text{
      display:flex;flex-direction:column;line-height:1.15;text-align:left;
    }
    .app-top .user-pill .user-text b{
      font-size:.82rem;color:var(--slate-900);font-weight:700;
      max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
    }
    .app-top .user-pill .user-text small{
      font-size:.62rem;color:var(--slate-500);font-weight:600;letter-spacing:.06em;
      text-transform:uppercase;margin-top:1px;
      max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
    }
    @media (max-width:760px){
      .app-top .user-pill .user-text{display:none}
      .app-top .user-pill{padding:4px}
    }

    /* Sidebar */
    .app-side{
      grid-area:side;
      background:#fff;
      border-right:1px solid var(--rule);
      display:flex;flex-direction:column;
      position:sticky;top:0;
      height:100vh;overflow-y:auto;
      z-index:20;
    }
    /* Brand (steht IN der Sidebar-Spalte, links neben der Topbar) */
    .side-brand{
      display:flex;align-items:center;gap:10px;
      padding:0 18px;height:var(--top-h);
      border-bottom:1px solid var(--rule);
      border-right:1px solid var(--rule);
      text-decoration:none;color:var(--slate-900);
      flex:none;background:#fff;
      transition:background .15s var(--ease);
    }
    .side-brand:hover{background:var(--slate-50);text-decoration:none;color:var(--slate-900)}
    .side-brand .b-mark{
      display:inline-grid;place-items:center;width:32px;height:32px;
      background:var(--slate-900);color:#fff;font-weight:800;
      font-size:.78rem;border-radius:7px;letter-spacing:-.02em;
    }
    .side-brand .b-mark svg{width:16px;height:16px}
    .side-brand .b-text{display:flex;flex-direction:column;line-height:1.1}
    .side-brand .b-text b{font-size:.9rem;color:var(--slate-900);font-weight:700}
    .side-brand .b-text small{font-size:.6rem;color:var(--slate-500);letter-spacing:.1em;text-transform:uppercase;font-weight:600;margin-top:2px}
    .side-brand:hover{text-decoration:none;color:var(--slate-900)}

    /* Sidebar-Inhalt scrollt */
    .side-body{
      padding:20px 16px 16px;
      flex:1;
      display:flex;flex-direction:column;
      overflow-y:auto;
    }

    /* Gruppen-Überschrift */
    .side-group{margin-bottom:18px}
    .side-group h4{
      margin:0 0 8px;padding:0 10px;
      font-size:.66rem;letter-spacing:.14em;
      text-transform:uppercase;color:var(--slate-500);
      font-weight:700;
    }

    /* Account-Karte oben */
    .account-card{
      display:flex;align-items:center;gap:11px;
      padding:11px 12px;background:var(--slate-100);
      border-radius:var(--r-sm);
    }
    .account-card .ac-avatar{
      display:inline-grid;place-items:center;width:32px;height:32px;border-radius:8px;
      background:var(--slate-900);color:#fff;font-weight:700;font-size:.78rem;letter-spacing:-.02em;flex:none;
    }
    .account-card .ac-info{display:flex;flex-direction:column;min-width:0}
    .account-card .ac-info b{color:var(--slate-900);font-size:.88rem;font-weight:700;line-height:1.2;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .account-card .ac-info small{
      display:inline-flex;align-items:center;gap:5px;
      color:var(--slate-500);font-size:.74rem;line-height:1.3;margin-top:2px;
    }
    .account-card .ac-info small::before{
      content:"";width:6px;height:6px;background:var(--success);
      border-radius:50%;flex:none;
    }

    /* Nav-Liste */
    .side-nav{list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:1px}
    .side-nav a{
      display:flex;align-items:center;gap:11px;
      padding:9px 10px;border-radius:var(--r-sm);
      color:var(--slate-700);text-decoration:none;
      font-size:.92rem;font-weight:500;
      transition:background .15s var(--ease),color .15s var(--ease);
    }
    .side-nav a svg{
      width:17px;height:17px;flex:none;
      color:var(--slate-500);transition:color .15s var(--ease);
    }
    .side-nav a:hover{background:var(--slate-100);color:var(--slate-900);text-decoration:none}
    .side-nav a:hover svg{color:var(--slate-700)}
    .side-nav a.active{
      background:var(--slate-100);color:var(--slate-900);font-weight:600;
    }
    .side-nav a.active svg{color:var(--primary)}
    .side-nav .badge{
      margin-left:auto;padding:2px 8px;background:var(--slate-200);
      color:var(--slate-600);font-size:.62rem;font-weight:700;
      letter-spacing:.08em;border-radius:99px;text-transform:uppercase;
    }

    /* Pinned bottom (Hilfe + Logout) */
    .side-bottom{
      margin-top:auto;padding-top:14px;
      border-top:1px solid var(--rule);
      display:flex;flex-direction:column;gap:1px;
    }
    .side-bottom a{
      display:flex;align-items:center;gap:11px;
      padding:9px 10px;border-radius:var(--r-sm);
      color:var(--slate-700);text-decoration:none;
      font-size:.92rem;font-weight:500;
      transition:background .15s var(--ease),color .15s var(--ease);
    }
    .side-bottom a svg{width:17px;height:17px;flex:none;color:var(--slate-500);transition:color .15s var(--ease)}
    .side-bottom a:hover{background:var(--slate-100);color:var(--slate-900);text-decoration:none}
    .side-bottom a:hover svg{color:var(--slate-700)}
    .side-bottom a.danger:hover{color:var(--danger);background:var(--danger-50)}
    .side-bottom a.danger:hover svg{color:var(--danger)}

    /* Hauptbereich */
    .app-main{
      grid-area:main;
      background:var(--tone);
      padding:32px clamp(20px,3vw,40px) 60px;
      min-width:0;
    }
    .app-main > .main-inner{
      max-width:1080px;margin:0 auto;
      display:flex;flex-direction:column;gap:22px;
    }

    /* Seitenkopf */
    .page-head{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;flex-wrap:wrap;padding-bottom:6px}
    .page-head .pt h1{margin:0 0 6px;font-size:clamp(1.5rem,1.5vw + 1rem,2rem);font-weight:700;letter-spacing:-.015em;line-height:1.2;color:var(--slate-900)}
    .page-head .pt p{margin:0;color:var(--slate-600);font-size:1rem;line-height:1.55;max-width:60ch}
    .page-head .actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap}

    /* Buttons */
    .btn{display:inline-flex;align-items:center;gap:8px;padding:10px 16px;background:#fff;color:var(--slate-700);border:1px solid var(--slate-200);border-radius:99px;font-size:.9rem;font-weight:600;cursor:pointer;text-decoration:none;transition:border-color .15s var(--ease),color .15s var(--ease),background .15s var(--ease);min-height:40px}
    .btn:hover{border-color:var(--primary);color:var(--primary);text-decoration:none;background:var(--slate-50)}
    .btn svg{width:15px;height:15px}
    .btn.btn-primary{background:var(--primary);color:#fff;border-color:var(--primary)}
    .btn.btn-primary:hover{background:var(--primary-700);border-color:var(--primary-700);color:#fff}
    .btn.btn-acc{background:var(--accent);color:#fff;border-color:var(--accent)}
    .btn.btn-acc:hover{background:var(--accent-600);border-color:var(--accent-600);color:#fff}

    /* Panel (Section-Card) */
    .panel{background:#fff;border:1px solid var(--rule);border-radius:var(--r);box-shadow:var(--shadow-1);overflow:hidden}
    .panel-head{padding:20px 24px 14px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
    .panel-head h2{margin:0;font-size:1.05rem;font-weight:700;color:var(--slate-900);letter-spacing:-.005em;display:flex;align-items:center;gap:10px}
    .panel-head h2 svg{width:20px;height:20px;color:var(--primary)}
    .panel-head .head-meta{font-size:.84rem;color:var(--slate-500)}
    .panel-head .more{color:var(--primary);font-size:.86rem;font-weight:600;text-decoration:none;display:inline-flex;align-items:center;gap:4px}
    .panel-head .more:hover{color:var(--accent-600);text-decoration:underline}
    .panel-head .more svg{width:13px;height:13px}
    .panel-body{padding:0 24px 24px}
    .panel-body.tight{padding:0;overflow-x:auto;-webkit-overflow-scrolling:touch}

    /* Notice */
    .notice{display:flex;align-items:flex-start;gap:14px;padding:16px 20px;border-radius:var(--r-sm);font-size:.92rem;line-height:1.55;border:1px solid;border-left-width:4px}
    .notice svg{flex:none;width:20px;height:20px;margin-top:2px}
    .notice b{display:block;margin-bottom:3px;font-size:.96rem}
    .notice.n-info{background:var(--primary-50);border-color:var(--primary-100);border-left-color:var(--primary);color:var(--slate-800)}
    .notice.n-info svg{color:var(--primary)} .notice.n-info b{color:var(--slate-900)} .notice.n-info a{color:var(--primary);font-weight:700;text-decoration:underline}
    .notice.n-ok{background:var(--success-50);border-color:var(--success-100);border-left-color:#16a34a;color:#14532d}
    .notice.n-ok svg{color:#16a34a} .notice.n-ok b{color:#14532d}
    .notice.n-warn{background:var(--warn-50);border-color:var(--warn-100);border-left-color:#f59e0b;color:#78350f}
    .notice.n-warn svg{color:#f59e0b} .notice.n-warn b{color:#92400e}
    .notice.n-error{background:var(--danger-50);border-color:var(--danger-100);border-left-color:var(--danger);color:#7f1d1d}
    .notice.n-error svg{color:var(--danger)} .notice.n-error b{color:#7f1d1d}

    /* Empty State */
    .empty{padding:48px 24px;text-align:center;color:var(--slate-500);background:#fff;border:1px dashed var(--rule);border-radius:var(--r)}
    .empty svg{width:54px;height:54px;color:var(--slate-300);margin:0 auto 12px;display:block}
    .empty b{display:block;color:var(--slate-700);font-size:1.02rem;margin-bottom:6px;font-weight:700}
    .empty p{margin:0 auto;max-width:46ch;font-size:.92rem;line-height:1.55}
    .empty a{color:var(--primary);font-weight:700}

    /* Form-Helper */
    .form-grid{display:grid;gap:16px}
    .form-row{display:grid;grid-template-columns:1fr 1fr;gap:16px}
    @media (max-width:680px){.form-row{grid-template-columns:1fr}}
    .field{display:flex;flex-direction:column;gap:6px}
    .field label{font-weight:600;color:var(--slate-800);font-size:.9rem}
    .field label .req{color:var(--accent-600);margin-left:3px}
    .field .hint{font-size:.82rem;color:var(--slate-500);line-height:1.5}
    .field input[type=text],.field input[type=email],.field input[type=number],.field input[type=date],.field input[type=password],.field select,.field textarea{
      width:100%;padding:11px 14px;background:#fff;border:1px solid var(--slate-300);
      border-radius:var(--r-sm);font-size:.95rem;color:var(--slate-900);
      transition:border-color .15s var(--ease),box-shadow .15s var(--ease);min-height:42px;
    }
    .field input:focus,.field select:focus,.field textarea:focus{
      outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(0,56,116,.1);
    }
    .field textarea{min-height:110px;resize:vertical;line-height:1.55}

    /* Help block (am Seitenende, optional) */
    .help{background:#fff;border:1px solid var(--primary-100);border-radius:var(--r);padding:24px 28px;display:grid;grid-template-columns:auto 1fr auto;gap:20px;align-items:center}
    .help .h-ico{display:grid;place-items:center;width:54px;height:54px;background:var(--primary-50);color:var(--primary);border-radius:14px;flex:none}
    .help .h-ico svg{width:28px;height:28px}
    .help .h-content h3{margin:0 0 4px;font-size:1.05rem;color:var(--slate-900);font-weight:700;letter-spacing:-.005em}
    .help .h-content p{margin:0;color:var(--slate-600);font-size:.9rem;line-height:1.55}
    .help .h-actions{display:flex;gap:10px;flex-wrap:wrap}
    .help .h-actions a{display:inline-flex;align-items:center;gap:7px;padding:10px 16px;border-radius:99px;font-weight:700;font-size:.88rem;text-decoration:none;transition:transform .15s var(--ease)}
    .help .h-actions a:hover{transform:translateY(-1px);text-decoration:none}
    .help .h-actions a svg{width:15px;height:15px}
    .help .h-actions .a-call{background:var(--primary);color:#fff}
    .help .h-actions .a-call:hover{background:var(--primary-700);color:#fff}
    .help .h-actions .a-mail{background:#fff;color:var(--primary);border:1px solid var(--primary-100)}
    .help .h-actions .a-mail:hover{border-color:var(--primary);color:var(--primary)}
    @media (max-width:820px){
      .help{grid-template-columns:1fr;text-align:center}
      .help .h-ico,.help .h-actions{justify-self:center}
      .help .h-actions{flex-direction:column;width:100%}
      .help .h-actions a{justify-content:center;width:100%}
    }

    /* ============== Mobile-Anpassung ============== */
    .mobile-burger{display:none}
    @media (max-width:980px){
      .app-shell{
        grid-template-columns:1fr;
        grid-template-rows:var(--top-h) 1fr;
        grid-template-areas:"top" "main";
      }
      .app-side{
        position:fixed;top:0;left:0;
        width:var(--side-w);height:100vh;
        transform:translateX(-100%);
        transition:transform .25s var(--ease);
        box-shadow:var(--shadow-3);
      }
      .app-side.open{transform:translateX(0)}
      /* Backdrop */
      .side-backdrop{
        display:none;position:fixed;inset:0;
        background:rgba(15,23,42,.5);z-index:15;
      }
      .side-backdrop.show{display:block}

      .app-top{padding:0 16px}
      .mobile-burger{
        display:inline-grid;place-items:center;width:38px;height:38px;
        background:transparent;border:0;border-radius:50%;color:var(--slate-700);
        cursor:pointer;margin-right:6px;
      }
      .mobile-burger:hover{background:var(--slate-100)}
      .mobile-burger svg{width:22px;height:22px}
      /* Mobile-Brand zeigen wenn keine Sidebar in der Topbar-Zeile */
      .mobile-brand{
        display:inline-flex;align-items:center;gap:10px;text-decoration:none;color:var(--slate-900);
      }
      .mobile-brand .b-mark{
        display:inline-grid;place-items:center;width:32px;height:32px;
        background:var(--slate-900);color:#fff;font-weight:800;font-size:.78rem;border-radius:8px;
      }
      .mobile-brand b{font-size:.94rem;font-weight:700}
    }
    @media (min-width:981px){
      .mobile-brand,.mobile-burger,.side-backdrop{display:none}
    }
  </style>
    <?php
}

/**
 * Top-Bar mit Page-Title + User-Pille.
 *
 * @param array  $user           current user data
 * @param string $pageTitle      Hauptzeile in der Topbar (z.B. „Maxim Muster")
 * @param string $contextLabel   Kleine Eyebrow oben (z.B. „Admin › Kunden")
 */
function dash_topbar(array $user, string $pageTitle = '', string $contextLabel = ''): void {
    $type = $user['user_type'] ?? '';
    $home = $type === 'admin' ? 'admin.php'
          : ($type === 'company' ? 'dashboard-unternehmen.php' : 'dashboard.php');
    $name = $user['display_name'] ?? '—';
    $role = $user['display_role'] ?? '';
    $initials = $user['avatar_initials'] ?? '?';

    // Defaults automatisch ableiten
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($contextLabel === '') {
        $ctxMap = [
            'admin.php'                  => 'Admin',
            'admin-user.php'             => 'Admin › Kunden',
            'admin-list.php'             => 'Admin › Listen',
            'dashboard.php'              => 'Teilnehmer-Portal',
            'dashboard-unternehmen.php'  => 'Firmen-Portal',
            'stundenplan.php'            => 'Teilnehmer-Portal',
            'lernmaterialien.php'        => 'Teilnehmer-Portal',
            'pruefungen.php'             => 'Teilnehmer-Portal',
            'booking.php'                => 'Kunden-Portal',
            'upload.php'                 => 'Kunden-Portal',
            'employees.php'              => 'Firmen-Portal',
        ];
        $contextLabel = $ctxMap[$script] ?? 'Portal';
    }
    if ($pageTitle === '') {
        $titleMap = [
            'admin.php'                  => 'Übersicht',
            'admin-user.php'             => 'Kunden-Detail',
            'dashboard.php'              => 'Mein Bereich',
            'dashboard-unternehmen.php'  => 'Übersicht',
            'stundenplan.php'            => 'Mein Stundenplan',
            'lernmaterialien.php'        => 'Lernmaterial',
            'pruefungen.php'             => 'Meine Zertifikate',
            'booking.php'                => 'Schulung buchen',
            'upload.php'                 => 'Dokument hochladen',
            'employees.php'              => 'Mitarbeitende',
        ];
        $pageTitle = $titleMap[$script] ?? '';
    }
    ?>
<a class="skip" href="#main">Zum Inhalt springen</a>
<div class="app-shell">

  <!-- ============ Topbar ============ -->
  <header class="app-top">
    <!-- Mobile-Burger + Mobile-Brand (nur ≤980px sichtbar) -->
    <button type="button" class="mobile-burger" aria-label="Menü öffnen" aria-expanded="false" aria-controls="app-side">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
    </button>
    <a class="mobile-brand" href="<?= htmlspecialchars($home, ENT_QUOTES) ?>">
      <span class="b-mark">BC</span>
      <b>BildungsCenter</b>
    </a>

    <!-- Page-Title-Block mit Kontext + Hauptzeile -->
    <div class="app-page">
      <?php if ($contextLabel): ?>
        <span class="p-context">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
          <?= htmlspecialchars($contextLabel, ENT_QUOTES) ?>
        </span>
      <?php endif; ?>
      <?php if ($pageTitle): ?>
        <span class="p-title"><?= htmlspecialchars($pageTitle, ENT_QUOTES) ?></span>
      <?php endif; ?>
    </div>

    <div class="app-right">
      <!-- Sprach-Schalter -->
      <div class="lang-switch" role="group" aria-label="Sprache wählen">
        <button type="button" class="lang-toggle" aria-expanded="false" aria-haspopup="true" title="Sprache wechseln">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/></svg>
          <span class="lang-current">DE</span>
        </button>
        <div class="lang-menu" hidden>
          <button type="button" data-lang="de">🇩🇪 Deutsch</button>
          <button type="button" data-lang="en">🇬🇧 English</button>
          <button type="button" data-lang="tr">🇹🇷 Türkçe</button>
          <button type="button" data-lang="ru">🇷🇺 Русский</button>
          <button type="button" data-lang="ar">🇸🇦 العربية</button>
          <button type="button" data-lang="fr">🇫🇷 Français</button>
          <button type="button" data-lang="es">🇪🇸 Español</button>
        </div>
      </div>

      <a class="user-pill" href="<?= htmlspecialchars($home, ENT_QUOTES) ?>" title="Mein Konto">
        <span class="avatar"><?= htmlspecialchars($initials, ENT_QUOTES) ?></span>
        <span class="user-text">
          <b><?= htmlspecialchars($name, ENT_QUOTES) ?></b>
          <?php if ($role): ?><small><?= htmlspecialchars($role, ENT_QUOTES) ?></small><?php endif; ?>
        </span>
      </a>
    </div>
  </header>
    <?php
}

/**
 * Sidebar + öffnet <main>.
 * $active ∈ {home, schedule, materials, certs, employees, trainings, invoices, booking, upload, profile, settings}
 */
function dash_sidebar_open(array $user, string $active): void {
    $type = $user['user_type'] ?? '';
    $isAdmin   = $type === 'admin';
    $isCompany = $type === 'company';
    $home = $isAdmin ? 'admin.php'
          : ($isCompany ? 'dashboard-unternehmen.php' : 'dashboard.php');
    $name = $user['display_name'] ?? '—';
    $initials = $user['avatar_initials'] ?? '?';
    $statusLabel = $isAdmin ? 'Status: Admin' : 'Status: Aktiv';
    ?>
  <!-- ============ Sidebar ============ -->
  <div class="side-backdrop" aria-hidden="true"></div>
  <aside class="app-side" id="app-side" aria-label="Hauptnavigation">

    <!-- Brand (links neben der Topbar) -->
    <a class="side-brand" href="<?= htmlspecialchars($home, ENT_QUOTES) ?>" aria-label="Zum Dashboard">
      <span class="b-mark">BC</span>
      <span class="b-text">
        <b>BildungsCenter</b>
        <small>Kundenportal</small>
      </span>
    </a>

    <div class="side-body">

      <!-- Konto -->
      <div class="side-group">
        <h4 data-i18n="sh.account_h">Konto</h4>
        <div class="account-card">
          <span class="ac-avatar"><?= htmlspecialchars($initials, ENT_QUOTES) ?></span>
          <span class="ac-info">
            <b><?= htmlspecialchars($name, ENT_QUOTES) ?></b>
            <small data-i18n="<?= $isAdmin ? 'sh.status_admin' : 'sh.status_active' ?>"><?= htmlspecialchars($statusLabel, ENT_QUOTES) ?></small>
          </span>
        </div>
      </div>

      <!-- Portal -->
      <div class="side-group">
        <h4 data-i18n="<?= $isAdmin ? 'sh.group_admin' : 'sh.group_portal' ?>"><?= $isAdmin ? 'Verwaltung' : 'Portal' ?></h4>
        <ul class="side-nav">
          <?php if ($isAdmin): ?>
            <li><a href="admin.php"<?= $active === 'home' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
              <span>Übersicht</span>
            </a></li>
            <li><a href="admin.php?role=participant"<?= $active === 'participants' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              <span>Teilnehmer</span>
            </a></li>
            <li><a href="admin.php?role=company"<?= $active === 'companies' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg>
              <span>Firmen</span>
            </a></li>
            <li><a href="admin.php?role=admin"<?= $active === 'admins' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>
              <span>Admins &amp; Rollen</span>
            </a></li>
            <li class="nav-sep" aria-hidden="true" style="height:1px;background:var(--rule);margin:8px 4px"></li>
            <li><a href="admin-list.php?type=bookings"<?= $active === 'bookings' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
              <span>Buchungen</span>
            </a></li>
            <li><a href="admin-stundenplan.php"<?= $active === 'events' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
              <span>Stundenplan</span>
            </a></li>
            <li><a href="admin-list.php?type=materials"<?= $active === 'materials' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 014 4v14a3 3 0 00-3-3H2z"/><path d="M22 3h-6a4 4 0 00-4 4v14a3 3 0 013-3h7z"/></svg>
              <span>Materialien</span>
            </a></li>
            <li><a href="admin-zertifikate.php"<?= $active === 'certs' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
              <span>Zertifikate</span>
            </a></li>
            <li><a href="admin-list.php?type=invoices"<?= $active === 'invoices' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="13" x2="15" y2="13"/><line x1="9" y1="17" x2="15" y2="17"/></svg>
              <span>Rechnungen</span>
            </a></li>
          <?php elseif ($isCompany): ?>
            <li><a href="dashboard-unternehmen.php"<?= $active === 'home' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
              <span>Übersicht</span>
            </a></li>
            <li><a href="employees.php"<?= $active === 'employees' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
              <span>Mitarbeitende</span>
            </a></li>
            <li><a href="dashboard-unternehmen.php#sec-trainings"<?= $active === 'trainings' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
              <span>Aktive Schulungen</span>
            </a></li>
            <li><a href="dashboard-unternehmen.php#sec-certs"<?= $active === 'certs' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
              <span>Zertifikate</span>
            </a></li>
            <li><a href="dashboard-unternehmen.php#sec-invoices"<?= $active === 'invoices' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="13" x2="15" y2="13"/><line x1="9" y1="17" x2="15" y2="17"/></svg>
              <span>Rechnungen</span>
            </a></li>
          <?php else: ?>
            <li><a href="dashboard.php"<?= $active === 'home' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
              <span data-i18n="sh.nav_overview">Übersicht</span>
            </a></li>
            <li><a href="stundenplan.php"<?= $active === 'schedule' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
              <span data-i18n="sh.nav_schedule">Stundenplan</span>
            </a></li>
            <li><a href="lernmaterialien.php"<?= $active === 'materials' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 014 4v14a3 3 0 00-3-3H2z"/><path d="M22 3h-6a4 4 0 00-4 4v14a3 3 0 013-3h7z"/></svg>
              <span data-i18n="sh.nav_materials">Lernmaterial</span>
            </a></li>
            <li><a href="pruefungen.php"<?= $active === 'certs' ? ' class="active" aria-current="page"' : '' ?>>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>
              <span data-i18n="sh.nav_certs">Zertifikate</span>
            </a></li>
          <?php endif; ?>
        </ul>
      </div>

      <!-- Konto-Verwaltung (für Teilnehmer/Firma; Admin sieht eigene Tools im Portal-Block) -->
      <?php if (!$isAdmin): ?>
      <div class="side-group">
        <h4 data-i18n="sh.group_acc_mgmt">Konto-Verwaltung</h4>
        <ul class="side-nav">
          <li><a href="booking.php"<?= $active === 'booking' ? ' class="active" aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="12" y1="14" x2="12" y2="18"/><line x1="10" y1="16" x2="14" y2="16"/></svg>
            <span data-i18n="sh.nav_booking">Schulung buchen</span>
          </a></li>
          <li><a href="upload.php"<?= $active === 'upload' ? ' class="active" aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4M17 8l-5-5-5 5M12 3v12"/></svg>
            <span data-i18n="sh.nav_upload">Dokument hochladen</span>
          </a></li>
          <li><a href="#" aria-disabled="true" tabindex="-1" onclick="event.preventDefault()" style="opacity:.6;cursor:not-allowed">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <span data-i18n="sh.nav_profile">Profil</span>
            <span class="badge" data-i18n="sh.badge_soon">Bald</span>
          </a></li>
          <li><a href="#" aria-disabled="true" tabindex="-1" onclick="event.preventDefault()" style="opacity:.6;cursor:not-allowed">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 11-2.83 2.83l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 11-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 11-2.83-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 110-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 112.83-2.83l.06.06a1.65 1.65 0 001.82.33H9a1.65 1.65 0 001-1.51V3a2 2 0 114 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 112.83 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 110 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>
            <span data-i18n="sh.nav_settings">Einstellungen</span>
            <span class="badge" data-i18n="sh.badge_soon">Bald</span>
          </a></li>
        </ul>
      </div>
      <?php endif; ?>

      <!-- Unten gepinnt -->
      <div class="side-bottom">
        <a href="tel:+4922100000000">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 01-.9 3.8 8.5 8.5 0 01-7.6 4.7 8.38 8.38 0 01-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 01-.9-3.8 8.5 8.5 0 014.7-7.6 8.38 8.38 0 013.8-.9h.5a8.48 8.48 0 018 8v.5z"/></svg>
          <span data-i18n="sh.bottom_help">Hilfe &amp; Kontakt</span>
        </a>
        <a href="logout.php" class="danger">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9"/></svg>
          <span data-i18n="sh.bottom_logout">Abmelden</span>
        </a>
      </div>
    </div>
  </aside>

  <!-- ============ Main ============ -->
  <main class="app-main" id="main">
    <div class="main-inner">
    <?php
}

/** Schließt main + shell + body. */
function dash_help_close(bool $omitHelp = false): void {
    if (!$omitHelp) {
        ?>
      <section class="help" aria-label="Hilfe und Kontakt">
        <span class="h-ico">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
        </span>
        <div class="h-content">
          <h3 data-i18n="sh.help_h">Brauchen Sie Hilfe?</h3>
          <p data-i18n="sh.help_p">Rufen Sie uns an oder schreiben Sie eine E-Mail — wir antworten in 1–2 Werktagen.</p>
        </div>
        <div class="h-actions">
          <a class="a-call" href="tel:+4922100000000">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92V21a1 1 0 01-1.1 1A19 19 0 012 4.1 1 1 0 013 3h4.09a1 1 0 011 .75l1 4a1 1 0 01-.27 1L7 10.5a16 16 0 006.5 6.5l1.75-1.82a1 1 0 011-.27l4 1a1 1 0 01.75 1z"/></svg>
            <span data-i18n="sh.help_call">Anrufen</span>
          </a>
          <a class="a-mail" href="mailto:info@bc-bildungscenter-cologne.de">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4z"/><path d="M22 6l-10 7L2 6"/></svg>
            <span data-i18n="sh.help_mail">E-Mail schreiben</span>
          </a>
        </div>
      </section>
        <?php
    }
    ?>
    </div><!-- /.main-inner -->
  </main>
</div><!-- /.app-shell -->

<!-- ============== i18n: Übersetzungen + Sprachschalter ============== -->
<script>
  window.DASH_I18N = <?= json_encode($GLOBALS['dash_i18n'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  (function(){
    var RTL = ['ar'];
    var NAMES = {de:'DE',en:'EN',tr:'TR',ru:'RU',ar:'AR',fr:'FR',es:'ES'};
    var SUPPORTED = ['de','en','tr','ru','ar','fr','es'];

    function applyLang(lang){
      if(SUPPORTED.indexOf(lang) === -1) lang = 'de';
      var dict = window.DASH_I18N[lang] || {};
      var fallback = window.DASH_I18N.de || {};
      function val(k){ return (dict[k] !== undefined) ? dict[k] : fallback[k]; }

      document.querySelectorAll('[data-i18n]').forEach(function(el){
        var v = val(el.getAttribute('data-i18n'));
        if(v !== undefined) el.textContent = v;
      });
      document.querySelectorAll('[data-i18n-html]').forEach(function(el){
        var v = val(el.getAttribute('data-i18n-html'));
        if(v !== undefined) el.innerHTML = v;
      });
      document.querySelectorAll('[data-i18n-attr]').forEach(function(el){
        el.getAttribute('data-i18n-attr').split('|').forEach(function(pair){
          var idx = pair.indexOf(':');
          if(idx < 0) return;
          var attr = pair.slice(0, idx).trim();
          var key  = pair.slice(idx + 1).trim();
          var v = val(key);
          if(v !== undefined) el.setAttribute(attr, v);
        });
      });

      document.documentElement.lang = lang;
      document.documentElement.dir  = (RTL.indexOf(lang) !== -1) ? 'rtl' : 'ltr';

      var cur = document.querySelector('.lang-current');
      if (cur) cur.textContent = NAMES[lang] || lang.toUpperCase();

      document.querySelectorAll('.lang-menu button[data-lang]').forEach(function(b){
        if(b.getAttribute('data-lang') === lang) b.setAttribute('aria-current','true');
        else b.removeAttribute('aria-current');
      });

      try { localStorage.setItem('bc_lang', lang); } catch(e){}
    }

    function detectLang(){
      var stored = null;
      try { stored = localStorage.getItem('bc_lang'); } catch(e){}
      if(stored && SUPPORTED.indexOf(stored) !== -1) return stored;
      var nav = (navigator.language || navigator.userLanguage || 'de').toLowerCase().split('-')[0];
      return (SUPPORTED.indexOf(nav) !== -1) ? nav : 'de';
    }

    applyLang(detectLang());

    // Toggle-Menu öffnen/schließen
    var toggle = document.querySelector('.lang-toggle');
    var menu   = document.querySelector('.lang-menu');
    if (toggle && menu) {
      toggle.addEventListener('click', function(e){
        e.stopPropagation();
        var open = menu.hasAttribute('hidden');
        if (open) menu.removeAttribute('hidden');
        else      menu.setAttribute('hidden', '');
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
      document.addEventListener('click', function(e){
        if (!menu.contains(e.target) && !toggle.contains(e.target)) {
          menu.setAttribute('hidden', '');
          toggle.setAttribute('aria-expanded', 'false');
        }
      });
    }

    // Sprach-Klick
    document.addEventListener('click', function(e){
      var btn = e.target.closest('[data-lang]');
      if (!btn) return;
      var lang = btn.getAttribute('data-lang');
      if (!lang) return;
      applyLang(lang);
      if (menu) menu.setAttribute('hidden', '');
      if (toggle) toggle.setAttribute('aria-expanded', 'false');
    });
  })();
</script>

<script>
  /* Mobile-Burger: Sidebar als Overlay öffnen/schließen */
  (function(){
    var burger = document.querySelector('.mobile-burger');
    var side = document.getElementById('app-side');
    var backdrop = document.querySelector('.side-backdrop');
    if(!burger || !side) return;
    function close(){
      side.classList.remove('open');
      backdrop && backdrop.classList.remove('show');
      burger.setAttribute('aria-expanded','false');
      document.body.style.overflow = '';
    }
    function open(){
      side.classList.add('open');
      backdrop && backdrop.classList.add('show');
      burger.setAttribute('aria-expanded','true');
      document.body.style.overflow = 'hidden';
    }
    burger.addEventListener('click', function(){
      side.classList.contains('open') ? close() : open();
    });
    backdrop && backdrop.addEventListener('click', close);
    side.addEventListener('click', function(e){
      if(e.target.closest('a') && window.matchMedia('(max-width: 980px)').matches){
        close();
      }
    });
  })();
</script>
</body>
</html>
    <?php
}
