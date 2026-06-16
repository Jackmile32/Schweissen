<?php
// =====================================================================
// register.php — Registrierungs-Formular UND POST-Handler in einer Datei
// =====================================================================
declare(strict_types=1);
session_start();

// Bereits eingeloggt? → ab zum passenden Dashboard
if (!empty($_SESSION['user_id'])) {
    $type = $_SESSION['user_type'] ?? 'participant';
    header('Location: ' . ($type === 'company' ? 'dashboard-unternehmen.php' : 'dashboard.php'));
    exit;
}

// POST → Registrierung verarbeiten
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/db.php';

    $userType = $_POST['user_type'] ?? '';
    if (!in_array($userType, ['participant','company'], true)) {
        showErrorPage('Unbekannter Konto-Typ', 'Bitte wählen Sie auf der Registrierungs-Seite zwischen "Teilnehmende" und "Unternehmen".', 'register.php', 'Zurück zur Registrierung');
    }

    $email           = trim((string)($_POST['email'] ?? ''));
    $password        = (string)($_POST['password'] ?? '');
    $passwordConfirm = (string)($_POST['password_confirm'] ?? '');
    $agbAccepted     = !empty($_POST['agb_dsgvo']);

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        showErrorPage('Ungültige E-Mail', 'Bitte geben Sie eine gültige E-Mail-Adresse ein.', 'register.php');
    }
    if (strlen($password) < 8) {
        showErrorPage('Passwort zu kurz', 'Das Passwort muss mindestens 8 Zeichen lang sein.', 'register.php');
    }
    if ($password !== $passwordConfirm) {
        showErrorPage('Passwörter stimmen nicht überein', 'Die beiden eingegebenen Passwörter müssen identisch sein.', 'register.php');
    }
    if (!$agbAccepted) {
        showErrorPage('Zustimmung erforderlich', 'Sie müssen die AGB und Datenschutzerklärung akzeptieren, um ein Konto zu erstellen.', 'register.php');
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        showErrorPage('E-Mail bereits registriert', 'Unter dieser E-Mail-Adresse existiert bereits ein Konto. Bitte melden Sie sich an.', 'login.php', 'Zum Login');
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    try {
        if ($userType === 'participant') {
            $firstname = trim((string)($_POST['firstname'] ?? ''));
            $lastname  = trim((string)($_POST['lastname']  ?? ''));
            if ($firstname === '' || $lastname === '') {
                showErrorPage('Pflichtfelder fehlen', 'Bitte geben Sie Vor- und Nachname an.', 'register.php');
            }
            // is_active = 0 → wartet auf Admin-Freischaltung
            $stmt = $pdo->prepare(
                'INSERT INTO users (user_type,email,password_hash,firstname,lastname,agb_accepted,agb_accepted_at,is_active)
                 VALUES (?,?,?,?,?,1,NOW(),0)'
            );
            $stmt->execute(['participant', $email, $hash, $firstname, $lastname]);
        } else {
            $company = trim((string)($_POST['company'] ?? ''));
            $contact = trim((string)($_POST['contact'] ?? ''));
            $phone   = trim((string)($_POST['phone']   ?? ''));
            if ($company === '' || $contact === '') {
                showErrorPage('Pflichtfelder fehlen', 'Bitte geben Sie Firmenname und Ansprechpartner/-in an.', 'register.php');
            }
            // is_active = 0 → wartet auf Admin-Freischaltung
            $stmt = $pdo->prepare(
                'INSERT INTO users (user_type,email,password_hash,company_name,contact_person,phone,agb_accepted,agb_accepted_at,is_active)
                 VALUES (?,?,?,?,?,?,1,NOW(),0)'
            );
            $stmt->execute(['company', $email, $hash, $company, $contact, $phone]);
        }
    } catch (PDOException $e) {
        showErrorPage('Registrierung fehlgeschlagen', 'Beim Speichern ist ein Fehler aufgetreten: ' . $e->getMessage(), 'register.php');
    }

    // KEIN Auto-Login — Konto wartet auf Admin-Freischaltung
    // Redirect zur Login-Seite mit Pending-Hinweis
    header('Location: login.php?pending=1');
    exit;
}
?>
<!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
  <meta name="theme-color" content="#003874" />
  <meta name="color-scheme" content="light" />

  <title>Konto erstellen – BC BildungsCenter Cologne</title>
  <meta name="description" content="Erstellen Sie ein Kunden-Konto bei BC BildungsCenter Cologne — getrennte Registrierung für Teilnehmende und Unternehmen." />
  <meta name="keywords" content="Konto erstellen, Registrierung, Kundenkonto, BC BildungsCenter Cologne, Schweißtechnik Köln" />
  <meta name="author" content="BC BildungsCenter Cologne UG (haftungsbeschränkt)" />
  <meta name="robots" content="noindex, nofollow" />
  <link rel="canonical" href="https://www.bc-bildungscenter-cologne.de/" />

  <meta property="og:type" content="website" />
  <meta property="og:locale" content="de_DE" />
  <meta property="og:site_name" content="BC BildungsCenter Cologne" />
  <meta property="og:title" content="BC BildungsCenter Cologne – Qualifizierung in der Schweißtechnik" />
  <meta property="og:description" content="Praxisnahe, modulare Schweißtechnik-Qualifizierung mit TÜV-Prüfung und berufsbezogener Sprachförderung in Köln." />
  <meta property="og:url" content="https://www.bc-bildungscenter-cologne.de/" />

  <meta name="twitter:card" content="summary_large_image" />
  <meta name="twitter:title" content="BC BildungsCenter Cologne" />
  <meta name="twitter:description" content="Schweißtechnik-Qualifizierung in Köln. Mit TÜV-Prüfung und Förderung über Agentur für Arbeit und Jobcenter." />

  <link rel="alternate" hreflang="de" href="https://www.bc-bildungscenter-cologne.de/" />
  <link rel="alternate" hreflang="en" href="https://www.bc-bildungscenter-cologne.de/en/" />
  <link rel="alternate" hreflang="tr" href="https://www.bc-bildungscenter-cologne.de/tr/" />
  <link rel="alternate" hreflang="ru" href="https://www.bc-bildungscenter-cologne.de/ru/" />
  <link rel="alternate" hreflang="ar" href="https://www.bc-bildungscenter-cologne.de/ar/" />
  <link rel="alternate" hreflang="fr" href="https://www.bc-bildungscenter-cologne.de/fr/" />
  <link rel="alternate" hreflang="es" href="https://www.bc-bildungscenter-cologne.de/es/" />
  <link rel="alternate" hreflang="x-default" href="https://www.bc-bildungscenter-cologne.de/" />

  <link rel="icon" href="data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'><rect width='64' height='64' rx='4' fill='%23003874'/><text x='50%25' y='56%25' text-anchor='middle' font-family='Inter,Arial,sans-serif' font-size='26' font-weight='800' fill='%23ffffff' dominant-baseline='middle' letter-spacing='-1'>BC</text></svg>" />

  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet" />

  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@type": "EducationalOrganization",
    "name": "BC BildungsCenter Cologne UG (haftungsbeschränkt)",
    "alternateName": "BC BildungsCenter Köln",
    "url": "https://www.bc-bildungscenter-cologne.de/",
    "foundingDate": "2026",
    "areaServed": "DE",
    "address": {
      "@type": "PostalAddress",
      "addressLocality": "Köln",
      "addressRegion": "NRW",
      "addressCountry": "DE"
    },
    "contactPoint": {
      "@type": "ContactPoint",
      "contactType": "customer service",
      "availableLanguage": ["de","en","tr","ru","ar","fr","es"]
    },
    "knowsAbout": ["Schweißtechnik","Lichtbogenhandschweißen","Metallaktivgasschweißen","Wolframinertgasschweißen","Berufsbezogene Sprachförderung"]
  }
  </script>

  <style>
    /* =========================================================
       BC BildungsCenter Cologne – index.html
       Stil: institutionelles Bildungszentrum (TÜV-/DEKRA-Niveau)
       Prinzipien: konservativ · strukturiert · ruhig · vertrauenswürdig
       ========================================================= */

    *,*::before,*::after{box-sizing:border-box}

    :root{
      /* Institutional Blue */
      --primary:        #003874;
      --primary-700:    #002a5a;
      --primary-800:    #001e42;
      --primary-50:     #e8f0f8;
      --primary-100:    #d1e1f0;

      /* Accent — sparsam */
      --accent:         #d97706;
      --accent-600:     #b45309;
      --accent-50:      #fef3e2;
      --accent-100:     #fde5c4;

      /* Grays */
      --slate-900:      #0f172a;
      --slate-800:      #1e293b;
      --slate-700:      #334155;
      --slate-600:      #475569;
      --slate-500:      #64748b;
      --slate-400:      #94a3b8;
      --slate-300:      #cbd5e1;
      --slate-200:      #e2e8f0;
      --slate-100:      #f1f5f9;
      --slate-50:       #f8fafc;
      --white:          #ffffff;
      --success:        #15803d;

      /* Section tone */
      --tone:           #f4f6f9;

      /* Borders */
      --rule:           #dbe1e8;
      --rule-soft:      #e7ebf1;

      /* Radii — konservativ */
      --r-xs: 2px;
      --r-sm: 4px;
      --r:    6px;
      --r-lg: 8px;
      --r-xl: 10px;

      /* Shadows — flach */
      --shadow-1: 0 1px 2px rgba(15,23,42,.04);
      --shadow-2: 0 2px 8px rgba(15,23,42,.06), 0 1px 2px rgba(15,23,42,.04);
      --shadow-3: 0 6px 20px rgba(15,23,42,.08);

      --max: 1240px;
      --pad: clamp(20px, 4vw, 40px);

      --font: "Inter", system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
      --ease: cubic-bezier(.2,.7,.2,1);
    }

    html{scroll-behavior:smooth;-webkit-text-size-adjust:100%}
    body{
      margin:0;
      background:var(--white);
      color:var(--slate-700);
      font-family:var(--font);
      font-size:16px;
      line-height:1.65;
      -webkit-font-smoothing:antialiased;
      text-rendering:optimizeLegibility;
      overflow-x:hidden;
    }

    img,svg{max-width:100%;display:block}
    a{color:var(--primary);text-decoration:none}
    a:hover{color:var(--accent-600);text-decoration:underline}
    a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible,summary:focus-visible{
      outline:2px solid var(--primary);
      outline-offset:2px;
    }
    ::selection{background:var(--primary);color:#fff}

    .wrap{
      max-width:var(--max);
      margin:0 auto;
      padding:0 var(--pad);
      position:relative;
    }

    h1,h2,h3,h4,h5{
      font-family:var(--font);
      font-weight:700;
      letter-spacing:-.01em;
      line-height:1.25;
      color:var(--slate-900);
      margin:0 0 .5em;
    }
    h1{font-size:clamp(1.85rem, 1.6vw + 1rem, 2.6rem);font-weight:700;line-height:1.18;letter-spacing:-.015em}
    h2{font-size:clamp(1.5rem, 1vw + 1rem, 2.1rem);font-weight:700;line-height:1.2}
    h3{font-size:1.15rem;font-weight:700;line-height:1.3}
    h4{font-size:.98rem;font-weight:700}
    h5{font-size:.85rem;font-weight:700;letter-spacing:.02em}

    p{margin:0 0 1em;color:var(--slate-700)}
    .lead{font-size:1.06rem;color:var(--slate-700);line-height:1.6;max-width:62ch;font-weight:400}
    .small{font-size:.86rem;color:var(--slate-500)}

    .eyebrow{
      display:inline-flex;align-items:center;gap:8px;
      font-size:.74rem;letter-spacing:.14em;text-transform:uppercase;
      font-weight:600;color:var(--primary);
      margin-bottom:14px;
    }
    .eyebrow::before{content:"";width:18px;height:2px;background:var(--accent);border-radius:1px}

    hr.rule{height:1px;background:var(--rule);border:0;margin:0}

    .skip{position:absolute;left:-9999px;top:8px;background:var(--primary);color:#fff;padding:10px 14px;border-radius:var(--r-sm);z-index:100}
    .skip:focus{left:8px}

    /* ============== Top utility ============== */
    .util{
      background:var(--primary-800);
      color:#bcc8da;
      font-size:.82rem;
      border-bottom:1px solid var(--primary-700);
    }
    .util .wrap{display:flex;align-items:center;justify-content:space-between;gap:16px;padding-top:10px;padding-bottom:10px;flex-wrap:wrap}
    .util .info{display:flex;gap:22px;flex-wrap:wrap}
    .util .info span{display:inline-flex;align-items:center;gap:8px;color:#bcc8da}
    .util .info a{color:#fff;text-decoration:none}
    .util .info a:hover{text-decoration:underline;color:#fff}
    .util svg{flex:0 0 13px;color:#7eb1e0}

    .lang{display:inline-flex;align-items:center;gap:0;border:1px solid rgba(255,255,255,.14);border-radius:var(--r-sm);overflow:hidden;margin-inline-start:auto;flex-shrink:0}
    .lang button{
      all:unset;cursor:pointer;font-size:.74rem;font-weight:600;
      padding:5px 10px;color:#cfd9e6;letter-spacing:.04em;
      border-right:1px solid rgba(255,255,255,.1);
      transition:background .2s var(--ease), color .2s var(--ease);
    }
    .lang button:last-child{border-right:0}
    .lang button[aria-current="true"]{background:#fff;color:var(--primary)}
    .lang button:hover:not([aria-current="true"]){background:rgba(255,255,255,.08);color:#fff}

    /* ============== Header ============== */
    .head{
      position:sticky;top:0;z-index:40;background:#fff;
      border-bottom:3px solid var(--primary);
    }
    .head .wrap{display:flex;align-items:center;height:78px;gap:32px}

    .brand{display:inline-flex;align-items:center;gap:14px}
    .brand-mark{
      width:48px;height:48px;border-radius:var(--r-sm);
      background:var(--primary);
      color:#fff;display:grid;place-items:center;
      font-weight:800;font-size:1rem;letter-spacing:-.04em;
      position:relative;
    }
    .brand-mark::after{
      content:"";position:absolute;left:0;right:0;bottom:0;height:3px;
      background:var(--accent);
    }
    .brand-text{font-weight:700;font-size:1rem;line-height:1.15;color:var(--slate-900);letter-spacing:-.005em}
    .brand-text small{display:block;font-weight:500;font-size:.7rem;letter-spacing:.08em;text-transform:uppercase;color:var(--slate-500);margin-top:4px}

    nav.nav{margin-left:auto}
    nav.nav > ul{list-style:none;margin:0;padding:0;display:flex;gap:4px;align-items:center;flex-wrap:nowrap}
    nav.nav > ul > li{flex:none}
    nav.nav a{
      position:relative;display:inline-flex;align-items:center;gap:6px;padding:28px 14px;
      font-size:.92rem;font-weight:600;color:var(--slate-800);
      text-decoration:none;
      transition:color .2s var(--ease);
    }
    nav.nav a:not(.btn):hover{color:var(--primary);text-decoration:none}
    nav.nav a:not(.btn)::after{
      content:"";position:absolute;left:14px;right:14px;bottom:-3px;height:3px;background:var(--accent);
      transform:scaleX(0);transform-origin:center;transition:transform .25s var(--ease);
    }
    nav.nav a:not(.btn):hover::after{transform:scaleX(1)}
    nav.nav .has > a::after{display:none}
    nav.nav .has > a > .chev{margin-left:2px;opacity:.5;transition:transform .2s var(--ease)}
    nav.nav .has:hover > a > .chev{transform:rotate(180deg)}

    nav.nav .sub{
      position:absolute;top:100%;left:0;min-width:300px;
      margin-top:0;
      background:#fff;border:1px solid var(--rule);border-top:0;border-radius:0 0 var(--r) var(--r);
      box-shadow:var(--shadow-2);padding:6px;
      display:none;
    }
    nav.nav .sub::before{content:"";position:absolute;left:0;right:0;top:-12px;height:12px;background:transparent}
    nav.nav .has{position:relative}
    nav.nav .has:hover .sub,
    nav.nav .has:focus-within .sub,
    nav.nav .has .sub:hover{display:block}
    nav.nav .sub a{display:block;padding:11px 14px;border-radius:var(--r-sm);font-weight:600;color:var(--slate-800);font-size:.9rem}
    nav.nav .sub a:hover{background:var(--primary-50);color:var(--primary)}
    nav.nav .sub a small{display:block;font-weight:500;color:var(--slate-500);margin-top:3px;font-size:.78rem}
    nav.nav .sub a:not(.btn)::after{display:none}

    .head-actions{display:inline-flex;align-items:center;gap:8px;margin-left:8px;flex:none}
    .head-actions .btn{padding:7px 12px;font-size:.78rem;gap:6px}
    .head-actions .btn svg{width:12px;height:12px}
    .head-actions .btn .arr{width:12px;height:12px}

    .btn{
      --bg:var(--primary);--fg:#fff;
      display:inline-flex;align-items:center;gap:9px;
      padding:11px 18px;background:var(--bg);color:var(--fg);
      font-weight:600;font-size:.88rem;line-height:1;
      border-radius:var(--r-sm);border:1px solid transparent;cursor:pointer;
      transition:background .2s var(--ease), color .2s var(--ease), border-color .2s var(--ease);
      text-decoration:none !important;
    }
    .btn:hover{background:var(--primary-700);color:#fff}
    .btn .arr{display:inline-flex;width:14px;height:14px;align-items:center;justify-content:center;transition:transform .2s var(--ease)}
    .btn:hover .arr{transform:translateX(3px)}
    .btn-acc{--bg:var(--accent);--fg:#fff}
    .btn-acc:hover{background:var(--accent-600);color:#fff}
    .btn-ghost{--bg:#fff;--fg:var(--primary);border-color:var(--primary)}
    .btn-ghost:hover{background:var(--primary-50);color:var(--primary)}
    .btn-line{
      display:inline-flex;align-items:center;gap:8px;
      color:var(--primary);font-weight:600;font-size:.92rem;
      text-decoration:none;
    }
    .btn-line:hover{color:var(--accent-600);text-decoration:none}
    .btn-line .arr{transition:transform .2s var(--ease);display:inline-flex}
    .btn-line:hover .arr{transform:translateX(3px)}
    .btn-lg{padding:14px 22px;font-size:.95rem}

    /* Mobile nav */
    .burger{display:none;margin-left:auto;width:44px;height:44px;border-radius:var(--r-sm);border:1px solid var(--rule);background:#fff;cursor:pointer;align-items:center;justify-content:center}
    .burger span{position:relative;width:20px;height:2px;background:var(--slate-900);border-radius:1px;display:block}
    .burger span::before,.burger span::after{content:"";position:absolute;left:0;width:20px;height:2px;background:var(--slate-900);border-radius:1px}
    .burger span::before{top:-6px}
    .burger span::after{top:6px}

    @media (max-width:1080px){
      nav.nav{display:none}
      .burger{display:inline-flex}
      nav.nav.open{
        display:block;position:absolute;left:0;right:0;top:78px;
        background:#fff;border-bottom:1px solid var(--rule);
        padding:12px var(--pad) 22px;box-shadow:var(--shadow-2);
      }
      nav.nav.open > ul{flex-direction:column;align-items:stretch;gap:0}
      nav.nav.open a{padding:14px 12px}
      nav.nav.open a:not(.btn)::after{display:none}
      nav.nav.open .sub{position:static;border:0;box-shadow:none;padding:0 0 0 14px;display:block;background:transparent}
    }

    /* ============== Hero ============== */
    .hero{
      position:relative;
      padding:clamp(40px,5vw,72px) 0 clamp(40px,5vw,72px);
      background:var(--white);
      border-bottom:1px solid var(--rule);
    }
    .hero .wrap{display:grid;grid-template-columns:1.1fr .9fr;gap:clamp(36px,5vw,68px);align-items:center}

    .hero h1{margin:0 0 16px;line-height:1.15}
    .hero h1 .acc{color:var(--accent-600)}
    .hero .lead{max-width:56ch}
    .hero-actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:22px}

    .hero-facts{
      margin-top:24px;
      display:grid;grid-template-columns:repeat(2,1fr);gap:0;
      border-top:1px solid var(--rule);
    }
    .hero-facts .f{
      padding:12px 0;
      border-bottom:1px solid var(--rule);
    }
    .hero-facts .f:nth-child(odd){padding-right:18px;border-right:1px solid var(--rule)}
    .hero-facts .f:nth-child(even){padding-left:18px}
    .hero-facts .f:nth-last-child(-n+2){border-bottom:0}
    .hero-facts .k{font-size:.66rem;letter-spacing:.1em;text-transform:uppercase;color:var(--slate-500);font-weight:600;margin-bottom:3px}
    .hero-facts .v{font-size:.9rem;color:var(--slate-900);font-weight:700;line-height:1.3}
    @media (max-width:520px){
      .hero-facts{grid-template-columns:1fr}
      .hero-facts .f{padding:12px 0 !important;padding-right:0 !important;padding-left:0 !important;border-right:0 !important;border-bottom:1px solid var(--rule)}
      .hero-facts .f:last-child{border-bottom:0}
    }

    /* Hero visual */
    .hero-visual{
      position:relative;aspect-ratio:5/4;
      background:#0a2747;
      border:1px solid var(--rule);
      overflow:hidden;
    }
    .hero-visual svg.scene{position:absolute;inset:0;width:100%;height:100%}
    .hero-visual::after{
      content:"";position:absolute;inset:0;
      background:linear-gradient(180deg, rgba(0,0,0,0) 70%, rgba(0,0,0,.45) 100%);
      pointer-events:none;z-index:2;
    }

    .hero-badge{
      position:absolute;left:0;top:0;z-index:3;
      display:inline-flex;align-items:center;gap:10px;
      background:#fff;
      padding:10px 14px;
      border-right:1px solid var(--rule);
      border-bottom:1px solid var(--rule);
      font-size:.78rem;font-weight:700;color:var(--primary);letter-spacing:.02em;
    }
    .hero-badge .dot{width:7px;height:7px;background:var(--accent)}

    .hero-cap{
      position:absolute;left:0;right:0;bottom:0;z-index:3;
      padding:12px 16px;
      background:rgba(0,0,0,.6);
      color:#fff;
      font-size:.78rem;letter-spacing:.04em;
      display:flex;align-items:center;justify-content:space-between;
    }
    .hero-cap b{font-weight:700}
    .hero-cap .sep{opacity:.4;margin:0 8px}

    @media (max-width:960px){
      .hero .wrap{grid-template-columns:1fr}
      .hero-visual{max-width:560px;margin:0 auto;aspect-ratio:4/3}
    }

    /* ============== Trust strip ============== */
    .trust{
      background:var(--tone);
      border-bottom:1px solid var(--rule);
      padding:24px 0;
    }
    .trust .row{display:flex;align-items:center;justify-content:space-between;gap:30px;flex-wrap:wrap}
    .trust .lbl{font-size:.74rem;letter-spacing:.16em;text-transform:uppercase;color:var(--slate-600);font-weight:700;flex-shrink:0}
    .trust .logos{display:flex;align-items:center;gap:10px 16px;flex-wrap:wrap}
    .trust .logos .logo{
      display:inline-flex;align-items:center;gap:9px;padding:10px 16px;
      background:#fff;border:1px solid var(--rule);border-radius:var(--r-sm);
      font-size:.86rem;color:var(--slate-800);font-weight:600;
    }
    .trust .logos .logo svg{width:18px;height:18px;color:var(--primary)}

    /* ============== Sections ============== */
    section.block{padding:clamp(72px,8vw,110px) 0;position:relative}
    section.block.tone{background:var(--tone);border-top:1px solid var(--rule);border-bottom:1px solid var(--rule)}
    section.block.dark{background:var(--primary-800);color:#cfd9e6;border-bottom:1px solid var(--primary-700)}
    section.block.dark h2,section.block.dark h3,section.block.dark h4{color:#fff}
    section.block.dark p,section.block.dark .lead{color:#cfd9e6}

    .sec-head{max-width:820px;margin:0 0 clamp(40px,5vw,56px)}
    .sec-head h2{margin:0 0 14px}
    .sec-head .lead{margin:0}
    .sec-head.center{margin-left:auto;margin-right:auto;text-align:center}
    .sec-head.center .lead{margin-left:auto;margin-right:auto}

    .sec-head-split{
      display:grid;grid-template-columns:1fr 1fr;gap:clamp(28px,5vw,72px);
      align-items:end;margin-bottom:clamp(40px,5vw,56px);
      padding-bottom:clamp(28px,3vw,40px);border-bottom:1px solid var(--rule);
    }
    .sec-head-split .col-l h2{margin:0}
    .sec-head-split .col-r .lead{margin:0;max-width:48ch}
    .sec-head-split .col-r .meta{
      display:inline-flex;align-items:center;gap:10px;margin-top:18px;
      font-size:.78rem;letter-spacing:.04em;color:var(--slate-500);font-weight:600;
    }
    .sec-head-split .col-r .meta .b{width:24px;height:1.5px;background:var(--slate-400);border-radius:2px}
    @media (max-width:860px){.sec-head-split{grid-template-columns:1fr;align-items:start;gap:14px}}

    /* ============== Bildungsangebote ============== */
    .audience-grid{display:grid;grid-template-columns:1fr 1fr;gap:22px}
    .audience-card{
      position:relative;background:#fff;
      border:1px solid var(--rule);border-radius:var(--r);
      display:flex;flex-direction:column;
      transition:border-color .2s var(--ease), box-shadow .2s var(--ease);
    }
    .audience-card:hover{border-color:var(--slate-300);box-shadow:var(--shadow-2)}

    .audience-header{
      padding:22px 26px 16px;
      border-bottom:1px solid var(--rule);
      display:flex;align-items:flex-start;justify-content:space-between;gap:14px;
    }
    .audience-meta{display:flex;flex-direction:column;gap:5px;flex:1;min-width:0}
    .audience-num{
      font-size:.68rem;letter-spacing:.14em;text-transform:uppercase;font-weight:700;
      color:var(--slate-500);
    }
    .audience-h-title{
      font-size:1.1rem;font-weight:700;color:var(--slate-900);
      letter-spacing:-.005em;line-height:1.25;margin:0;
    }
    .audience-icon{
      width:36px;height:36px;border-radius:var(--r-sm);
      background:var(--slate-100);color:var(--slate-700);
      display:grid;place-items:center;flex-shrink:0;
      border:1px solid var(--slate-200);
    }

    .audience-body{
      padding:20px 26px;
      display:flex;flex-direction:column;gap:14px;flex:1;
    }
    .audience-sub{
      font-size:.95rem;font-weight:700;color:var(--slate-900);
      margin:0;line-height:1.35;
    }
    .audience-body p{margin:0;color:var(--slate-600);font-size:.88rem;line-height:1.6}

    .audience-pills{display:flex;flex-wrap:wrap;gap:5px}
    .audience-pills span{
      padding:4px 9px;font-size:.7rem;font-weight:600;
      letter-spacing:.02em;border-radius:var(--r-xs);
      background:var(--slate-50);color:var(--slate-700);
      border:1px solid var(--slate-200);
    }

    .audience-list{
      list-style:none;padding:16px 0 0;margin:0;
      border-top:1px solid var(--rule);
      display:grid;gap:9px;
    }
    .audience-list li{
      display:flex;align-items:flex-start;gap:10px;
      color:var(--slate-700);font-size:.88rem;line-height:1.5;
    }
    .audience-list li svg{
      width:16px;height:16px;flex:0 0 16px;
      color:var(--slate-500);margin-top:2px;
    }

    .audience-foot{
      padding:16px 26px 22px;
      border-top:1px solid var(--rule);
      display:flex;gap:14px;align-items:center;flex-wrap:wrap;
      background:var(--slate-50);
      border-radius:0 0 var(--r) var(--r);
    }

    .audience-note{
      margin-top:24px;
      padding:16px 20px;
      background:var(--slate-50);
      border:1px solid var(--rule);
      border-radius:var(--r-sm);
      display:flex;align-items:center;gap:14px;flex-wrap:wrap;
    }
    .audience-note .ico{
      width:32px;height:32px;flex:0 0 32px;border-radius:var(--r-xs);
      background:#fff;color:var(--slate-600);
      display:grid;place-items:center;
      border:1px solid var(--rule);
    }
    .audience-note p{margin:0;color:var(--slate-700);font-size:.88rem;flex:1;min-width:240px;line-height:1.55}
    .audience-note p strong{color:var(--slate-900)}

    @media (max-width:860px){
      .audience-grid{grid-template-columns:1fr}
      .audience-note{padding:14px;align-items:flex-start}
    }

    /* ============== Verfahren ============== */
    .services{display:grid;grid-template-columns:repeat(3,1fr);gap:20px}
    .svc{
      background:#fff;border:1px solid var(--rule);border-radius:var(--r);
      padding:26px 24px;
      display:flex;flex-direction:column;gap:14px;
      transition:border-color .2s var(--ease), box-shadow .2s var(--ease);
      position:relative;
    }
    .svc:hover{border-color:var(--primary);box-shadow:var(--shadow-2)}
    .svc::before{
      content:"";position:absolute;left:0;right:0;top:0;height:2px;background:var(--primary);
      border-radius:var(--r) var(--r) 0 0;
      transform:scaleX(0);transform-origin:left;transition:transform .3s var(--ease);
    }
    .svc:hover::before{transform:scaleX(1)}
    .svc .top{display:flex;align-items:center;justify-content:space-between;gap:10px}
    .svc .iso-code{
      font-size:.7rem;letter-spacing:.12em;text-transform:uppercase;font-weight:700;
      color:var(--slate-600);background:var(--slate-100);padding:5px 9px;border-radius:var(--r-xs);
      border:1px solid var(--slate-200);
    }
    .svc .ico{
      width:44px;height:44px;border-radius:var(--r-sm);background:var(--primary-50);color:var(--primary);
      display:grid;place-items:center;
    }
    .svc h3{margin:0;font-size:1.1rem}
    .svc p{margin:0;color:var(--slate-600);font-size:.92rem}
    .svc .more{margin-top:auto;padding-top:6px;font-weight:600;color:var(--primary);display:inline-flex;align-items:center;gap:7px;font-size:.88rem;text-decoration:none}
    .svc .more:hover{color:var(--accent-600);text-decoration:none}
    .svc .more svg{transition:transform .2s var(--ease)}
    .svc .more:hover svg{transform:translateX(3px)}
    @media (max-width:920px){.services{grid-template-columns:1fr 1fr}}
    @media (max-width:560px){.services{grid-template-columns:1fr}}

    /* ============== Ablauf ============== */
    .steps{display:grid;grid-template-columns:repeat(4,1fr);gap:0;border:1px solid var(--rule);border-radius:var(--r);overflow:hidden;background:#fff}
    .step{
      position:relative;padding:28px 24px;
      border-right:1px solid var(--rule);
      display:flex;flex-direction:column;gap:10px;
    }
    .step:last-child{border-right:0}
    .step .n{
      width:34px;height:34px;
      background:var(--primary);color:#fff;display:grid;place-items:center;
      font-weight:700;font-size:.95rem;border-radius:var(--r-xs);
    }
    .step h3{margin:6px 0 0;font-size:1.05rem}
    .step p{margin:0;color:var(--slate-600);font-size:.9rem}
    @media (max-width:980px){
      .steps{grid-template-columns:1fr 1fr}
      .step{border-right:0;border-bottom:1px solid var(--rule)}
      .step:nth-child(2n){border-right:0}
      .step:nth-child(odd){border-right:1px solid var(--rule)}
      .step:nth-last-child(-n+2){border-bottom:0}
    }
    @media (max-width:520px){
      .steps{grid-template-columns:1fr}
      .step{border-right:0 !important;border-bottom:1px solid var(--rule)}
      .step:last-child{border-bottom:0}
    }

    /* ============== Über uns ============== */
    .about{display:grid;grid-template-columns:.95fr 1.05fr;gap:48px;align-items:center}
    .about-visual{
      position:relative;aspect-ratio:5/4;
      background:#0a2747;
      border:1px solid var(--rule);
      overflow:hidden;
    }
    .about-visual svg{position:absolute;inset:0;width:100%;height:100%}
    .about-stats{
      position:absolute;left:0;right:0;bottom:0;z-index:3;
      display:grid;grid-template-columns:repeat(3,1fr);gap:0;
      background:#fff;border-top:1px solid var(--rule);
    }
    .about-stats .s{padding:14px 16px;border-right:1px solid var(--rule);text-align:left}
    .about-stats .s:last-child{border-right:0}
    .about-stats .s b{display:block;font-size:1.2rem;color:var(--primary);font-weight:800;line-height:1}
    .about-stats .s span{font-size:.72rem;color:var(--slate-600);font-weight:600;display:block;margin-top:5px;letter-spacing:.04em}
    .about-list{list-style:none;padding:18px 0 0;margin:18px 0 0;display:grid;gap:14px;border-top:1px solid var(--rule)}
    .about-list li{display:flex;align-items:flex-start;gap:12px}
    .about-list li svg{width:20px;height:20px;flex:0 0 20px;color:var(--success);margin-top:3px}
    .about-list li span{font-size:.95rem;color:var(--slate-700)}
    @media (max-width:900px){.about{grid-template-columns:1fr;gap:32px}}

    /* ============== Förderung ============== */
    .funding{
      background:#fff;border:1px solid var(--rule);
      border-left:4px solid var(--accent);
      border-radius:var(--r);padding:clamp(28px,3.5vw,44px);
      display:grid;grid-template-columns:1.3fr 1fr;gap:32px;align-items:center;
    }
    .funding h3{color:var(--slate-900);font-size:clamp(1.3rem,1vw+1rem,1.7rem);margin:0 0 12px}
    .funding p{color:var(--slate-700);margin:0;max-width:60ch;font-size:.98rem}
    .funding .partners{display:flex;flex-wrap:wrap;gap:8px;margin-top:18px}
    .funding .partners span{
      padding:7px 13px;background:var(--slate-100);border:1px solid var(--rule);color:var(--slate-800);
      border-radius:var(--r-xs);font-size:.78rem;font-weight:600;letter-spacing:.02em;
    }
    .funding .act{justify-self:end}
    @media (max-width:820px){.funding{grid-template-columns:1fr}.funding .act{justify-self:start}}

    /* ============== FAQ ============== */
    .faq{max-width:880px;border-top:1px solid var(--rule)}
    .faq details{
      border-bottom:1px solid var(--rule);
      background:#fff;
    }
    .faq summary{
      list-style:none;cursor:pointer;padding:20px 4px;
      display:flex;align-items:center;justify-content:space-between;gap:20px;
      font-weight:600;color:var(--slate-900);font-size:1.02rem;
    }
    .faq summary::-webkit-details-marker{display:none}
    .faq summary .pl{
      flex:0 0 24px;width:24px;height:24px;
      color:var(--primary);
      display:grid;place-items:center;transition:transform .25s var(--ease);
    }
    .faq details[open] summary .pl{transform:rotate(45deg)}
    .faq .a{padding:0 4px 22px;color:var(--slate-700);max-width:74ch;font-size:.95rem;line-height:1.65}
    .faq .a p{margin:0}

    /* ============== Kontakt ============== */
    .contact{display:grid;grid-template-columns:1fr 1.1fr;gap:32px;align-items:start}
    .contact .info{
      background:#fff;border:1px solid var(--rule);border-radius:var(--r);
      padding:28px;
    }
    .contact .info h3{margin:0 0 6px;font-size:1.15rem}
    .info-list{list-style:none;padding:0;margin:18px 0 0;border-top:1px solid var(--rule)}
    .info-list li{
      display:flex;gap:14px;padding:16px 0;border-bottom:1px solid var(--rule);align-items:flex-start;
    }
    .info-list li:last-child{border-bottom:0}
    .info-list .ico{
      flex:0 0 38px;width:38px;height:38px;border-radius:var(--r-sm);background:var(--primary-50);color:var(--primary);
      display:grid;place-items:center;
    }
    .info-list .k{display:block;font-size:.74rem;letter-spacing:.1em;text-transform:uppercase;color:var(--slate-500);font-weight:700}
    .info-list .v{display:block;font-weight:600;color:var(--slate-900);margin-top:3px;font-size:.95rem}
    .info-list .v a{color:var(--slate-900)}
    .info-list .v a:hover{color:var(--accent-600)}

    form.cf{
      background:#fff;border:1px solid var(--rule);border-radius:var(--r);
      padding:28px;
      display:grid;gap:16px;
    }
    form.cf .row{display:grid;grid-template-columns:1fr 1fr;gap:14px}
    form.cf label{display:block}
    form.cf .lbl{display:block;font-size:.82rem;font-weight:600;color:var(--slate-800);margin-bottom:6px}
    form.cf .req{color:var(--accent-600);margin-left:2px}
    form.cf input,form.cf select,form.cf textarea{
      width:100%;padding:11px 13px;background:#fff;border:1px solid var(--rule);
      border-radius:var(--r-sm);font:inherit;color:var(--slate-900);font-size:.94rem;
      transition:border-color .2s var(--ease), box-shadow .2s var(--ease);
    }
    form.cf input::placeholder,form.cf textarea::placeholder{color:var(--slate-400)}
    form.cf input:focus,form.cf select:focus,form.cf textarea:focus{
      outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(0,56,116,.12);
    }
    form.cf textarea{min-height:130px;resize:vertical}
    form.cf .check{display:flex;gap:10px;align-items:flex-start;font-size:.86rem;color:var(--slate-600);padding-top:4px}
    form.cf .check input{width:auto;border:1px solid var(--slate-300);padding:0;margin-top:3px}
    form.cf .submit{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-top:6px;padding-top:16px;border-top:1px solid var(--rule)}
    form.cf .submit .small{margin:0}
    @media (max-width:900px){.contact{grid-template-columns:1fr}form.cf .row{grid-template-columns:1fr}}

    /* ============== Footer ============== */
    footer.foot{background:var(--primary-800);color:#9aa9c0;padding:64px 0 0;border-top:3px solid var(--accent)}
    footer.foot a{color:#cfd9e6;text-decoration:none}
    footer.foot a:hover{color:#fff;text-decoration:underline}

    .foot-top{display:grid;grid-template-columns:1.5fr 1fr 1fr 1fr;gap:40px;padding-bottom:48px;border-bottom:1px solid rgba(255,255,255,.08)}
    .foot-top h4{color:#fff;font-size:.78rem;letter-spacing:.14em;text-transform:uppercase;margin-bottom:16px;font-weight:600}
    .foot-top ul{list-style:none;padding:0;margin:0}
    .foot-top li{margin:8px 0;font-size:.92rem}
    .foot-brand{display:flex;align-items:center;gap:12px;color:#fff;margin-bottom:16px}
    .foot-desc{color:#9aa9c0;max-width:36ch;font-size:.92rem;line-height:1.65}
    .foot-langs{display:flex;flex-wrap:wrap;gap:6px;margin-top:14px}
    .foot-langs span,.foot-langs button{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);padding:5px 10px;border-radius:var(--r-xs);font-size:.72rem;font-weight:600;color:#cfd9e6;letter-spacing:.04em;font-family:inherit;cursor:pointer;transition:background .15s,color .15s,border-color .15s}
    .foot-langs button:hover{background:rgba(255,255,255,.16);color:#fff;border-color:rgba(255,255,255,.25)}
    .foot-langs button[aria-current="true"]{background:#fff;color:var(--primary);border-color:#fff;cursor:default}

    .foot-bot{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;padding:22px 0;font-size:.82rem;color:#8a99b3}
    .foot-bot nav a{margin-left:18px}
    @media (max-width:900px){.foot-top{grid-template-columns:1fr 1fr;gap:32px}}
    @media (max-width:540px){.foot-top{grid-template-columns:1fr}.foot-bot{flex-direction:column;align-items:flex-start}.foot-bot nav a{margin:0 18px 0 0}}

    /* Reveal */
    .reveal{opacity:0;transform:translateY(12px);transition:opacity .5s var(--ease), transform .5s var(--ease)}
    .reveal.in{opacity:1;transform:none}
    .reveal-stagger > *{opacity:0;transform:translateY(12px);transition:opacity .45s var(--ease), transform .45s var(--ease)}
    .reveal-stagger.in > *{opacity:1;transform:none}
    .reveal-stagger.in > *:nth-child(1){transition-delay:.04s}
    .reveal-stagger.in > *:nth-child(2){transition-delay:.12s}
    .reveal-stagger.in > *:nth-child(3){transition-delay:.20s}
    .reveal-stagger.in > *:nth-child(4){transition-delay:.28s}
    .reveal-stagger.in > *:nth-child(5){transition-delay:.36s}
    .reveal-stagger.in > *:nth-child(6){transition-delay:.44s}

    @media (prefers-reduced-motion: reduce){
      *,*::before,*::after{animation:none !important;transition:none !important}
      .reveal,.reveal-stagger > *{opacity:1;transform:none}
      html{scroll-behavior:auto}
    }

    /* ============== RTL Support (Arabisch) ============== */
    [dir="rtl"] .eyebrow::before{margin-right:0;margin-left:0}
    [dir="rtl"] .hero-facts .f:nth-child(odd){padding-right:0;padding-left:18px;border-right:0;border-left:1px solid var(--rule)}
    [dir="rtl"] .hero-facts .f:nth-child(even){padding-left:0;padding-right:18px}
    [dir="rtl"] .hero-badge{left:auto;right:0;border-right:0;border-left:1px solid var(--rule)}
    [dir="rtl"] .util .info{flex-direction:row-reverse}
    [dir="rtl"] nav.nav{margin-left:0;margin-right:auto}
    [dir="rtl"] .audience-list li,
    [dir="rtl"] .about-list li{flex-direction:row-reverse;text-align:right}
    [dir="rtl"] .btn .arr,
    [dir="rtl"] .btn-line .arr{transform:scaleX(-1)}
    [dir="rtl"] .btn:hover .arr,
    [dir="rtl"] .btn-line:hover .arr{transform:scaleX(-1) translateX(3px)}
    [dir="rtl"] .more svg{transform:scaleX(-1)}
    [dir="rtl"] .foot-bot nav a{margin-left:0;margin-right:18px}
    [dir="rtl"] .foot-bot nav a:first-child{margin-right:0}
    [dir="rtl"] .skip{left:auto;right:-9999px}
    [dir="rtl"] .skip:focus{left:auto;right:8px}
    /* ============== Mega Menu ============== */
    nav.nav .has.mega{position:static}
    .megapanel{
      position:absolute;left:0;right:0;top:100%;
      background:#fff;
      border-bottom:1px solid var(--rule);
      box-shadow:var(--shadow-3);
      display:none;z-index:50;
    }
    .megapanel::before{content:"";position:absolute;left:0;right:0;top:-12px;height:12px;background:transparent}
    nav.nav .has.mega:hover .megapanel,
    nav.nav .has.mega:focus-within .megapanel,
    nav.nav .has.mega .megapanel:hover{display:block}
    .megapanel-inner{
      padding:32px var(--pad);
      display:grid;grid-template-columns:repeat(3,1fr);gap:36px;
    }
    .mp-col h4{
      font-size:.72rem;letter-spacing:.14em;text-transform:uppercase;
      font-weight:700;color:var(--primary);
      margin:0 0 14px;padding-bottom:10px;
      border-bottom:1px solid var(--rule);
    }
    .mp-col a{
      display:block;padding:9px 10px;margin:0 -10px;
      font-size:.92rem;font-weight:600;color:var(--slate-800);
      text-decoration:none !important;
      border-radius:var(--r-sm);
      transition:background .15s var(--ease), color .15s var(--ease);
    }
    .mp-col a small{
      display:block;font-weight:500;color:var(--slate-500);
      font-size:.76rem;margin-top:2px;letter-spacing:0;
    }
    .mp-col a:hover{background:var(--primary-50);color:var(--primary)}
    .mp-col a:hover small{color:var(--primary)}
    .mp-col a::after{display:none !important}

    @media (max-width:1080px){
      nav.nav.open .megapanel{
        position:static;display:block;padding:0 0 12px 14px;
        border:0;box-shadow:none;background:transparent;z-index:auto;
      }
      nav.nav.open .megapanel-inner{
        padding:0;grid-template-columns:1fr;gap:12px;
      }
      nav.nav.open .mp-col h4{
        margin:14px 0 6px;padding-bottom:6px;
      }
      nav.nav.open .mp-col a{margin:0;padding:8px 12px}
    }

    /* ============== Split Layout (Register) ============== */
    .reg-split{padding:clamp(48px,7vw,84px) 0;background:linear-gradient(180deg, var(--white) 0%, var(--tone) 100%);position:relative;overflow:hidden;min-height:calc(100vh - 220px)}
    .reg-split::before{content:"";position:absolute;top:-120px;left:-160px;width:720px;height:720px;background:radial-gradient(ellipse, var(--primary-50) 0%, transparent 65%);opacity:.55;z-index:0;pointer-events:none}
    .reg-split .wrap{position:relative;z-index:1}
    .reg-grid{display:grid;grid-template-columns:1fr 1fr;gap:clamp(32px,5vw,72px);align-items:start}
    .reg-intro{padding:0}
    .reg-intro .mod-tag{display:inline-flex;align-items:center;gap:8px;background:var(--accent);color:#fff;font-size:.72rem;letter-spacing:.14em;text-transform:uppercase;font-weight:700;padding:8px 14px;border-radius:var(--r-sm);margin-bottom:22px}
    .reg-intro .mod-tag::before{content:"";width:8px;height:8px;background:#fff;border-radius:50%}
    .reg-intro .eyebrow{display:inline-flex;margin-bottom:14px}
    .reg-intro h1{font-size:clamp(1.9rem, 2vw + 1.2rem, 2.8rem);line-height:1.15;letter-spacing:-.02em;margin:0 0 18px;color:var(--slate-900)}
    .reg-intro h1 .acc{color:var(--accent-600)}
    .reg-intro .lead{font-size:1rem;line-height:1.65;max-width:48ch;margin:0 0 28px;color:var(--slate-700)}
    .reg-features{list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:14px;border-top:1px solid var(--rule);padding-top:24px}
    .reg-features li{display:flex;align-items:flex-start;gap:14px;font-size:.92rem;line-height:1.55;color:var(--slate-700)}
    .reg-features li svg{flex:none;width:18px;height:18px;color:var(--success);margin-top:3px}
    .reg-features li strong{display:block;color:var(--slate-900);font-weight:700;font-size:.96rem;margin-bottom:2px}
    .reg-form-col .login-card{max-width:none;margin:0}
    .reg-form-col .login-trust{max-width:none;margin-top:28px}

    @media (max-width:960px){
      .reg-grid{grid-template-columns:1fr;gap:36px}
      .reg-intro{position:static;text-align:center}
      .reg-intro .mod-tag, .reg-intro .eyebrow{justify-content:center}
      .reg-intro .lead{margin-left:auto;margin-right:auto}
      .reg-features{max-width:520px;margin:0 auto}
    }

    /* ============== Modul-Hero (Login) ============== */
    .hero-mod{padding:clamp(48px,7vw,80px) 0 clamp(28px,4vw,48px);background:var(--white);border-bottom:1px solid var(--rule);text-align:center;position:relative;overflow:hidden}
    .hero-mod::before{content:"";position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:900px;height:340px;background:radial-gradient(ellipse, var(--primary-50) 0%, transparent 70%);opacity:.5;z-index:0;pointer-events:none}
    .hero-mod .wrap{position:relative;z-index:1}
    .hero-mod-content{max-width:720px;margin:0 auto}
    .mod-tag{display:inline-flex;align-items:center;gap:8px;background:var(--accent);color:#fff;font-size:.72rem;letter-spacing:.14em;text-transform:uppercase;font-weight:700;padding:8px 14px;border-radius:var(--r-sm);margin-bottom:22px}
    .mod-tag::before{content:"";width:8px;height:8px;background:#fff;border-radius:50%}
    .hero-mod .eyebrow{margin-bottom:14px;justify-content:center;display:inline-flex}
    .hero-mod h1{font-size:clamp(1.8rem, 2vw + 1.2rem, 2.6rem);line-height:1.15;letter-spacing:-.02em;margin:0 0 16px;color:var(--slate-900)}
    .hero-mod h1 .acc{color:var(--accent-600)}
    .hero-mod .lead{font-size:1rem;line-height:1.6;max-width:60ch;margin:0 auto;color:var(--slate-700)}

    /* ============== Login Card & Tabs ============== */
    .login-section{padding:clamp(36px,5vw,64px) 0 clamp(48px,6vw,80px);background:var(--tone)}
    .login-card{max-width:540px;margin:0 auto;background:#fff;border:1px solid var(--rule);border-radius:var(--r);box-shadow:var(--shadow-2);overflow:hidden}
    .login-tabs{display:grid;grid-template-columns:1fr 1fr;border-bottom:1px solid var(--rule);background:var(--slate-50)}
    .login-tab{appearance:none;background:transparent;border:0;padding:18px 16px;cursor:pointer;font-size:.9rem;font-weight:600;color:var(--slate-600);transition:background .15s var(--ease), color .15s var(--ease);display:inline-flex;align-items:center;justify-content:center;gap:9px;font-family:inherit;border-bottom:3px solid transparent;margin-bottom:-1px}
    .login-tab svg{width:16px;height:16px}
    .login-tab:hover{background:rgba(255,255,255,.6);color:var(--slate-800)}
    .login-tab.active{background:#fff;color:var(--primary);border-bottom-color:var(--primary)}
    .login-body{padding:clamp(28px,4vw,40px) clamp(24px,4vw,40px) 32px}
    .login-form{display:none;flex-direction:column;gap:18px}
    .login-form.active{display:flex}
    .login-intro{font-size:.92rem;line-height:1.55;color:var(--slate-600);margin:0 0 6px;padding-bottom:18px;border-bottom:1px dashed var(--rule)}

    /* form fields */
    .lf-row{display:flex;flex-direction:column;gap:7px}
    .lf-row label{font-size:.82rem;font-weight:600;color:var(--slate-800);letter-spacing:.01em}
    .lf-row .input-wrap{position:relative}
    .lf-row .input-wrap > svg{position:absolute;left:14px;top:50%;transform:translateY(-50%);width:16px;height:16px;color:var(--slate-400);pointer-events:none}
    .lf-row input[type="email"],
    .lf-row input[type="password"],
    .lf-row input[type="text"]{
      width:100%;padding:12px 14px 12px 42px;font-family:inherit;font-size:.94rem;line-height:1.3;
      color:var(--slate-900);background:#fff;border:1px solid var(--slate-300);border-radius:var(--r-sm);
      transition:border-color .15s var(--ease), box-shadow .15s var(--ease);
    }
    .lf-row input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px var(--primary-100)}
    .lf-row input:focus + svg, .lf-row .input-wrap:focus-within > svg{color:var(--primary)}
    .lf-pw-toggle{position:absolute;right:8px;top:50%;transform:translateY(-50%);background:transparent;border:0;cursor:pointer;color:var(--slate-500);padding:6px;border-radius:var(--r-xs);display:inline-flex;align-items:center;justify-content:center;font-family:inherit}
    .lf-pw-toggle:hover{color:var(--primary);background:var(--slate-100)}
    .lf-pw-toggle svg{width:16px;height:16px}

    .lf-meta{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;font-size:.85rem;margin-top:-4px}
    .lf-remember{display:inline-flex;align-items:center;gap:8px;cursor:pointer;color:var(--slate-700);user-select:none}
    .lf-remember input{appearance:none;-webkit-appearance:none;width:18px;height:18px;border:1.5px solid var(--slate-300);border-radius:4px;background:#fff;cursor:pointer;display:inline-grid;place-items:center;transition:background .15s var(--ease), border-color .15s var(--ease)}
    .lf-remember input:checked{background:var(--primary);border-color:var(--primary)}
    .lf-remember input:checked::after{content:"";width:10px;height:6px;border-left:2px solid #fff;border-bottom:2px solid #fff;transform:rotate(-45deg) translate(1px,-2px)}
    .lf-forgot{color:var(--primary);text-decoration:none;font-weight:600}
    .lf-forgot:hover{text-decoration:underline}

    .lf-submit{display:inline-flex;align-items:center;justify-content:center;gap:9px;padding:13px 18px;background:var(--primary);color:#fff;border:0;border-radius:var(--r-sm);font-family:inherit;font-size:.95rem;font-weight:700;cursor:pointer;transition:background .15s var(--ease)}
    .lf-submit:hover{background:var(--primary-700)}
    .lf-submit svg{width:14px;height:14px;transition:transform .2s var(--ease)}
    .lf-submit:hover svg{transform:translateX(3px)}

    .lf-divider{display:flex;align-items:center;gap:14px;margin:6px 0 -2px;font-size:.78rem;color:var(--slate-400);text-transform:uppercase;letter-spacing:.1em;font-weight:600}
    .lf-divider::before, .lf-divider::after{content:"";flex:1;height:1px;background:var(--slate-200)}

    .lf-register{font-size:.9rem;color:var(--slate-700);text-align:center;line-height:1.55;margin:0}
    .lf-register a{color:var(--primary);font-weight:700;text-decoration:none}
    .lf-register a:hover{text-decoration:underline}

    /* trust strip below card */
    .login-trust{max-width:540px;margin:28px auto 8px;padding:14px 16px;display:flex;flex-wrap:wrap;justify-content:center;gap:14px 32px;font-size:.78rem;color:var(--slate-500)}
    .login-trust span{display:inline-flex;align-items:center;gap:8px}
    .login-trust svg{width:14px;height:14px;color:var(--success)}

    @media (max-width:540px){
      .lf-meta{flex-direction:column;align-items:flex-start;gap:10px}
    }
  </style>
</head>
<body>

<a class="skip" href="#main" data-i18n="skip">Zum Inhalt springen</a>

<!-- ====================== Top utility ====================== -->
<div class="util" role="region" data-i18n-attr="aria-label:util.bar_label" aria-label="Servicezeile">
  <div class="wrap">
    <div class="info">
      <span><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 1118 0z"/><circle cx="12" cy="10" r="3"/></svg><span data-i18n="util.loc">Köln · Nordrhein-Westfalen</span></span>
      <span><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92V21a1 1 0 01-1.1 1A19 19 0 012 4.1 1 1 0 013 3h4.09a1 1 0 011 .75l1 4a1 1 0 01-.27 1L7 10.5a16 16 0 006.5 6.5l1.75-1.82a1 1 0 011-.27l4 1a1 1 0 01.75 1z"/></svg><a href="tel:+4922100000000">+49&nbsp;221&nbsp;0000&nbsp;0000</a></span>
      <span><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4z"/><path d="M22 6l-10 7L2 6"/></svg><a href="mailto:info@bc-bildungscenter-cologne.de">info@bc-bildungscenter-cologne.de</a></span>
    </div>
    <div class="lang" role="group" data-i18n-attr="aria-label:util.lang_label" aria-label="Sprache auswählen">
      <button type="button" aria-current="true" data-lang="de" lang="de" title="Deutsch">DE</button>
      <button type="button" data-lang="en" lang="en" title="English">EN</button>
      <button type="button" data-lang="tr" lang="tr" title="Türkçe">TR</button>
      <button type="button" data-lang="ru" lang="ru" title="Русский">RU</button>
      <button type="button" data-lang="ar" lang="ar" title="العربية">AR</button>
      <button type="button" data-lang="fr" lang="fr" title="Français">FR</button>
      <button type="button" data-lang="es" lang="es" title="Español">ES</button>
    </div>
  </div>
</div>

<!-- ====================== Header ====================== -->
<header class="head" role="banner">
  <div class="wrap">
    <a href="index.html" class="brand" data-i18n-attr="aria-label:brand.aria" aria-label="BC BildungsCenter Cologne – Startseite">
      <span class="brand-mark" aria-hidden="true">BC</span>
      <span class="brand-text">
        <span data-i18n="brand.name">BildungsCenter Cologne</span>
      </span>
    </a>

    <button class="burger" aria-expanded="false" aria-controls="primary-nav" data-i18n-attr="aria-label:nav.menu_open" aria-label="Menü öffnen">
      <span aria-hidden="true"></span>
    </button>

    <nav class="nav" id="primary-nav" data-i18n-attr="aria-label:nav.main_label" aria-label="Hauptnavigation">
      <ul>
        <li class="has mega">
          <a href="angebote.html" aria-haspopup="true">
            <span data-i18n="nav.edu">Bildungsangebote</span>
            <svg class="chev" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>
          </a>
          <div class="megapanel" role="menu">
            <div class="megapanel-inner">
              <div class="mp-col">
                <h4 data-i18n="mega.ang.h1">Zielgruppen</h4>
                <a href="arbeitssuchende.html" role="menuitem"><span data-i18n="mega.ang.l1a">Für Arbeitssuchende</span><small data-i18n="mega.ang.s1a">Qualifizierung mit Förderung</small></a>
                <a href="unternehmen.html" role="menuitem"><span data-i18n="mega.ang.l1b">Für Unternehmen</span><small data-i18n="mega.ang.s1b">Weiterbildung & Inhouse</small></a>
                <a href="zielgruppen.html" role="menuitem"><span data-i18n="mega.ang.l1c">Wer profitiert?</span><small data-i18n="mega.ang.s1c">6 typische Lebenslagen</small></a>
              </div>
              <div class="mp-col">
                <h4 data-i18n="mega.ang.h2">Programme im Detail</h4>
                <a href="grundlagen.html" role="menuitem"><span data-i18n="mega.ang.l2a">Grundlagen Schweißtechnik</span><small>M1</small></a>
                <a href="ehand.html" role="menuitem"><span data-i18n="mega.ang.l2b">Lichtbogenhand (E-Hand)</span><small>M2 · ISO 4063 · 111</small></a>
                <a href="mag.html" role="menuitem"><span data-i18n="mega.ang.l2c">Metallaktivgas (MAG)</span><small>M3 · ISO 4063 · 135</small></a>
                <a href="wig.html" role="menuitem"><span data-i18n="mega.ang.l2d">Wolframinertgas (WIG)</span><small>M4 · ISO 4063 · 141</small></a>
                <a href="tuev-pruefung.html" role="menuitem"><span data-i18n="mega.ang.l2e">TÜV-Prüfungsvorbereitung</span><small>M5</small></a>
                <a href="sprachfoerderung.html" role="menuitem"><span data-i18n="mega.ang.l2f">Berufsbezogene Sprachförderung</span><small>M6</small></a>
              </div>
              <div class="mp-col">
                <h4 data-i18n="mega.ang.h3">Praktisches</h4>
                <a href="format.html" role="menuitem"><span data-i18n="mega.ang.l3a">Format & Leistungen</span><small data-i18n="mega.ang.s3a">Vollzeit · Teilzeit · Inkludiert</small></a>
                <a href="voraussetzungen.html" role="menuitem"><span data-i18n="mega.ang.l3b">Voraussetzungen</span><small data-i18n="mega.ang.s3b">Was Sie mitbringen sollten</small></a>
                <a href="kontakt.html" role="menuitem"><span data-i18n="mega.ang.l3c">Kostenfreie Beratung</span><small data-i18n="mega.ang.s3c">Antwort in 1–2 Werktagen</small></a>
              </div>
            </div>
          </div>
        </li>
        <li class="has mega">
          <a href="verfahren.html" aria-haspopup="true">
            <span data-i18n="nav.proc">Schweißverfahren</span>
            <svg class="chev" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>
          </a>
          <div class="megapanel" role="menu">
            <div class="megapanel-inner">
              <div class="mp-col">
                <h4 data-i18n="mega.verf.h1">Verfahren & Prüfung</h4>
                <a href="ehand.html" role="menuitem"><span data-i18n="mega.verf.l1a">Lichtbogenhand (E-Hand)</span><small>ISO 4063 · 111</small></a>
                <a href="mag.html" role="menuitem"><span data-i18n="mega.verf.l1b">Metallaktivgas (MAG)</span><small>ISO 4063 · 135</small></a>
                <a href="wig.html" role="menuitem"><span data-i18n="mega.verf.l1c">Wolframinertgas (WIG)</span><small>ISO 4063 · 141</small></a>
                <a href="tuev-pruefung.html" role="menuitem"><span data-i18n="mega.verf.l1d">Schweißprüfung TÜV</span><small data-i18n="mega.verf.s1d">Anerkannter Nachweis</small></a>
                <a href="kompetenz-einschaetzung.html" role="menuitem"><span data-i18n="mega.verf.l1e">Kompetenz-Einschätzung</span><small data-i18n="mega.verf.s1e">Standortbestimmung</small></a>
              </div>
              <div class="mp-col">
                <h4 data-i18n="mega.verf.h2">Technische Grundlagen</h4>
                <a href="positionen.html" role="menuitem"><span data-i18n="mega.verf.l2a">Schweißpositionen</span><small>PA · PB · PC · PD · PE · PF · PG</small></a>
                <a href="werkstoffe.html" role="menuitem"><span data-i18n="mega.verf.l2b">Werkstoffe</span><small data-i18n="mega.verf.s2b">Stahl · Edelstahl · Aluminium · Kupfer</small></a>
                <a href="schutzgase.html" role="menuitem"><span data-i18n="mega.verf.l2c">Schutzgase</span><small>DIN EN ISO 14175</small></a>
              </div>
              <div class="mp-col">
                <h4 data-i18n="mega.verf.h3">Qualität & Sicherheit</h4>
                <a href="psa.html" role="menuitem"><span data-i18n="mega.verf.l3a">Persönliche Schutzausrüstung</span><small data-i18n="mega.verf.s3a">PSA nach DGUV</small></a>
                <a href="zfp.html" role="menuitem"><span data-i18n="mega.verf.l3b">Zerstörungsfreie Prüfung</span><small>VT · PT · MT · UT · RT · ET</small></a>
              </div>
            </div>
          </div>
        </li>
        <li><a href="ablauf.html" data-i18n="nav.process">Ablauf</a></li>
        <li><a href="foerderung.html" data-i18n="nav.fund">Förderung</a></li>
        <li><a href="ueber-uns.html" data-i18n="nav.about">Über uns</a></li>
        <li><a href="faq.html" data-i18n="nav.faq">FAQ</a></li>
        <li class="head-actions">
          <a class="btn btn-ghost" href="login.php">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4M10 17l5-5-5-5M15 12H3"/></svg>
            <span data-i18n="nav.login">Kunden Login</span>
          </a>
          <a class="btn btn-acc" href="kontakt.html">
            <span data-i18n="nav.cta">Beratung anfragen</span>
            <span class="arr" aria-hidden="true">
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
            </span>
          </a>
        </li>
      </ul>
    </nav>
  </div>
</header>

<main id="main">

  <!-- ====================== Register Split (Hero links · Formular rechts) ====================== -->
  <section class="reg-split" id="top" aria-labelledby="reg-h">
    <div class="wrap">
      <h2 id="reg-h" class="visually-hidden" style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);border:0">Konto erstellen</h2>

      <div class="reg-grid">

        <!-- LINKE SPALTE — Intro -->
        <div class="reg-intro reveal">
          <span class="mod-tag" data-i18n="rg.h.tag">Konto erstellen · DSGVO-konform</span>
          <div class="eyebrow" data-i18n="rg.h.eye">Registrierung</div>
          <h1 id="hero-h" data-i18n-html="rg.h.h1_html">Konto erstellen — <span class="acc">in wenigen Schritten startklar.</span></h1>
          <p class="lead" data-i18n="rg.h.lead">Wählen Sie aus, ob Sie sich als Teilnehmender oder als Unternehmen registrieren möchten. Nach der Anmeldung prüfen wir Ihre Angaben und schalten Ihren Zugang innerhalb von 1–2 Werktagen frei.</p>

          <ul class="reg-features" aria-label="Vorteile">
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
              <div><strong data-i18n="rg.feat1_t">Schnelle Freischaltung</strong><span data-i18n="rg.feat1_p">Ihre Angaben werden geprüft und der Zugang innerhalb von 1–2 Werktagen aktiviert.</span></div>
            </li>
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
              <div><strong data-i18n="rg.feat2_t">DSGVO-konform & SSL-verschlüsselt</strong><span data-i18n="rg.feat2_p">Ihre Daten werden ausschließlich auf Servern in Deutschland verarbeitet.</span></div>
            </li>
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
              <div><strong data-i18n="rg.feat3_t">Persönliche Begleitung</strong><span data-i18n="rg.feat3_p">Bei Fragen erreichen Sie uns Mo. – Fr. von 08 – 17 Uhr direkt im Bildungscenter.</span></div>
            </li>
            <li>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
              <div><strong data-i18n="rg.feat4_t">Kostenfrei & unverbindlich</strong><span data-i18n="rg.feat4_p">Die Konto-Erstellung selbst ist kostenfrei — keine versteckten Gebühren oder Verträge.</span></div>
            </li>
          </ul>
        </div>

        <!-- RECHTE SPALTE — Formular -->
        <div class="reg-form-col reveal">
        <div class="login-card">
        <div class="login-tabs" role="tablist" data-i18n-attr="aria-label:rg.tabs_label" aria-label="Registrierungs-Auswahl">
          <button type="button" class="login-tab active" role="tab" aria-selected="true" aria-controls="form-teil" id="tab-teil" data-target="form-teil">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <span data-i18n="rg.tab_part">Teilnehmende</span>
          </button>
          <button type="button" class="login-tab" role="tab" aria-selected="false" aria-controls="form-unt" id="tab-unt" data-target="form-unt">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg>
            <span data-i18n="rg.tab_comp">Unternehmen</span>
          </button>
        </div>

        <div class="login-body">

          <!-- Teilnehmende Registrierung -->
          <form class="login-form active" id="form-teil" role="tabpanel" aria-labelledby="tab-teil" action="register.php" method="post">
            <input type="hidden" name="user_type" value="participant" />
            <p class="login-intro" data-i18n="rg.part.intro">Erstellen Sie Ihr persönliches Teilnehmer-Konto — für Lernmaterialien, Stundenplan und Prüfungsergebnisse.</p>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
              <div class="lf-row">
                <label for="fn-teil" data-i18n="rg.f_first">Vorname</label>
                <div class="input-wrap">
                  <input type="text" id="fn-teil" name="firstname" required autocomplete="given-name" placeholder="Max" data-i18n-attr="placeholder:rg.f_first_ph" />
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                </div>
              </div>
              <div class="lf-row">
                <label for="ln-teil" data-i18n="rg.f_last">Nachname</label>
                <div class="input-wrap">
                  <input type="text" id="ln-teil" name="lastname" required autocomplete="family-name" placeholder="Mustermann" data-i18n-attr="placeholder:rg.f_last_ph" />
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                </div>
              </div>
            </div>

            <div class="lf-row">
              <label for="email-teil" data-i18n="rg.f_email">E-Mail-Adresse</label>
              <div class="input-wrap">
                <input type="email" id="email-teil" name="email" required autocomplete="email" placeholder="ihre@adresse.de" data-i18n-attr="placeholder:rg.f_email_ph" />
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4z"/><path d="M22 6l-10 7L2 6"/></svg>
              </div>
            </div>

            <div class="lf-row">
              <label for="pw-teil" data-i18n="rg.f_pw">Passwort</label>
              <div class="input-wrap">
                <input type="password" id="pw-teil" name="password" required minlength="8" autocomplete="new-password" placeholder="mindestens 8 Zeichen" data-i18n-attr="placeholder:rg.f_pw_ph" />
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                <button type="button" class="lf-pw-toggle" aria-label="Passwort anzeigen" data-i18n-attr="aria-label:rg.f_pw_show" data-pw-toggle="pw-teil">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
              </div>
            </div>

            <div class="lf-row">
              <label for="pw2-teil" data-i18n="rg.f_pw2">Passwort bestätigen</label>
              <div class="input-wrap">
                <input type="password" id="pw2-teil" name="password_confirm" required minlength="8" autocomplete="new-password" placeholder="••••••••" />
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                <button type="button" class="lf-pw-toggle" aria-label="Passwort anzeigen" data-i18n-attr="aria-label:rg.f_pw_show" data-pw-toggle="pw2-teil">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
              </div>
            </div>

            <label class="lf-remember" style="align-items:flex-start">
              <input type="checkbox" name="agb_dsgvo" required />
              <span data-i18n-html="rg.f_agb_html">Ich stimme den <a href="#" style="color:var(--primary);text-decoration:underline">AGB</a> und der <a href="#" style="color:var(--primary);text-decoration:underline">Datenschutzerklärung</a> zu.</span>
            </label>

            <button type="submit" class="lf-submit">
              <span data-i18n="rg.f_submit_part">Teilnehmer-Konto erstellen</span>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
            </button>

            <div class="lf-divider"><span data-i18n="rg.divider">oder</span></div>

            <p class="lf-register" data-i18n-html="rg.login_html">Schon registriert? <a href="login.php">Zum Login</a>.</p>
            <p class="lf-register" style="margin-top:6px;font-size:.88rem;color:var(--slate-500)">
              <span data-i18n="rg.forgot_lead">Passwort vergessen?</span>
              <a href="forgot-password.php" class="lf-forgot" data-i18n="rg.forgot_link">Reset-Link anfordern</a>
            </p>
          </form>

          <!-- Unternehmen Registrierung -->
          <form class="login-form" id="form-unt" role="tabpanel" aria-labelledby="tab-unt" action="register.php" method="post">
            <input type="hidden" name="user_type" value="company" />
            <p class="login-intro" data-i18n="rg.comp.intro">Erstellen Sie ein Firmen-Konto für Ihren Unternehmens-Dashboard — Mitarbeitende, Schulungen und Zertifikate zentral verwalten.</p>

            <div class="lf-row">
              <label for="comp-name" data-i18n="rg.f_company">Firmenname</label>
              <div class="input-wrap">
                <input type="text" id="comp-name" name="company" required autocomplete="organization" placeholder="Ihre Firma GmbH" data-i18n-attr="placeholder:rg.f_company_ph" />
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/></svg>
              </div>
            </div>

            <div class="lf-row">
              <label for="contact-unt" data-i18n="rg.f_contact">Ansprechpartner / -in</label>
              <div class="input-wrap">
                <input type="text" id="contact-unt" name="contact" required autocomplete="name" placeholder="Maria Mustermann" data-i18n-attr="placeholder:rg.f_contact_ph" />
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              </div>
            </div>

            <div class="lf-row">
              <label for="email-unt" data-i18n="rg.f_email_comp">Geschäfts-E-Mail</label>
              <div class="input-wrap">
                <input type="email" id="email-unt" name="email" required autocomplete="email" placeholder="kontakt@firma.de" data-i18n-attr="placeholder:rg.f_email_comp_ph" />
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v16H4z"/><path d="M22 6l-10 7L2 6"/></svg>
              </div>
            </div>

            <div class="lf-row">
              <label for="phone-unt" data-i18n="rg.f_phone">Telefon (optional)</label>
              <div class="input-wrap">
                <input type="tel" id="phone-unt" name="phone" autocomplete="tel" placeholder="+49 …" />
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92V21a1 1 0 01-1.1 1A19 19 0 012 4.1 1 1 0 013 3h4.09a1 1 0 011 .75l1 4a1 1 0 01-.27 1L7 10.5a16 16 0 006.5 6.5l1.75-1.82a1 1 0 011-.27l4 1a1 1 0 01.75 1z"/></svg>
              </div>
            </div>

            <div class="lf-row">
              <label for="pw-unt" data-i18n="rg.f_pw">Passwort</label>
              <div class="input-wrap">
                <input type="password" id="pw-unt" name="password" required minlength="8" autocomplete="new-password" placeholder="mindestens 8 Zeichen" data-i18n-attr="placeholder:rg.f_pw_ph" />
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                <button type="button" class="lf-pw-toggle" aria-label="Passwort anzeigen" data-i18n-attr="aria-label:rg.f_pw_show" data-pw-toggle="pw-unt">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
              </div>
            </div>

            <div class="lf-row">
              <label for="pw2-unt" data-i18n="rg.f_pw2">Passwort bestätigen</label>
              <div class="input-wrap">
                <input type="password" id="pw2-unt" name="password_confirm" required minlength="8" autocomplete="new-password" placeholder="••••••••" />
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                <button type="button" class="lf-pw-toggle" aria-label="Passwort anzeigen" data-i18n-attr="aria-label:rg.f_pw_show" data-pw-toggle="pw2-unt">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
              </div>
            </div>

            <label class="lf-remember" style="align-items:flex-start">
              <input type="checkbox" name="agb_dsgvo" required />
              <span data-i18n-html="rg.f_agb_comp_html">Wir akzeptieren die <a href="#" style="color:var(--primary);text-decoration:underline">AGB</a>, die <a href="#" style="color:var(--primary);text-decoration:underline">Datenschutzerklärung</a> und die <a href="#" style="color:var(--primary);text-decoration:underline">Auftragsverarbeitungsvereinbarung</a>.</span>
            </label>

            <button type="submit" class="lf-submit">
              <span data-i18n="rg.f_submit_comp">Firmen-Konto erstellen</span>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg>
            </button>

            <div class="lf-divider"><span data-i18n="rg.divider">oder</span></div>

            <p class="lf-register" data-i18n-html="rg.login_comp_html">Schon registriert? <a href="login.php">Zum Login</a> oder <a href="kontakt.html">individuelle Inhouse-Schulung anfragen</a>.</p>
            <p class="lf-register" style="margin-top:6px;font-size:.88rem;color:var(--slate-500)">
              <span data-i18n="rg.forgot_lead">Passwort vergessen?</span>
              <a href="forgot-password.php" class="lf-forgot" data-i18n="rg.forgot_link">Reset-Link anfordern</a>
            </p>
          </form>

        </div>
      </div>

          <div class="login-trust" aria-label="Sicherheits-Hinweise">
            <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg><span data-i18n="rg.trust_ssl">SSL-verschlüsselt</span></span>
            <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="9"/></svg><span data-i18n="rg.trust_dsgvo">DSGVO-konform</span></span>
            <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg><span data-i18n="rg.trust_data">Daten in Deutschland</span></span>
          </div>
        </div><!-- /reg-form-col -->

      </div><!-- /reg-grid -->
    </div>
  </section>


</main>

<!-- ====================== Footer ====================== -->
<footer class="foot" role="contentinfo">
  <div class="wrap">
    <div class="foot-top">
      <div>
        <div class="foot-brand">
          <span class="brand-mark" aria-hidden="true">BC</span>
          <span class="brand-text" style="color:#fff">
            BildungsCenter Cologne
            <small style="color:#9aa9c0" data-i18n="brand.sub">UG (haftungsbeschränkt)</small>
          </span>
        </div>
        <p class="foot-desc" data-i18n="foot.desc">
          Praxisnahe Qualifizierung in der Schweißtechnik — verwurzelt in Köln,
          ausgerichtet am Arbeitsmarkt.
        </p>
        <div class="foot-langs" data-i18n-attr="aria-label:foot.langs_label" aria-label="Verfügbare Sprachen">
          <button type="button" data-lang="de" lang="de" title="Deutsch">DE</button><button type="button" data-lang="en" lang="en" title="English">EN</button><button type="button" data-lang="tr" lang="tr" title="Türkçe">TR</button><button type="button" data-lang="ru" lang="ru" title="Русский">RU</button><button type="button" data-lang="ar" lang="ar" title="العربية">AR</button><button type="button" data-lang="fr" lang="fr" title="Français">FR</button><button type="button" data-lang="es" lang="es" title="Español">ES</button>
        </div>
      </div>
      <div>
        <h4 data-i18n="foot.h_edu">Bildung</h4>
        <ul>
          <li><a href="angebote.html" data-i18n="foot.l_off">Bildungsangebote</a></li>
          <li><a href="verfahren.html" data-i18n="foot.l_proc">Schweißverfahren</a></li>
          <li><a href="ablauf.html" data-i18n="foot.l_process">Ablauf</a></li>
          <li><a href="foerderung.html" data-i18n="foot.l_fund">Service &amp; Förderung</a></li>
        </ul>
      </div>
      <div>
        <h4 data-i18n="foot.h_comp">Unternehmen</h4>
        <ul>
          <li><a href="ueber-uns.html" data-i18n="foot.l_about">Über uns</a></li>
          <li><a href="faq.html" data-i18n="foot.l_faq">Häufige Fragen</a></li>
          <li><a href="kontakt.html" data-i18n="foot.l_contact">Kontakt</a></li>
          <li data-i18n="foot.l_career">Karriere — bald</li>
        </ul>
      </div>
      <div>
        <h4 data-i18n="foot.h_contact">Kontakt</h4>
        <ul>
          <li data-i18n="foot.l_loc">Köln · NRW</li>
          <li><a href="mailto:info@bc-bildungscenter-cologne.de">info@bc-bildungscenter-cologne.de</a></li>
          <li><a href="tel:+4922100000000">+49 221 0000 0000</a></li>
          <li data-i18n="foot.l_hours">Mo. – Fr. · 08 – 17 Uhr</li>
        </ul>
      </div>
    </div>

    <div class="foot-bot">
      <div>© <span id="year"></span> BC BildungsCenter Cologne UG (haftungsbeschränkt). <span data-i18n="foot.copy">Alle Rechte vorbehalten.</span></div>
      <nav data-i18n-attr="aria-label:foot.legal_label" aria-label="Rechtliche Hinweise">
        <a href="#" data-i18n="foot.l_imp">Impressum</a>
        <a href="#" data-i18n="foot.l_pri">Datenschutz</a>
        <a href="#" data-i18n="foot.l_agb">AGB</a>
        <a href="#" data-i18n="foot.l_cook">Cookies</a>
      </nav>
    </div>
  </div>
</footer>

<script>
  document.getElementById('year').textContent = new Date().getFullYear();

  /* =========================================================
     Login: Tab-Switcher & Passwort-Toggle
     ========================================================= */
  (function(){
    var tabs = document.querySelectorAll('.login-tab');
    var forms = document.querySelectorAll('.login-form');
    tabs.forEach(function(tab){
      tab.addEventListener('click', function(){
        var target = tab.getAttribute('data-target');
        tabs.forEach(function(t){
          var on = t === tab;
          t.classList.toggle('active', on);
          t.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        forms.forEach(function(f){ f.classList.toggle('active', f.id === target); });
      });
    });

    document.querySelectorAll('.lf-pw-toggle').forEach(function(btn){
      btn.addEventListener('click', function(){
        var input = document.getElementById(btn.getAttribute('data-pw-toggle'));
        if (!input) return;
        var isPw = input.type === 'password';
        input.type = isPw ? 'text' : 'password';
        btn.setAttribute('aria-pressed', isPw ? 'true' : 'false');
      });
    });

    // Form wird via HTML action="register.php" submitted.
    // Vor dem Submit: Passwort-Match-Check; bei Mismatch verhindern wir das Submit.
    document.querySelectorAll('.login-form').forEach(function(form){
      form.addEventListener('submit', function(e){
        var pw = form.querySelector('input[name="password"]');
        var pw2 = form.querySelector('input[name="password_confirm"]');
        if (pw && pw2 && pw.value !== pw2.value) {
          e.preventDefault();
          var lang = (localStorage.getItem('lang') || 'de');
          pw2.setCustomValidity(I18N[lang]['rg.pw_mismatch'] || 'Passwörter stimmen nicht überein.');
          pw2.reportValidity();
          pw2.addEventListener('input', function(){ pw2.setCustomValidity(''); }, { once:true });
          return;
        }
        var btn = form.querySelector('.lf-submit span');
        if (btn) btn.textContent = '…';
      });
    });
  })();

  /* =========================================================
     i18n — Translation Dictionary for DE/EN/TR/RU/AR/FR/ES
     Hinweis: Institutionelle deutsche Begriffe (Bildungsgutschein,
     AVGS, AZAV, Agentur für Arbeit, Jobcenter, TÜV-Abnahme,
     MAG, WIG, E-Hand) bleiben in allen Sprachen erhalten,
     da sie offizielle deutsche Bezeichnungen sind.
     ========================================================= */
  var I18N = {
    de: {
      "rg.feat1_t": "Schnelle Freischaltung",
      "rg.feat1_p": "Ihre Angaben werden geprüft und der Zugang innerhalb von 1–2 Werktagen aktiviert.",
      "rg.feat2_t": "DSGVO-konform & SSL-verschlüsselt",
      "rg.feat2_p": "Ihre Daten werden ausschließlich auf Servern in Deutschland verarbeitet.",
      "rg.feat3_t": "Persönliche Begleitung",
      "rg.feat3_p": "Bei Fragen erreichen Sie uns Mo. – Fr. von 08 – 17 Uhr direkt im Bildungscenter.",
      "rg.feat4_t": "Kostenfrei & unverbindlich",
      "rg.feat4_p": "Die Konto-Erstellung selbst ist kostenfrei — keine versteckten Gebühren oder Verträge.",
      "rg.h.tag": "Konto erstellen · DSGVO-konform",
      "rg.h.eye": "Registrierung",
      "rg.h.h1_html": "Konto erstellen — <span class=\"acc\">in wenigen Schritten startklar.</span>",
      "rg.h.lead": "Wählen Sie aus, ob Sie sich als Teilnehmender oder als Unternehmen registrieren möchten. Nach der Anmeldung prüfen wir Ihre Angaben und schalten Ihren Zugang innerhalb von 1–2 Werktagen frei.",
      "rg.tabs_label": "Registrierungs-Auswahl",
      "rg.tab_part": "Teilnehmende",
      "rg.tab_comp": "Unternehmen",
      "rg.part.intro": "Erstellen Sie Ihr persönliches Teilnehmer-Konto — für Lernmaterialien, Stundenplan und Prüfungsergebnisse.",
      "rg.comp.intro": "Erstellen Sie ein Firmen-Konto für Ihren Unternehmens-Dashboard — Mitarbeitende, Schulungen und Zertifikate zentral verwalten.",
      "rg.f_first": "Vorname",
      "rg.f_first_ph": "Max",
      "rg.f_last": "Nachname",
      "rg.f_last_ph": "Mustermann",
      "rg.f_email": "E-Mail-Adresse",
      "rg.f_email_ph": "ihre@adresse.de",
      "rg.f_company": "Firmenname",
      "rg.f_company_ph": "Ihre Firma GmbH",
      "rg.f_contact": "Ansprechpartner / -in",
      "rg.f_contact_ph": "Maria Mustermann",
      "rg.f_email_comp": "Geschäfts-E-Mail",
      "rg.f_email_comp_ph": "kontakt@firma.de",
      "rg.f_phone": "Telefon (optional)",
      "rg.f_pw": "Passwort",
      "rg.f_pw_ph": "mindestens 8 Zeichen",
      "rg.f_pw2": "Passwort bestätigen",
      "rg.f_pw_show": "Passwort anzeigen",
      "rg.forgot_lead": "Passwort vergessen?",
      "rg.forgot_link": "Reset-Link anfordern",
      "rg.f_agb_html": "Ich stimme den <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">AGB</a> und der <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Datenschutzerklärung</a> zu.",
      "rg.f_agb_comp_html": "Wir akzeptieren die <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">AGB</a>, die <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Datenschutzerklärung</a> und die <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Auftragsverarbeitungsvereinbarung</a>.",
      "rg.f_submit_part": "Teilnehmer-Konto erstellen",
      "rg.f_submit_comp": "Firmen-Konto erstellen",
      "rg.divider": "oder",
      "rg.login_html": "Schon registriert? <a href=\"login.php\">Zum Login</a>.",
      "rg.login_comp_html": "Schon registriert? <a href=\"login.php\">Zum Login</a> oder <a href=\"kontakt.html\">individuelle Inhouse-Schulung anfragen</a>.",
      "rg.trust_ssl": "SSL-verschlüsselt",
      "rg.trust_dsgvo": "DSGVO-konform",
      "rg.trust_data": "Daten in Deutschland",
      "rg.demo_alert": "Registrierungs-Backend ist noch nicht angeschlossen.",
      "rg.pw_mismatch": "Passwörter stimmen nicht überein.",
      "lg.h.tag": "Geschützter Bereich · DSGVO-konform",
      "lg.h.eye": "Kunden Login",
      "lg.h.h1_html": "Willkommen zurück — <span class=\"acc\">in Ihrem geschützten Bereich.</span>",
      "lg.h.lead": "Melden Sie sich mit Ihren Zugangsdaten an. Wir bieten getrennte Zugänge für Teilnehmende und Unternehmen — wählen Sie unten den passenden Bereich.",
      "lg.tabs_label": "Login-Auswahl",
      "lg.tab_part": "Teilnehmende",
      "lg.tab_comp": "Unternehmen",
      "lg.part.intro": "Zugang zu Lernmaterialien, Stundenplan, Prüfungsergebnissen und persönlichem Lernfortschritt.",
      "lg.comp.intro": "Zugang zum Unternehmens-Dashboard: Mitarbeitende verwalten, Schulungen buchen, Zertifikate abrufen.",
      "lg.f_email": "E-Mail-Adresse",
      "lg.f_email_ph": "ihre@adresse.de",
      "lg.f_email_comp": "Geschäfts-E-Mail",
      "lg.f_email_comp_ph": "kontakt@firma.de",
      "lg.f_pw": "Passwort",
      "lg.f_pw_show": "Passwort anzeigen",
      "lg.f_remember": "Angemeldet bleiben",
      "lg.f_forgot": "Passwort vergessen?",
      "lg.f_submit_part": "Als Teilnehmender anmelden",
      "lg.f_submit_comp": "Als Unternehmen anmelden",
      "lg.divider": "oder",
      "lg.register_html": "Noch kein Konto? <a href=\"register.php\">Konto erstellen</a> oder <a href=\"kontakt.html\">Beratung anfragen</a>.",
      "lg.register_comp_html": "Noch kein Firmen­zugang? <a href=\"register.php\">Konto erstellen</a> oder <a href=\"kontakt.html\">Inhouse-Schulung anfragen</a>.",
      "lg.trust_ssl": "SSL-verschlüsselt",
      "lg.trust_dsgvo": "DSGVO-konform",
      "lg.trust_data": "Daten in Deutschland",
      "lg.demo_alert": "Login-Backend ist noch nicht angeschlossen.",
      "nav.login": "Kunden Login",
      "mega.verf.l3b": "Zerstörungsfreie Prüfung",
      "mega.ang.h1": "Zielgruppen",
      "mega.ang.l3a": "Format & Leistungen",
      "mega.verf.h1": "Verfahren & Prüfung",
      "mega.ang.s3a": "Vollzeit · Teilzeit · Inkludiert",
      "mega.ang.l2c": "Metallaktivgas (MAG)",
      "mega.ang.s1b": "Weiterbildung & Inhouse",
      "mega.ang.l1b": "Für Unternehmen",
      "mega.verf.l2a": "Schweißpositionen",
      "mega.ang.l1a": "Für Arbeitssuchende",
      "mega.verf.l2b": "Werkstoffe",
      "mega.verf.s2b": "Stahl · Edelstahl · Aluminium · Kupfer",
      "mega.verf.s1e": "Standortbestimmung",
      "mega.verf.l1b": "Metallaktivgas (MAG)",
      "mega.ang.l2d": "Wolframinertgas (WIG)",
      "mega.ang.h2": "Programme im Detail",
      "mega.verf.l1a": "Lichtbogenhand (E-Hand)",
      "mega.ang.s1a": "Qualifizierung mit Förderung",
      "mega.verf.s3a": "PSA nach DGUV",
      "mega.verf.l1e": "Kompetenz-Einschätzung",
      "mega.ang.l3c": "Kostenfreie Beratung",
      "mega.verf.l3a": "Persönliche Schutzausrüstung",
      "mega.verf.h3": "Qualität & Sicherheit",
      "mega.ang.l2e": "TÜV-Prüfungsvorbereitung",
      "mega.ang.l2f": "Berufsbezogene Sprachförderung",
      "mega.ang.l2a": "Grundlagen Schweißtechnik",
      "mega.ang.s3c": "Antwort in 1–2 Werktagen",
      "mega.verf.l2c": "Schutzgase",
      "mega.ang.l1c": "Wer profitiert?",
      "mega.ang.h3": "Praktisches",
      "mega.verf.s1d": "Anerkannter Nachweis",
      "mega.verf.l1d": "Schweißprüfung TÜV",
      "mega.ang.l2b": "Lichtbogenhand (E-Hand)",
      "mega.ang.s1c": "6 typische Lebenslagen",
      "mega.ang.s3b": "Was Sie mitbringen sollten",
      "mega.ang.l3b": "Voraussetzungen",
      "mega.verf.l1c": "Wolframinertgas (WIG)",
      "mega.verf.h2": "Technische Grundlagen",
      "skip": "Zum Inhalt springen",
      "util.bar_label": "Servicezeile",
      "util.loc": "Köln · Nordrhein-Westfalen",
      "util.hours": "Mo. – Fr. · 08:00 – 17:00 Uhr",
      "util.lang_label": "Sprache auswählen",
      "nav.main_label": "Hauptnavigation",
      "nav.menu_open": "Menü öffnen",
      "nav.menu_close": "Menü schließen",
      "nav.edu": "Bildungsangebote",
      "nav.edu_job": "Für Arbeitssuchende",
      "nav.edu_job_sub": "Qualifizierung mit Förderung",
      "nav.edu_comp": "Für Unternehmen",
      "nav.edu_comp_sub": "Weiterbildung & Inhouse",
      "nav.proc": "Schweißverfahren",
      "nav.proc_sub": "E-Hand · MAG · WIG",
      "nav.process": "Ablauf",
      "nav.fund": "Förderung",
      "nav.about": "Über uns",
      "nav.faq": "FAQ",
      "nav.cta": "Beratung anfragen",
      "brand.name": "BildungsCenter Cologne",
      "brand.sub": "UG (haftungsbeschränkt)",
      "brand.aria": "BC BildungsCenter Cologne – Startseite",
      "hero.eye": "Bildungszentrum · est. 2026 · Köln",
      "hero.h1_html": "Qualifizierung in der Schweißtechnik — praxisnah, modular, <span class=\"acc\">zertifiziert.</span>",
      "hero.lead_html": "Das BC BildungsCenter Cologne bildet erwachsene Teilnehmende gezielt für den Arbeitsmarkt aus — mit modularen Schweißkursen, berufsbezogener Sprachförderung und anerkannter <strong>Schweißprüfung mit TÜV-Abnahme</strong>. Förderung über Agentur für Arbeit und Jobcenter möglich.",
      "hero.cta1": "Kostenfreie Beratung",
      "hero.cta2": "Bildungsangebote ansehen",
      "hero.facts_label": "Eckdaten",
      "hero.f1_k": "Prüfung",
      "hero.f1_v": "Schweißprüfung mit TÜV-Abnahme",
      "hero.f2_k": "Förderung",
      "hero.f2_v": "Bildungsgutschein & AVGS",
      "hero.f3_k": "Verfahren",
      "hero.f4_k": "Sprachen",
      "hero.visual_alt": "Schweißnaht mit Lichtbogen und Funken zwischen zwei Stahlplatten",
      "hero.cap_seam_html": "<b>Stumpfnaht</b> · Metallaktivgasschweißen",
      "hero.cap_loc_html": "BC&nbsp;·&nbsp;Köln",
      "trust.bar_label": "Förderpartner und Zertifizierungen",
      "trust.label": "Förderung & Anerkennung",
      "trust.tuv": "TÜV-Abnahme",
      "trust.azav": "AZAV-konform",
      "trust.voucher": "Bildungsgutschein",
      "trust.jobcenter": "Agentur für Arbeit / Jobcenter",
      "ang.eye": "Bildungsangebote",
      "ang.h2_html": "Für Arbeitssuchende.<br/>Für Unternehmen.",
      "ang.lead": "Wir entwickeln unsere Qualifizierungen entlang konkreter Lebenslagen und betrieblicher Anforderungen — praxisnah, anschlussfähig und mit echtem Bezug zum Arbeitsmarkt.",
      "ang.meta": "Zwei Wege · ein Ziel",
      "ang.c1.num": "01 · Privatpersonen",
      "ang.c1.title": "Für Arbeitssuchende",
      "ang.c1.sub": "Neue berufliche Perspektive durch Schweißtechnik.",
      "ang.c1.p": "Wir qualifizieren Sie modular und praxisorientiert für den Einstieg oder Wiedereinstieg in den Arbeitsmarkt — fachlich, sprachlich und persönlich begleitet.",
      "ang.c1.pill1": "Förderfähig",
      "ang.c1.pill2": "Modular aufgebaut",
      "ang.c1.pill3": "Mit Sprachförderung",
      "ang.c1.li1": "Modulare Qualifizierung in der Schweißtechnik",
      "ang.c1.li2": "Berufsbezogene Sprachförderung in der Schweißtechnik",
      "ang.c1.li3": "Individuelle Lernbegleitung & Praxisorientierung",
      "ang.c1.li4": "Förderung über Agentur für Arbeit oder Jobcenter",
      "ang.c1.cta": "Jetzt beraten lassen",
      "ang.c1.more": "Programme im Detail",
      "ang.c2.num": "02 · Betriebe",
      "ang.c2.title": "Für Unternehmen",
      "ang.c2.sub": "Fachkräfte qualifizieren, Kompetenzen sichern.",
      "ang.c2.p": "Wir unterstützen Ihren Betrieb mit gezielter schweißtechnischer Weiterbildung Ihrer Mitarbeitenden — inklusive Prüfung und Kompetenz-Einschätzung.",
      "ang.c2.pill1": "TÜV-Prüfung",
      "ang.c2.pill2": "Inhouse möglich",
      "ang.c2.pill3": "Assessment inklusive",
      "ang.c2.li1": "Schweißtechnische Weiterbildung für Mitarbeitende",
      "ang.c2.li2": "Schweißprüfung mit TÜV-Abnahme",
      "ang.c2.li3": "Fachkundige Einschätzung schweißtechnischer Kompetenzen",
      "ang.c2.li4": "Individuelle Inhouse-Lösungen auf Anfrage",
      "ang.c2.cta": "Angebot anfragen",
      "ang.c2.more": "Service & Förderung",
      "ang.note_html": "<strong>Sie sind sich nicht sicher, welcher Weg zu Ihnen passt?</strong> Wir beraten Sie kostenfrei und unverbindlich — auf Deutsch und in sechs weiteren Sprachen.",
      "ang.note_cta": "Kostenfreie Beratung",
      "verf.eye": "Leistungsspektrum",
      "verf.h2": "Schweißverfahren, die im Arbeitsmarkt gefragt sind",
      "verf.lead": "Unsere Inhalte verbinden fachtheoretische Grundlagen, praktische Übungen und arbeitsrelevante Kompetenzen — fundiert, anschlussfähig und prüfungsorientiert.",
      "verf.s1.title": "Lichtbogenhandschweißen",
      "verf.s1.p": "Klassisches Verfahren mit umhüllten Stabelektroden — flexibel und vielseitig einsetzbar.",
      "verf.s2.title": "Metallaktivgasschweißen (MAG)",
      "verf.s2.p": "Wirtschaftliches Verfahren für unlegierte und niedriglegierte Stähle in der Industrie.",
      "verf.s3.title": "Wolframinertgasschweißen (WIG)",
      "verf.s3.p": "Hochwertige Nähte für anspruchsvolle Werkstoffe wie Edelstahl und Aluminium.",
      "verf.s4.label": "Sprachförderung · DaZ",
      "verf.s4.title": "Berufsbezogene Sprachförderung",
      "verf.s4.p": "Fachsprache der Schweißtechnik — verständlich, anwendbar und im Arbeitsalltag erprobt.",
      "verf.s5.label": "Prüfung · TÜV",
      "verf.s5.title": "Schweißprüfung mit TÜV-Abnahme",
      "verf.s5.p": "Anerkannter Qualifikationsnachweis — ein klares Plus auf dem Arbeitsmarkt.",
      "verf.s6.label": "Assessment",
      "verf.s6.title": "Kompetenz-Einschätzung",
      "verf.s6.p": "Fachkundige Standortbestimmung Ihrer schweißtechnischen Fähigkeiten und Entwicklungsfelder.",
      "verf.more": "Mehr erfahren",
      "abl.eye": "So läuft es ab",
      "abl.h2": "In vier Schritten zur anerkannten Qualifikation",
      "abl.lead": "Von der ersten Beratung bis zur erfolgreichen Prüfung — wir begleiten Sie verlässlich durch jeden Abschnitt Ihrer Qualifizierung.",
      "abl.s1.h": "Beratung",
      "abl.s1.p": "Persönliches Gespräch, Standortbestimmung und Klärung der Förderung.",
      "abl.s2.h": "Qualifizierung",
      "abl.s2.p": "Modulare Schweißtechnik mit Theorie, Praxis und berufsbezogener Sprachförderung.",
      "abl.s3.h": "Prüfung",
      "abl.s3.p": "Schweißprüfung mit TÜV-Abnahme — Ihr anerkannter Qualifikationsnachweis.",
      "abl.s4.h": "Übergang",
      "abl.s4.p": "Gezielte Begleitung auf dem Weg in Beschäftigung oder Spezialisierung.",
      "fund.eye": "Service & Förderung",
      "fund.h3": "Ihre Weiterbildung wird gefördert.",
      "fund.p_html": "Wir prüfen mit Ihnen, welche Förderform für Sie passt — z. B. <strong>Bildungsgutschein</strong> oder <strong>AVGS</strong> der Agentur für Arbeit oder des Jobcenters. Sie zahlen in vielen Fällen <strong>keinen Eigenanteil</strong>.",
      "fund.p1": "Bildungsgutschein",
      "fund.p2": "AVGS",
      "fund.p3": "Agentur für Arbeit",
      "fund.p4": "Jobcenter",
      "fund.p5": "AZAV-konform",
      "fund.cta": "Förderung prüfen lassen",
      "ueb.visual_alt": "Symbolische Darstellung: Bildungszentrum Köln",
      "ueb.s1_l": "Gründungsjahr",
      "ueb.s2_l": "Verfahren",
      "ueb.s3_l": "Sprachen",
      "ueb.eye": "Über uns",
      "ueb.h2": "Verwurzelt in Köln. Ausgerichtet am Arbeitsmarkt.",
      "ueb.p1_html": "Die <strong>BC BildungsCenter Cologne UG (haftungsbeschränkt)</strong> wurde im Jahr 2026 gegründet — getragen von der Überzeugung, dass berufliche Bildung Perspektiven eröffnet, individuelle Fähigkeiten stärkt und die Grundlage für eine nachhaltige berufliche Zukunft schafft.",
      "ueb.p2_html": "Wir richten unsere Qualifizierungen konsequent an den Anforderungen des Arbeitsmarktes sowie an aktuellen fachlichen und technologischen Entwicklungen aus. Ein besonderer Schwerpunkt liegt auf gewerblich-technischen Berufsfeldern, insbesondere der <strong>Schweißtechnik</strong>.",
      "ueb.li1_html": "<strong>Zertifizierte Qualität.</strong> Wir folgen klaren, anerkannten Standards der Bildungsarbeit.",
      "ueb.li2_html": "<strong>Praxisnähe.</strong> Lernen in realitätsnahen Anwendungssituationen — nicht aus dem Lehrbuch.",
      "ueb.li3_html": "<strong>Individuelle Förderung.</strong> Fachlich, sprachlich und persönlich — angepasst an Ihr Tempo.",
      "ueb.li4_html": "<strong>Vernetzung.</strong> Kompetenz durch starke Partner aus Wirtschaft und Bildung.",
      "ueb.cta1": "Kontakt aufnehmen",
      "ueb.cta2": "Unsere Verfahren",
      "faq.eye": "Häufige Fragen",
      "faq.h2": "Antworten auf Ihre wichtigsten Fragen",
      "faq.lead": "Sie finden Ihre Antwort nicht? Wir beantworten Ihre Fragen gerne persönlich.",
      "faq.q1": "Wer kann an einer Qualifizierung teilnehmen?",
      "faq.a1": "Unsere Angebote richten sich an erwachsene Teilnehmende — insbesondere an Arbeitssuchende, die eine berufliche Neuorientierung im gewerblich-technischen Bereich anstreben, sowie an Unternehmen, die ihre Mitarbeitenden qualifizieren möchten.",
      "faq.q2": "Werden die Kosten der Qualifizierung gefördert?",
      "faq.a2_html": "Eine Förderung über die <strong>Agentur für Arbeit</strong> oder das <strong>Jobcenter</strong> ist möglich — etwa über Bildungsgutschein oder AVGS. Wir prüfen gemeinsam mit Ihnen, welche Form der Unterstützung in Frage kommt. In vielen Fällen entstehen für Sie keine Eigenkosten.",
      "faq.q3": "In welchen Sprachen erhalte ich Beratung?",
      "faq.a3_html": "Die Qualifizierung findet auf Deutsch statt und wird durch eine berufsbezogene Sprachförderung im Themenfeld Schweißtechnik begleitet. Beratung und Informationen stellen wir zusätzlich in <strong>Türkisch, Russisch, Englisch, Arabisch, Französisch und Spanisch</strong> bereit.",
      "faq.q4": "Erhalte ich am Ende einen anerkannten Nachweis?",
      "faq.a4_html": "Ja. Den Abschluss bildet — je nach Modul und Verfahren — die <strong>Schweißprüfung mit TÜV-Abnahme</strong>, ein im Arbeitsmarkt anerkannter Qualifikationsnachweis.",
      "faq.q5": "Bieten Sie auch Inhouse-Lösungen für Unternehmen?",
      "faq.a5": "Ja, auf Anfrage konzipieren wir maßgeschneiderte Schulungs- und Prüfprogramme für Ihren Betrieb — inklusive Kompetenz-Einschätzung Ihrer Mitarbeitenden.",
      "kon.eye": "Kontakt",
      "kon.h2": "Wir freuen uns auf Ihre Anfrage",
      "kon.lead": "Schreiben Sie uns persönlich, kurz und unverbindlich — wir melden uns innerhalb von 1–2 Werktagen zurück.",
      "kon.info_eye": "So erreichen Sie uns",
      "kon.info_sub": "UG (haftungsbeschränkt) · Köln, Nordrhein-Westfalen",
      "kon.l_loc": "Standort",
      "kon.l_loc_v": "Köln · Nordrhein-Westfalen",
      "kon.l_mail": "E-Mail",
      "kon.l_phone": "Telefon",
      "kon.l_hours": "Sprechzeiten",
      "kon.l_hours_v": "Mo. – Fr. · 08:00 – 17:00 Uhr",
      "kon.f_name": "Vor- und Nachname",
      "kon.f_name_ph": "Max Mustermann",
      "kon.f_mail": "E-Mail",
      "kon.f_email_ph": "ihre@adresse.de",
      "kon.f_phone": "Telefon",
      "kon.f_phone_ph": "+49 …",
      "kon.f_topic": "Ich interessiere mich für",
      "kon.f_o1": "Qualifizierung Schweißtechnik",
      "kon.f_o2": "Berufsbezogene Sprachförderung",
      "kon.f_o3": "Schweißprüfung mit TÜV-Abnahme",
      "kon.f_o4": "Weiterbildung für Mitarbeitende",
      "kon.f_o5": "Förderung / Bildungsgutschein",
      "kon.f_o6": "Allgemeine Anfrage",
      "kon.f_msg": "Ihre Nachricht",
      "kon.f_msg_ph": "Erzählen Sie uns kurz, worum es geht …",
      "kon.f_check_html": "Ich habe die Hinweise zum <a href=\"#\" style=\"text-decoration:underline\">Datenschutz</a> gelesen und stimme der Verarbeitung meiner Daten zur Bearbeitung meiner Anfrage zu.",
      "kon.f_submit": "Anfrage senden",
      "kon.f_reply": "Wir antworten innerhalb von 1–2 Werktagen.",
      "foot.desc": "Praxisnahe Qualifizierung in der Schweißtechnik — verwurzelt in Köln, ausgerichtet am Arbeitsmarkt.",
      "foot.langs_label": "Verfügbare Sprachen",
      "foot.h_edu": "Bildung",
      "foot.l_off": "Bildungsangebote",
      "foot.l_proc": "Schweißverfahren",
      "foot.l_process": "Ablauf",
      "foot.l_fund": "Service & Förderung",
      "foot.h_comp": "Unternehmen",
      "foot.l_about": "Über uns",
      "foot.l_faq": "Häufige Fragen",
      "foot.l_contact": "Kontakt",
      "foot.l_career": "Karriere — bald",
      "foot.h_contact": "Kontakt",
      "foot.l_loc": "Köln · NRW",
      "foot.l_hours": "Mo. – Fr. · 08 – 17 Uhr",
      "foot.copy": "Alle Rechte vorbehalten.",
      "foot.legal_label": "Rechtliche Hinweise",
      "foot.l_imp": "Impressum",
      "foot.l_pri": "Datenschutz",
      "foot.l_agb": "AGB",
      "foot.l_cook": "Cookies"
    },
    en: {
      "rg.feat1_t": "Fast activation",
      "rg.feat1_p": "Your details are reviewed and your access is activated within 1–2 business days.",
      "rg.feat2_t": "GDPR-compliant & SSL-encrypted",
      "rg.feat2_p": "Your data is processed exclusively on servers in Germany.",
      "rg.feat3_t": "Personal support",
      "rg.feat3_p": "For any questions reach us Mon – Fri from 08:00 to 17:00 directly at the training center.",
      "rg.feat4_t": "Free & without obligation",
      "rg.feat4_p": "Creating the account itself is free — no hidden fees or contracts.",
      "rg.h.tag": "Create account · GDPR-compliant",
      "rg.h.eye": "Registration",
      "rg.h.h1_html": "Create an account — <span class=\"acc\">ready to start in just a few steps.</span>",
      "rg.h.lead": "Choose whether to register as a participant or as a company. After signup we review your details and activate your access within 1–2 business days.",
      "rg.tabs_label": "Registration selection",
      "rg.tab_part": "Participants",
      "rg.tab_comp": "Companies",
      "rg.part.intro": "Create your personal participant account — for learning materials, schedule and exam results.",
      "rg.comp.intro": "Create a company account for your business dashboard — manage employees, training and certificates centrally.",
      "rg.f_first": "First name",
      "rg.f_first_ph": "Max",
      "rg.f_last": "Last name",
      "rg.f_last_ph": "Mustermann",
      "rg.f_email": "Email address",
      "rg.f_email_ph": "your@address.com",
      "rg.f_company": "Company name",
      "rg.f_company_ph": "Your Company Ltd.",
      "rg.f_contact": "Contact person",
      "rg.f_contact_ph": "Maria Mustermann",
      "rg.f_email_comp": "Business email",
      "rg.f_email_comp_ph": "contact@company.com",
      "rg.f_phone": "Phone (optional)",
      "rg.f_pw": "Password",
      "rg.f_pw_ph": "at least 8 characters",
      "rg.f_pw2": "Confirm password",
      "rg.f_pw_show": "Show password",
      "rg.forgot_lead": "Forgot password?",
      "rg.forgot_link": "Request reset link",
      "rg.f_agb_html": "I agree to the <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Terms</a> and the <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Privacy Policy</a>.",
      "rg.f_agb_comp_html": "We accept the <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Terms</a>, the <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Privacy Policy</a> and the <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Data Processing Agreement</a>.",
      "rg.f_submit_part": "Create participant account",
      "rg.f_submit_comp": "Create company account",
      "rg.divider": "or",
      "rg.login_html": "Already registered? <a href=\"login.php\">Go to login</a>.",
      "rg.login_comp_html": "Already registered? <a href=\"login.php\">Go to login</a> or <a href=\"kontakt.html\">request a custom in-house training</a>.",
      "rg.trust_ssl": "SSL-encrypted",
      "rg.trust_dsgvo": "GDPR-compliant",
      "rg.trust_data": "Data in Germany",
      "rg.demo_alert": "Registration backend is not yet connected.",
      "rg.pw_mismatch": "Passwords do not match.",
      "lg.h.tag": "Protected area · GDPR-compliant",
      "lg.h.eye": "Customer Login",
      "lg.h.h1_html": "Welcome back — <span class=\"acc\">to your protected area.</span>",
      "lg.h.lead": "Sign in with your credentials. We offer separate access for participants and companies — choose the right area below.",
      "lg.tabs_label": "Login selection",
      "lg.tab_part": "Participants",
      "lg.tab_comp": "Companies",
      "lg.part.intro": "Access to learning materials, schedule, exam results and personal learning progress.",
      "lg.comp.intro": "Access to the company dashboard: manage employees, book training, retrieve certificates.",
      "lg.f_email": "Email address",
      "lg.f_email_ph": "your@address.com",
      "lg.f_email_comp": "Business email",
      "lg.f_email_comp_ph": "contact@company.com",
      "lg.f_pw": "Password",
      "lg.f_pw_show": "Show password",
      "lg.f_remember": "Stay signed in",
      "lg.f_forgot": "Forgot password?",
      "lg.f_submit_part": "Sign in as participant",
      "lg.f_submit_comp": "Sign in as company",
      "lg.divider": "or",
      "lg.register_html": "No account yet? <a href=\"register.php\">Create account</a> or <a href=\"kontakt.html\">request consultation</a>.",
      "lg.register_comp_html": "No company access yet? <a href=\"register.php\">Create account</a> or <a href=\"kontakt.html\">request in-house training</a>.",
      "lg.trust_ssl": "SSL-encrypted",
      "lg.trust_dsgvo": "GDPR-compliant",
      "lg.trust_data": "Data in Germany",
      "lg.demo_alert": "Login backend is not yet connected.",
      "nav.login": "Customer Login",
      "mega.verf.l3b": "Non-destructive testing",
      "mega.ang.h1": "Target groups",
      "mega.ang.l3a": "Format & Services",
      "mega.verf.h1": "Processes & Exam",
      "mega.ang.s3a": "Full-time · Part-time · Included",
      "mega.ang.l2c": "Metal active gas (MAG)",
      "mega.ang.s1b": "Continuing education & in-house",
      "mega.ang.l1b": "For companies",
      "mega.verf.l2a": "Welding positions",
      "mega.ang.l1a": "For job seekers",
      "mega.verf.l2b": "Materials",
      "mega.verf.s2b": "Steel · Stainless · Aluminium · Copper",
      "mega.verf.s1e": "Skill evaluation",
      "mega.verf.l1b": "Metal active gas (MAG)",
      "mega.ang.l2d": "Tungsten inert gas (TIG)",
      "mega.ang.h2": "Programmes in detail",
      "mega.verf.l1a": "Manual metal arc (MMA)",
      "mega.ang.s1a": "Qualification with funding",
      "mega.verf.s3a": "PPE per DGUV",
      "mega.verf.l1e": "Competence assessment",
      "mega.ang.l3c": "Free consultation",
      "mega.verf.l3a": "Personal protective equipment",
      "mega.verf.h3": "Quality & Safety",
      "mega.ang.l2e": "TÜV exam preparation",
      "mega.ang.l2f": "Vocational language support",
      "mega.ang.l2a": "Welding fundamentals",
      "mega.ang.s3c": "Reply in 1–2 working days",
      "mega.verf.l2c": "Shielding gases",
      "mega.ang.l1c": "Who benefits?",
      "mega.ang.h3": "Practical",
      "mega.verf.s1d": "Recognised qualification",
      "mega.verf.l1d": "TÜV welding exam",
      "mega.ang.l2b": "Manual metal arc (MMA)",
      "mega.ang.s1c": "6 typical situations",
      "mega.ang.s3b": "What you should bring",
      "mega.ang.l3b": "Requirements",
      "mega.verf.l1c": "Tungsten inert gas (TIG)",
      "mega.verf.h2": "Technical fundamentals",
      "skip": "Skip to content",
      "util.bar_label": "Service bar",
      "util.loc": "Cologne · North Rhine-Westphalia",
      "util.hours": "Mon. – Fri. · 8:00 a.m. – 5:00 p.m.",
      "util.lang_label": "Select language",
      "nav.main_label": "Main navigation",
      "nav.menu_open": "Open menu",
      "nav.menu_close": "Close menu",
      "nav.edu": "Programmes",
      "nav.edu_job": "For job seekers",
      "nav.edu_job_sub": "Qualification with funding",
      "nav.edu_comp": "For companies",
      "nav.edu_comp_sub": "Continuing education & in-house",
      "nav.proc": "Welding processes",
      "nav.proc_sub": "MMA · MAG · TIG",
      "nav.process": "How it works",
      "nav.fund": "Funding",
      "nav.about": "About us",
      "nav.faq": "FAQ",
      "nav.cta": "Request consultation",
      "brand.name": "BildungsCenter Cologne",
      "brand.sub": "UG (limited liability)",
      "brand.aria": "BC BildungsCenter Cologne – Home",
      "hero.eye": "Vocational training centre · est. 2026 · Cologne",
      "hero.h1_html": "Welding qualifications — hands-on, modular, <span class=\"acc\">certified.</span>",
      "hero.lead_html": "BC BildungsCenter Cologne prepares adult learners for the labour market — with modular welding courses, vocational language support and the recognised <strong>welding examination with TÜV certification</strong>. Funding via the German Employment Agency and Jobcenter possible.",
      "hero.cta1": "Free consultation",
      "hero.cta2": "View programmes",
      "hero.facts_label": "Key facts",
      "hero.f1_k": "Examination",
      "hero.f1_v": "Welding exam with TÜV certification",
      "hero.f2_k": "Funding",
      "hero.f2_v": "Bildungsgutschein & AVGS",
      "hero.f3_k": "Processes",
      "hero.f4_k": "Languages",
      "hero.visual_alt": "Welding seam with arc and sparks between two steel plates",
      "hero.cap_seam_html": "<b>Butt weld</b> · Metal active gas welding",
      "hero.cap_loc_html": "BC&nbsp;·&nbsp;Cologne",
      "trust.bar_label": "Funding partners and certifications",
      "trust.label": "Funding & Recognition",
      "trust.tuv": "TÜV-certified",
      "trust.azav": "AZAV-compliant",
      "trust.voucher": "Bildungsgutschein",
      "trust.jobcenter": "Employment Agency / Jobcenter",
      "ang.eye": "Programmes",
      "ang.h2_html": "For job seekers.<br/>For companies.",
      "ang.lead": "We design our qualifications around real-life situations and operational requirements — practical, transferable and with a clear connection to the labour market.",
      "ang.meta": "Two paths · one goal",
      "ang.c1.num": "01 · Private individuals",
      "ang.c1.title": "For job seekers",
      "ang.c1.sub": "A new career perspective through welding.",
      "ang.c1.p": "We qualify you in a modular, practice-oriented way for entering or returning to the labour market — with technical, linguistic and personal support.",
      "ang.c1.pill1": "Eligible for funding",
      "ang.c1.pill2": "Modular structure",
      "ang.c1.pill3": "With language support",
      "ang.c1.li1": "Modular welding qualification",
      "ang.c1.li2": "Vocational language support in welding technology",
      "ang.c1.li3": "Individual learning support & practical focus",
      "ang.c1.li4": "Funding via Employment Agency or Jobcenter",
      "ang.c1.cta": "Get a consultation",
      "ang.c1.more": "Programmes in detail",
      "ang.c2.num": "02 · Businesses",
      "ang.c2.title": "For companies",
      "ang.c2.sub": "Qualify skilled workers, secure expertise.",
      "ang.c2.p": "We support your company with targeted welding training for your staff — including examination and competence assessment.",
      "ang.c2.pill1": "TÜV examination",
      "ang.c2.pill2": "In-house available",
      "ang.c2.pill3": "Assessment included",
      "ang.c2.li1": "Welding training for employees",
      "ang.c2.li2": "Welding exam with TÜV certification",
      "ang.c2.li3": "Expert assessment of welding competences",
      "ang.c2.li4": "Tailored in-house solutions on request",
      "ang.c2.cta": "Request a quote",
      "ang.c2.more": "Service & Funding",
      "ang.note_html": "<strong>Not sure which path is right for you?</strong> We offer free, no-obligation advice — in German and six other languages.",
      "ang.note_cta": "Free consultation",
      "verf.eye": "Service portfolio",
      "verf.h2": "Welding processes that the labour market needs",
      "verf.lead": "Our content combines theoretical foundations, practical exercises and job-relevant competences — well-founded, transferable and exam-focused.",
      "verf.s1.title": "Manual metal arc welding (MMA)",
      "verf.s1.p": "Classic process with coated stick electrodes — flexible and versatile in use.",
      "verf.s2.title": "Metal active gas welding (MAG)",
      "verf.s2.p": "Economical process for unalloyed and low-alloy steels in industrial use.",
      "verf.s3.title": "Tungsten inert gas welding (TIG)",
      "verf.s3.p": "High-quality seams for demanding materials such as stainless steel and aluminium.",
      "verf.s4.label": "Language support · German as a Second Language",
      "verf.s4.title": "Vocational language support",
      "verf.s4.p": "Technical language of welding — understandable, applicable and tested in everyday work.",
      "verf.s5.label": "Examination · TÜV",
      "verf.s5.title": "Welding exam with TÜV certification",
      "verf.s5.p": "Recognised qualification — a clear advantage on the labour market.",
      "verf.s6.label": "Assessment",
      "verf.s6.title": "Competence assessment",
      "verf.s6.p": "Expert evaluation of your welding abilities and areas for development.",
      "verf.more": "Learn more",
      "abl.eye": "How it works",
      "abl.h2": "Four steps to a recognised qualification",
      "abl.lead": "From the first consultation to the successful exam — we support you reliably through every stage of your qualification.",
      "abl.s1.h": "Consultation",
      "abl.s1.p": "Personal conversation, situation analysis and clarification of funding.",
      "abl.s2.h": "Qualification",
      "abl.s2.p": "Modular welding training with theory, practice and vocational language support.",
      "abl.s3.h": "Examination",
      "abl.s3.p": "Welding exam with TÜV certification — your recognised qualification proof.",
      "abl.s4.h": "Transition",
      "abl.s4.p": "Targeted support on your way into employment or specialisation.",
      "fund.eye": "Service & Funding",
      "fund.h3": "Your training is funded.",
      "fund.p_html": "We check together with you which form of funding fits — e.g. <strong>Bildungsgutschein</strong> or <strong>AVGS</strong> from the Employment Agency or Jobcenter. In many cases you pay <strong>no contribution</strong> yourself.",
      "fund.p1": "Bildungsgutschein",
      "fund.p2": "AVGS",
      "fund.p3": "Employment Agency",
      "fund.p4": "Jobcenter",
      "fund.p5": "AZAV-compliant",
      "fund.cta": "Check funding eligibility",
      "ueb.visual_alt": "Symbolic illustration: training centre Cologne",
      "ueb.s1_l": "Founded",
      "ueb.s2_l": "Processes",
      "ueb.s3_l": "Languages",
      "ueb.eye": "About us",
      "ueb.h2": "Rooted in Cologne. Aligned with the labour market.",
      "ueb.p1_html": "The <strong>BC BildungsCenter Cologne UG (limited liability)</strong> was founded in 2026 — driven by the conviction that vocational education opens perspectives, strengthens individual abilities and creates the basis for a sustainable professional future.",
      "ueb.p2_html": "We consistently align our qualifications with the requirements of the labour market and current technical and technological developments. A special focus lies on industrial-technical occupations, particularly <strong>welding technology</strong>.",
      "ueb.li1_html": "<strong>Certified quality.</strong> We follow clear, recognised standards in vocational education.",
      "ueb.li2_html": "<strong>Practical focus.</strong> Learning in realistic application situations — not from textbooks.",
      "ueb.li3_html": "<strong>Individual support.</strong> Technical, linguistic and personal — adapted to your pace.",
      "ueb.li4_html": "<strong>Networking.</strong> Competence through strong partners in industry and education.",
      "ueb.cta1": "Contact us",
      "ueb.cta2": "Our processes",
      "faq.eye": "Frequently asked questions",
      "faq.h2": "Answers to your most important questions",
      "faq.lead": "Can't find your answer? We are happy to answer your questions personally.",
      "faq.q1": "Who can take part in a qualification?",
      "faq.a1": "Our programmes are aimed at adult learners — especially job seekers seeking a career change in industrial-technical fields, and companies wishing to qualify their employees.",
      "faq.q2": "Are the costs of the qualification funded?",
      "faq.a2_html": "Funding via the <strong>Employment Agency</strong> or the <strong>Jobcenter</strong> is possible — for example through Bildungsgutschein or AVGS. We check together with you which form of support applies. In many cases there are no costs for you.",
      "faq.q3": "In which languages is consultation available?",
      "faq.a3_html": "The qualification takes place in German and is accompanied by vocational language support in welding. Consultation and information are also available in <strong>Turkish, Russian, English, Arabic, French and Spanish</strong>.",
      "faq.q4": "Will I receive a recognised certificate?",
      "faq.a4_html": "Yes. Depending on module and process, the qualification ends with the <strong>welding exam with TÜV certification</strong>, a qualification recognised on the labour market.",
      "faq.q5": "Do you also offer in-house solutions for companies?",
      "faq.a5": "Yes, on request we design tailored training and examination programmes for your company — including competence assessment of your employees.",
      "kon.eye": "Contact",
      "kon.h2": "We look forward to your enquiry",
      "kon.lead": "Write to us personally, briefly and without obligation — we will respond within 1–2 working days.",
      "kon.info_eye": "How to reach us",
      "kon.info_sub": "UG (limited liability) · Cologne, North Rhine-Westphalia",
      "kon.l_loc": "Location",
      "kon.l_loc_v": "Cologne · North Rhine-Westphalia",
      "kon.l_mail": "Email",
      "kon.l_phone": "Phone",
      "kon.l_hours": "Office hours",
      "kon.l_hours_v": "Mon. – Fri. · 8:00 a.m. – 5:00 p.m.",
      "kon.f_name": "First and last name",
      "kon.f_name_ph": "John Doe",
      "kon.f_mail": "Email",
      "kon.f_email_ph": "your@address.com",
      "kon.f_phone": "Phone",
      "kon.f_phone_ph": "+49 …",
      "kon.f_topic": "I am interested in",
      "kon.f_o1": "Welding qualification",
      "kon.f_o2": "Vocational language support",
      "kon.f_o3": "Welding exam with TÜV certification",
      "kon.f_o4": "Training for employees",
      "kon.f_o5": "Funding / Bildungsgutschein",
      "kon.f_o6": "General enquiry",
      "kon.f_msg": "Your message",
      "kon.f_msg_ph": "Tell us briefly what your enquiry is about …",
      "kon.f_check_html": "I have read the <a href=\"#\" style=\"text-decoration:underline\">privacy notice</a> and consent to the processing of my data for handling my enquiry.",
      "kon.f_submit": "Send enquiry",
      "kon.f_reply": "We reply within 1–2 working days.",
      "foot.desc": "Practical qualification in welding technology — rooted in Cologne, aligned with the labour market.",
      "foot.langs_label": "Available languages",
      "foot.h_edu": "Education",
      "foot.l_off": "Programmes",
      "foot.l_proc": "Welding processes",
      "foot.l_process": "How it works",
      "foot.l_fund": "Service & Funding",
      "foot.h_comp": "Company",
      "foot.l_about": "About us",
      "foot.l_faq": "FAQ",
      "foot.l_contact": "Contact",
      "foot.l_career": "Careers — soon",
      "foot.h_contact": "Contact",
      "foot.l_loc": "Cologne · NRW",
      "foot.l_hours": "Mon. – Fri. · 8 a.m. – 5 p.m.",
      "foot.copy": "All rights reserved.",
      "foot.legal_label": "Legal notice",
      "foot.l_imp": "Imprint",
      "foot.l_pri": "Privacy",
      "foot.l_agb": "Terms",
      "foot.l_cook": "Cookies"
    },
    tr: {
      "rg.feat1_t": "Hızlı aktivasyon",
      "rg.feat1_p": "Bilgileriniz incelenir ve erişiminiz 1–2 iş günü içinde etkinleştirilir.",
      "rg.feat2_t": "KVKK uyumlu & SSL şifreli",
      "rg.feat2_p": "Verileriniz yalnızca Almanya'daki sunucularda işlenir.",
      "rg.feat3_t": "Kişisel rehberlik",
      "rg.feat3_p": "Sorularınız için Pzt – Cum 08:00 – 17:00 arası bizi doğrudan eğitim merkezinde bulabilirsiniz.",
      "rg.feat4_t": "Ücretsiz & yükümlülüksüz",
      "rg.feat4_p": "Hesap oluşturma kendisi ücretsizdir — gizli ücret veya sözleşme yok.",
      "rg.h.tag": "Hesap oluştur · KVKK uyumlu",
      "rg.h.eye": "Kayıt",
      "rg.h.h1_html": "Hesap oluştur — <span class=\"acc\">birkaç adımda hazır.</span>",
      "rg.h.lead": "Kendinizi katılımcı olarak mı yoksa şirket olarak mı kaydetmek istediğinizi seçin. Kayıttan sonra bilgilerinizi inceler ve erişiminizi 1–2 iş günü içinde aktifleştiririz.",
      "rg.tabs_label": "Kayıt seçimi",
      "rg.tab_part": "Katılımcılar",
      "rg.tab_comp": "Şirketler",
      "rg.part.intro": "Kişisel katılımcı hesabınızı oluşturun — eğitim materyalleri, ders programı ve sınav sonuçları için.",
      "rg.comp.intro": "Şirket panonuz için bir kurumsal hesap oluşturun — çalışanları, eğitimleri ve sertifikaları merkezi olarak yönetin.",
      "rg.f_first": "Ad",
      "rg.f_first_ph": "Max",
      "rg.f_last": "Soyad",
      "rg.f_last_ph": "Mustermann",
      "rg.f_email": "E-posta adresi",
      "rg.f_email_ph": "sizin@adresiniz.com",
      "rg.f_company": "Şirket adı",
      "rg.f_company_ph": "Şirketiniz GmbH",
      "rg.f_contact": "İletişim kişisi",
      "rg.f_contact_ph": "Maria Mustermann",
      "rg.f_email_comp": "Kurumsal e-posta",
      "rg.f_email_comp_ph": "iletisim@firma.com",
      "rg.f_phone": "Telefon (isteğe bağlı)",
      "rg.f_pw": "Şifre",
      "rg.f_pw_ph": "en az 8 karakter",
      "rg.f_pw2": "Şifreyi onayla",
      "rg.f_pw_show": "Şifreyi göster",
      "rg.forgot_lead": "Şifrenizi mi unuttunuz?",
      "rg.forgot_link": "Sıfırlama bağlantısı iste",
      "rg.f_agb_html": "<a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Şartları</a> ve <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Gizlilik Politikası'nı</a> kabul ediyorum.",
      "rg.f_agb_comp_html": "<a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Şartları</a>, <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Gizlilik Politikası'nı</a> ve <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Veri İşleme Sözleşmesi'ni</a> kabul ediyoruz.",
      "rg.f_submit_part": "Katılımcı hesabı oluştur",
      "rg.f_submit_comp": "Şirket hesabı oluştur",
      "rg.divider": "veya",
      "rg.login_html": "Zaten kayıtlı mısınız? <a href=\"login.php\">Girişe git</a>.",
      "rg.login_comp_html": "Zaten kayıtlı mısınız? <a href=\"login.php\">Girişe git</a> veya <a href=\"kontakt.html\">kuruma özel iç eğitim talep edin</a>.",
      "rg.trust_ssl": "SSL şifreli",
      "rg.trust_dsgvo": "KVKK uyumlu",
      "rg.trust_data": "Veriler Almanya'da",
      "rg.demo_alert": "Kayıt arka ucu henüz bağlı değil.",
      "rg.pw_mismatch": "Şifreler eşleşmiyor.",
      "lg.h.tag": "Korumalı alan · KVKK uyumlu",
      "lg.h.eye": "Müşteri Girişi",
      "lg.h.h1_html": "Tekrar hoş geldiniz — <span class=\"acc\">korumalı alanınıza.</span>",
      "lg.h.lead": "Erişim bilgilerinizle giriş yapın. Katılımcılar ve şirketler için ayrı erişimler sunuyoruz — aşağıdan uygun alanı seçin.",
      "lg.tabs_label": "Giriş seçimi",
      "lg.tab_part": "Katılımcılar",
      "lg.tab_comp": "Şirketler",
      "lg.part.intro": "Eğitim materyallerine, ders programına, sınav sonuçlarına ve kişisel öğrenme ilerlemenize erişim.",
      "lg.comp.intro": "Şirket panosuna erişim: çalışanları yönetin, eğitimleri rezerve edin, sertifikaları alın.",
      "lg.f_email": "E-posta adresi",
      "lg.f_email_ph": "sizin@adresiniz.com",
      "lg.f_email_comp": "Kurumsal e-posta",
      "lg.f_email_comp_ph": "iletisim@firma.com",
      "lg.f_pw": "Şifre",
      "lg.f_pw_show": "Şifreyi göster",
      "lg.f_remember": "Oturumu açık tut",
      "lg.f_forgot": "Şifrenizi mi unuttunuz?",
      "lg.f_submit_part": "Katılımcı olarak giriş yap",
      "lg.f_submit_comp": "Şirket olarak giriş yap",
      "lg.divider": "veya",
      "lg.register_html": "Hesabınız yok mu? <a href=\"register.php\">Hesap oluşturun</a> veya <a href=\"kontakt.html\">danışma talep edin</a>.",
      "lg.register_comp_html": "Henüz şirket erişiminiz yok mu? <a href=\"register.php\">Hesap oluşturun</a> veya <a href=\"kontakt.html\">kurum içi eğitim talep edin</a>.",
      "lg.trust_ssl": "SSL şifreli",
      "lg.trust_dsgvo": "KVKK uyumlu",
      "lg.trust_data": "Veriler Almanya'da",
      "lg.demo_alert": "Giriş arka ucu henüz bağlı değil.",
      "nav.login": "Müşteri Girişi",
      "mega.verf.l3b": "Tahribatsız muayene",
      "mega.ang.h1": "Hedef gruplar",
      "mega.ang.l3a": "Format ve hizmetler",
      "mega.verf.h1": "Yöntemler ve sınav",
      "mega.ang.s3a": "Tam · Yarı zamanlı · Dahil",
      "mega.ang.l2c": "Metal aktif gaz (MAG)",
      "mega.ang.s1b": "İleri eğitim ve şirket içi",
      "mega.ang.l1b": "İşletmeler için",
      "mega.verf.l2a": "Kaynak pozisyonları",
      "mega.ang.l1a": "İş arayanlar için",
      "mega.verf.l2b": "Malzemeler",
      "mega.verf.s2b": "Çelik · Paslanmaz · Alüminyum · Bakır",
      "mega.verf.s1e": "Beceri analizi",
      "mega.verf.l1b": "Metal aktif gaz (MAG)",
      "mega.ang.l2d": "Tungsten inert gaz (TIG)",
      "mega.ang.h2": "Programlar ayrıntılı",
      "mega.verf.l1a": "Elle ark kaynağı (MMA)",
      "mega.ang.s1a": "Destekli nitelik kazanma",
      "mega.verf.s3a": "DGUV'a göre KKD",
      "mega.verf.l1e": "Yetkinlik değerlendirmesi",
      "mega.ang.l3c": "Ücretsiz danışma",
      "mega.verf.l3a": "Kişisel koruyucu donanım",
      "mega.verf.h3": "Kalite ve güvenlik",
      "mega.ang.l2e": "TÜV sınav hazırlığı",
      "mega.ang.l2f": "Mesleki dil desteği",
      "mega.ang.l2a": "Kaynak temelleri",
      "mega.ang.s3c": "1–2 iş günü içinde yanıt",
      "mega.verf.l2c": "Koruyucu gazlar",
      "mega.ang.l1c": "Kim yararlanır?",
      "mega.ang.h3": "Pratik bilgi",
      "mega.verf.s1d": "Tanınmış nitelik belgesi",
      "mega.verf.l1d": "TÜV kaynak sınavı",
      "mega.ang.l2b": "Elle ark kaynağı (MMA)",
      "mega.ang.s1c": "6 tipik yaşam durumu",
      "mega.ang.s3b": "Yanınızda getirmeniz gerekenler",
      "mega.ang.l3b": "Gereksinimler",
      "mega.verf.l1c": "Tungsten inert gaz (TIG)",
      "mega.verf.h2": "Teknik temeller",
      "skip": "İçeriğe geç",
      "util.bar_label": "Servis çubuğu",
      "util.loc": "Köln · Kuzey Ren-Vestfalya",
      "util.hours": "Pzt. – Cu. · 08:00 – 17:00",
      "util.lang_label": "Dil seçin",
      "nav.main_label": "Ana menü",
      "nav.menu_open": "Menüyü aç",
      "nav.menu_close": "Menüyü kapat",
      "nav.edu": "Eğitim Programları",
      "nav.edu_job": "İş arayanlar için",
      "nav.edu_job_sub": "Destekli nitelik kazanma",
      "nav.edu_comp": "İşletmeler için",
      "nav.edu_comp_sub": "İleri eğitim ve şirket içi",
      "nav.proc": "Kaynak Yöntemleri",
      "nav.proc_sub": "Elektrod · MAG · TIG",
      "nav.process": "Süreç",
      "nav.fund": "Finansman",
      "nav.about": "Hakkımızda",
      "nav.faq": "SSS",
      "nav.cta": "Danışma talep et",
      "brand.name": "BildungsCenter Cologne",
      "brand.sub": "UG (sınırlı sorumlu)",
      "brand.aria": "BC BildungsCenter Cologne – Anasayfa",
      "hero.eye": "Eğitim Merkezi · 2026 · Köln",
      "hero.h1_html": "Kaynak tekniğinde nitelik kazanma — pratik, modüler, <span class=\"acc\">sertifikalı.</span>",
      "hero.lead_html": "BC BildungsCenter Cologne, yetişkin katılımcıları iş piyasasına hazırlar — modüler kaynak kursları, mesleki Almanca desteği ve tanınmış <strong>TÜV onaylı kaynak sınavı</strong> ile. Agentur für Arbeit ve Jobcenter üzerinden finansman mümkündür.",
      "hero.cta1": "Ücretsiz danışma",
      "hero.cta2": "Programları görüntüle",
      "hero.facts_label": "Temel bilgiler",
      "hero.f1_k": "Sınav",
      "hero.f1_v": "TÜV onaylı kaynak sınavı",
      "hero.f2_k": "Finansman",
      "hero.f2_v": "Bildungsgutschein & AVGS",
      "hero.f3_k": "Yöntemler",
      "hero.f4_k": "Diller",
      "hero.visual_alt": "İki çelik levha arasında ark ve kıvılcımlı kaynak dikişi",
      "hero.cap_seam_html": "<b>Alın kaynağı</b> · Metal aktif gaz kaynağı",
      "hero.cap_loc_html": "BC&nbsp;·&nbsp;Köln",
      "trust.bar_label": "Finansman ortakları ve sertifikalar",
      "trust.label": "Finansman ve Tanınma",
      "trust.tuv": "TÜV onaylı",
      "trust.azav": "AZAV uyumlu",
      "trust.voucher": "Bildungsgutschein",
      "trust.jobcenter": "Agentur für Arbeit / Jobcenter",
      "ang.eye": "Eğitim Programları",
      "ang.h2_html": "İş arayanlar için.<br/>İşletmeler için.",
      "ang.lead": "Eğitimlerimizi somut yaşam koşulları ve işletme ihtiyaçlarına göre tasarlıyoruz — pratik, sürdürülebilir ve iş piyasasıyla gerçek bir bağ kurarak.",
      "ang.meta": "İki yol · bir hedef",
      "ang.c1.num": "01 · Bireyler",
      "ang.c1.title": "İş arayanlar için",
      "ang.c1.sub": "Kaynak tekniğiyle yeni mesleki bakış açısı.",
      "ang.c1.p": "Sizi modüler ve uygulamalı şekilde iş piyasasına giriş veya geri dönüş için niteliklendiriyoruz — mesleki, dilsel ve kişisel destekle.",
      "ang.c1.pill1": "Finansman uygun",
      "ang.c1.pill2": "Modüler yapı",
      "ang.c1.pill3": "Dil desteğiyle",
      "ang.c1.li1": "Kaynak tekniğinde modüler nitelik kazanma",
      "ang.c1.li2": "Kaynak tekniğinde mesleki Almanca desteği",
      "ang.c1.li3": "Bireysel öğrenme desteği ve uygulama odaklılık",
      "ang.c1.li4": "Agentur für Arbeit veya Jobcenter üzerinden finansman",
      "ang.c1.cta": "Şimdi danışın",
      "ang.c1.more": "Program detayları",
      "ang.c2.num": "02 · İşletmeler",
      "ang.c2.title": "İşletmeler için",
      "ang.c2.sub": "Uzmanları nitelendirin, yetkinlikleri güvence altına alın.",
      "ang.c2.p": "İşletmenizi çalışanlarınız için hedefli kaynak eğitimiyle destekliyoruz — sınav ve yetkinlik değerlendirmesi dahil.",
      "ang.c2.pill1": "TÜV sınavı",
      "ang.c2.pill2": "Şirket içi mümkün",
      "ang.c2.pill3": "Değerlendirme dahil",
      "ang.c2.li1": "Çalışanlar için kaynak teknik eğitimi",
      "ang.c2.li2": "TÜV onaylı kaynak sınavı",
      "ang.c2.li3": "Kaynak yetkinliklerinin uzman değerlendirmesi",
      "ang.c2.li4": "Talebe göre özelleştirilmiş şirket içi çözümler",
      "ang.c2.cta": "Teklif iste",
      "ang.c2.more": "Hizmet ve Finansman",
      "ang.note_html": "<strong>Hangi yolun size uygun olduğundan emin değil misiniz?</strong> Sizi ücretsiz ve yükümlülüksüz danışıyoruz — Almanca ve altı başka dilde.",
      "ang.note_cta": "Ücretsiz danışma",
      "verf.eye": "Hizmet kapsamı",
      "verf.h2": "İş piyasasının talep ettiği kaynak yöntemleri",
      "verf.lead": "İçeriklerimiz teorik temelleri, pratik alıştırmaları ve iş ile ilgili yetkinlikleri birleştirir — sağlam, uygulanabilir ve sınav odaklı.",
      "verf.s1.title": "Elektrik ark kaynağı (Elektrod)",
      "verf.s1.p": "Kaplı çubuk elektrotlarla klasik yöntem — esnek ve çok yönlü kullanılabilir.",
      "verf.s2.title": "Metal aktif gaz kaynağı (MAG)",
      "verf.s2.p": "Sanayide alaşımsız ve düşük alaşımlı çelikler için ekonomik yöntem.",
      "verf.s3.title": "Tungsten inert gaz kaynağı (TIG / WIG)",
      "verf.s3.p": "Paslanmaz çelik ve alüminyum gibi zorlu malzemeler için yüksek kaliteli dikişler.",
      "verf.s4.label": "Dil desteği · DaZ",
      "verf.s4.title": "Mesleki Almanca dil desteği",
      "verf.s4.p": "Kaynak tekniğinin uzmanlık dili — anlaşılır, uygulanabilir ve günlük işte test edilmiştir.",
      "verf.s5.label": "Sınav · TÜV",
      "verf.s5.title": "TÜV onaylı kaynak sınavı",
      "verf.s5.p": "Tanınmış nitelik belgesi — iş piyasasında net bir avantaj.",
      "verf.s6.label": "Değerlendirme",
      "verf.s6.title": "Yetkinlik değerlendirmesi",
      "verf.s6.p": "Kaynak yeteneklerinizin ve gelişim alanlarınızın uzman analizi.",
      "verf.more": "Daha fazla bilgi",
      "abl.eye": "Süreç",
      "abl.h2": "Dört adımda tanınmış niteliğe",
      "abl.lead": "İlk danışmadan başarılı sınava kadar — niteliğinizin her aşamasında güvenilir destek sağlıyoruz.",
      "abl.s1.h": "Danışma",
      "abl.s1.p": "Kişisel görüşme, durum analizi ve finansmanın belirlenmesi.",
      "abl.s2.h": "Nitelik kazanma",
      "abl.s2.p": "Teori, pratik ve mesleki dil desteğiyle modüler kaynak tekniği.",
      "abl.s3.h": "Sınav",
      "abl.s3.p": "TÜV onaylı kaynak sınavı — tanınmış nitelik belgeniz.",
      "abl.s4.h": "Geçiş",
      "abl.s4.p": "İşe veya uzmanlığa giden yolda hedefli destek.",
      "fund.eye": "Hizmet ve Finansman",
      "fund.h3": "Eğitiminiz finanse edilir.",
      "fund.p_html": "Size hangi finansman türünün uyduğunu sizinle birlikte kontrol ederiz — örn. Agentur für Arbeit veya Jobcenter'den <strong>Bildungsgutschein</strong> veya <strong>AVGS</strong>. Birçok durumda <strong>kendiniz katkı ödemezsiniz</strong>.",
      "fund.p1": "Bildungsgutschein",
      "fund.p2": "AVGS",
      "fund.p3": "Agentur für Arbeit",
      "fund.p4": "Jobcenter",
      "fund.p5": "AZAV uyumlu",
      "fund.cta": "Finansman uygunluğunu kontrol et",
      "ueb.visual_alt": "Sembolik temsil: Eğitim merkezi Köln",
      "ueb.s1_l": "Kuruluş yılı",
      "ueb.s2_l": "Yöntemler",
      "ueb.s3_l": "Diller",
      "ueb.eye": "Hakkımızda",
      "ueb.h2": "Köln'de köklü. İş piyasasına yönelik.",
      "ueb.p1_html": "<strong>BC BildungsCenter Cologne UG (sınırlı sorumlu)</strong> 2026 yılında kuruldu — mesleki eğitimin yeni bakış açıları açtığı, bireysel yetenekleri güçlendirdiği ve sürdürülebilir mesleki bir geleceğin temelini oluşturduğu inancıyla.",
      "ueb.p2_html": "Eğitimlerimizi tutarlı bir şekilde iş piyasasının gereksinimlerine ve güncel teknik ve teknolojik gelişmelere göre düzenliyoruz. Özel bir odak, sanayi-teknik meslek alanlarında, özellikle de <strong>kaynak tekniğinde</strong> yatmaktadır.",
      "ueb.li1_html": "<strong>Sertifikalı kalite.</strong> Eğitim çalışmasının açık, tanınmış standartlarını izliyoruz.",
      "ueb.li2_html": "<strong>Uygulama yakınlığı.</strong> Kitaptan değil, gerçekçi uygulama durumlarında öğrenme.",
      "ueb.li3_html": "<strong>Bireysel destek.</strong> Mesleki, dilsel ve kişisel — temponuza uyumlu.",
      "ueb.li4_html": "<strong>Ağ kurma.</strong> Ekonomi ve eğitim alanından güçlü ortaklarla yetkinlik.",
      "ueb.cta1": "İletişime geç",
      "ueb.cta2": "Yöntemlerimiz",
      "faq.eye": "Sıkça sorulan sorular",
      "faq.h2": "En önemli sorularınıza cevaplar",
      "faq.lead": "Cevabınızı bulamıyor musunuz? Sorularınızı kişisel olarak memnuniyetle yanıtlıyoruz.",
      "faq.q1": "Bir niteliğe kimler katılabilir?",
      "faq.a1": "Programlarımız yetişkin katılımcılara yöneliktir — özellikle sanayi-teknik alanda mesleki yeniden yönelim isteyen iş arayanlara ve çalışanlarını niteliklendirmek isteyen işletmelere.",
      "faq.q2": "Niteliğin masrafları finanse edilir mi?",
      "faq.a2_html": "<strong>Agentur für Arbeit</strong> veya <strong>Jobcenter</strong> üzerinden — örneğin Bildungsgutschein veya AVGS yoluyla — finansman mümkündür. Hangi destek türünün uygun olduğunu sizinle birlikte kontrol ederiz. Birçok durumda kendi maliyetiniz yoktur.",
      "faq.q3": "Hangi dillerde danışma alabilirim?",
      "faq.a3_html": "Nitelik kazanma Almanca olarak gerçekleşir ve kaynak teknolojisi alanında mesleki dil desteğiyle desteklenir. Danışma ve bilgileri ek olarak <strong>Türkçe, Rusça, İngilizce, Arapça, Fransızca ve İspanyolca</strong> sağlıyoruz.",
      "faq.q4": "Sonunda tanınmış bir belge alacak mıyım?",
      "faq.a4_html": "Evet. Modül ve yönteme bağlı olarak nitelik <strong>TÜV onaylı kaynak sınavı</strong> ile sonlanır — iş piyasasında tanınmış bir nitelik belgesi.",
      "faq.q5": "İşletmeler için şirket içi çözümler de sunuyor musunuz?",
      "faq.a5": "Evet, talebe göre işletmenize özel eğitim ve sınav programları tasarlıyoruz — çalışanlarınızın yetkinlik değerlendirmesi dahil.",
      "kon.eye": "İletişim",
      "kon.h2": "Talebinizi bekliyoruz",
      "kon.lead": "Bize kişisel, kısa ve yükümlülüksüz yazın — 1–2 iş günü içinde geri dönüyoruz.",
      "kon.info_eye": "Bize nasıl ulaşabilirsiniz",
      "kon.info_sub": "UG (sınırlı sorumlu) · Köln, Kuzey Ren-Vestfalya",
      "kon.l_loc": "Konum",
      "kon.l_loc_v": "Köln · Kuzey Ren-Vestfalya",
      "kon.l_mail": "E-posta",
      "kon.l_phone": "Telefon",
      "kon.l_hours": "Çalışma saatleri",
      "kon.l_hours_v": "Pzt. – Cu. · 08:00 – 17:00",
      "kon.f_name": "Ad ve soyad",
      "kon.f_name_ph": "Ahmet Yılmaz",
      "kon.f_mail": "E-posta",
      "kon.f_email_ph": "adresiniz@ornek.com",
      "kon.f_phone": "Telefon",
      "kon.f_phone_ph": "+49 …",
      "kon.f_topic": "İlgilendiğim konu",
      "kon.f_o1": "Kaynak teknik niteliği",
      "kon.f_o2": "Mesleki dil desteği",
      "kon.f_o3": "TÜV onaylı kaynak sınavı",
      "kon.f_o4": "Çalışanlar için eğitim",
      "kon.f_o5": "Finansman / Bildungsgutschein",
      "kon.f_o6": "Genel sorgulama",
      "kon.f_msg": "Mesajınız",
      "kon.f_msg_ph": "Sorgulamanızın konusunu kısaca anlatın …",
      "kon.f_check_html": "<a href=\"#\" style=\"text-decoration:underline\">Gizlilik politikası</a> hakkındaki notları okudum ve sorgumun işlenmesi için verilerimin işlenmesine onay veriyorum.",
      "kon.f_submit": "Sorgulamayı gönder",
      "kon.f_reply": "1–2 iş günü içinde yanıtlıyoruz.",
      "foot.desc": "Kaynak tekniğinde uygulamalı nitelik — Köln'de köklü, iş piyasasına yönelik.",
      "foot.langs_label": "Mevcut diller",
      "foot.h_edu": "Eğitim",
      "foot.l_off": "Eğitim Programları",
      "foot.l_proc": "Kaynak Yöntemleri",
      "foot.l_process": "Süreç",
      "foot.l_fund": "Hizmet ve Finansman",
      "foot.h_comp": "Şirket",
      "foot.l_about": "Hakkımızda",
      "foot.l_faq": "Sıkça Sorulan Sorular",
      "foot.l_contact": "İletişim",
      "foot.l_career": "Kariyer — yakında",
      "foot.h_contact": "İletişim",
      "foot.l_loc": "Köln · NRW",
      "foot.l_hours": "Pzt. – Cu. · 08 – 17",
      "foot.copy": "Tüm hakları saklıdır.",
      "foot.legal_label": "Yasal bilgiler",
      "foot.l_imp": "Künye",
      "foot.l_pri": "Gizlilik",
      "foot.l_agb": "Şartlar",
      "foot.l_cook": "Çerezler"
    },
    ru: {
      "rg.feat1_t": "Быстрая активация",
      "rg.feat1_p": "Ваши данные проверяются, и доступ активируется в течение 1–2 рабочих дней.",
      "rg.feat2_t": "GDPR & SSL-шифрование",
      "rg.feat2_p": "Ваши данные обрабатываются исключительно на серверах в Германии.",
      "rg.feat3_t": "Персональное сопровождение",
      "rg.feat3_p": "По вопросам мы доступны пн – пт с 08:00 до 17:00 напрямую в учебном центре.",
      "rg.feat4_t": "Бесплатно & без обязательств",
      "rg.feat4_p": "Создание аккаунта само по себе бесплатно — без скрытых платежей и договоров.",
      "rg.h.tag": "Создать аккаунт · соответствует GDPR",
      "rg.h.eye": "Регистрация",
      "rg.h.h1_html": "Создание аккаунта — <span class=\"acc\">готовы за несколько шагов.</span>",
      "rg.h.lead": "Выберите, регистрируетесь ли вы как участник или как компания. После регистрации мы проверяем ваши данные и активируем доступ в течение 1–2 рабочих дней.",
      "rg.tabs_label": "Выбор регистрации",
      "rg.tab_part": "Участники",
      "rg.tab_comp": "Компании",
      "rg.part.intro": "Создайте свой личный аккаунт участника — для учебных материалов, расписания и результатов экзаменов.",
      "rg.comp.intro": "Создайте корпоративный аккаунт для вашей панели управления — централизованное управление сотрудниками, обучением и сертификатами.",
      "rg.f_first": "Имя",
      "rg.f_first_ph": "Max",
      "rg.f_last": "Фамилия",
      "rg.f_last_ph": "Mustermann",
      "rg.f_email": "Адрес электронной почты",
      "rg.f_email_ph": "ваш@адрес.com",
      "rg.f_company": "Название компании",
      "rg.f_company_ph": "Ваша компания GmbH",
      "rg.f_contact": "Контактное лицо",
      "rg.f_contact_ph": "Maria Mustermann",
      "rg.f_email_comp": "Корпоративная почта",
      "rg.f_email_comp_ph": "kontakt@firma.com",
      "rg.f_phone": "Телефон (необязательно)",
      "rg.f_pw": "Пароль",
      "rg.f_pw_ph": "минимум 8 символов",
      "rg.f_pw2": "Подтвердите пароль",
      "rg.f_pw_show": "Показать пароль",
      "rg.forgot_lead": "Забыли пароль?",
      "rg.forgot_link": "Запросить ссылку для сброса",
      "rg.f_agb_html": "Я принимаю <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Условия</a> и <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Политику конфиденциальности</a>.",
      "rg.f_agb_comp_html": "Мы принимаем <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Условия</a>, <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Политику конфиденциальности</a> и <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Соглашение об обработке данных</a>.",
      "rg.f_submit_part": "Создать аккаунт участника",
      "rg.f_submit_comp": "Создать аккаунт компании",
      "rg.divider": "или",
      "rg.login_html": "Уже зарегистрированы? <a href=\"login.php\">К входу</a>.",
      "rg.login_comp_html": "Уже зарегистрированы? <a href=\"login.php\">К входу</a> или <a href=\"kontakt.html\">запросить индивидуальное корпоративное обучение</a>.",
      "rg.trust_ssl": "SSL-шифрование",
      "rg.trust_dsgvo": "Соответствует GDPR",
      "rg.trust_data": "Данные в Германии",
      "rg.demo_alert": "Серверная часть регистрации ещё не подключена.",
      "rg.pw_mismatch": "Пароли не совпадают.",
      "lg.h.tag": "Защищённая зона · соответствует GDPR",
      "lg.h.eye": "Вход для клиентов",
      "lg.h.h1_html": "Добро пожаловать — <span class=\"acc\">в вашу защищённую зону.</span>",
      "lg.h.lead": "Войдите со своими учётными данными. Мы предлагаем раздельный доступ для участников и компаний — выберите подходящую область ниже.",
      "lg.tabs_label": "Выбор входа",
      "lg.tab_part": "Участники",
      "lg.tab_comp": "Компании",
      "lg.part.intro": "Доступ к учебным материалам, расписанию, результатам экзаменов и личному прогрессу обучения.",
      "lg.comp.intro": "Доступ к корпоративной панели: управление сотрудниками, бронирование обучений, получение сертификатов.",
      "lg.f_email": "Адрес электронной почты",
      "lg.f_email_ph": "ваш@адрес.com",
      "lg.f_email_comp": "Корпоративная почта",
      "lg.f_email_comp_ph": "kontakt@firma.com",
      "lg.f_pw": "Пароль",
      "lg.f_pw_show": "Показать пароль",
      "lg.f_remember": "Оставаться в системе",
      "lg.f_forgot": "Забыли пароль?",
      "lg.f_submit_part": "Войти как участник",
      "lg.f_submit_comp": "Войти как компания",
      "lg.divider": "или",
      "lg.register_html": "Ещё нет аккаунта? <a href=\"register.php\">Создать аккаунт</a> или <a href=\"kontakt.html\">запросить консультацию</a>.",
      "lg.register_comp_html": "Ещё нет корпоративного доступа? <a href=\"register.php\">Создать аккаунт</a> или <a href=\"kontakt.html\">запросить корпоративное обучение</a>.",
      "lg.trust_ssl": "SSL-шифрование",
      "lg.trust_dsgvo": "Соответствует GDPR",
      "lg.trust_data": "Данные в Германии",
      "lg.demo_alert": "Серверная часть входа ещё не подключена.",
      "nav.login": "Вход для клиентов",
      "mega.verf.l3b": "Неразрушающий контроль",
      "mega.ang.h1": "Целевые группы",
      "mega.ang.l3a": "Формат и услуги",
      "mega.verf.h1": "Методы и экзамен",
      "mega.ang.s3a": "Полный · Неполный · Включено",
      "mega.ang.l2c": "В среде активного газа (MAG)",
      "mega.ang.s1b": "Повышение квалификации и внутри",
      "mega.ang.l1b": "Для компаний",
      "mega.verf.l2a": "Сварочные позиции",
      "mega.ang.l1a": "Для соискателей",
      "mega.verf.l2b": "Материалы",
      "mega.verf.s2b": "Сталь · Нержавейка · Алюминий · Медь",
      "mega.verf.s1e": "Анализ навыков",
      "mega.verf.l1b": "В среде активного газа (MAG)",
      "mega.ang.l2d": "Аргонодуговая (TIG)",
      "mega.ang.h2": "Программы подробно",
      "mega.verf.l1a": "Ручная дуговая (ММА)",
      "mega.ang.s1a": "Квалификация с финансированием",
      "mega.verf.s3a": "СИЗ по DGUV",
      "mega.verf.l1e": "Оценка компетенций",
      "mega.ang.l3c": "Бесплатная консультация",
      "mega.verf.l3a": "Средства индивидуальной защиты",
      "mega.verf.h3": "Качество и безопасность",
      "mega.ang.l2e": "Подготовка к экзамену TÜV",
      "mega.ang.l2f": "Профессиональная языковая поддержка",
      "mega.ang.l2a": "Основы сварки",
      "mega.ang.s3c": "Ответ в 1–2 рабочих дня",
      "mega.verf.l2c": "Защитные газы",
      "mega.ang.l1c": "Кто получает пользу?",
      "mega.ang.h3": "Практическое",
      "mega.verf.s1d": "Признанный документ",
      "mega.verf.l1d": "Экзамен по сварке TÜV",
      "mega.ang.l2b": "Ручная дуговая (ММА)",
      "mega.ang.s1c": "6 типичных ситуаций",
      "mega.ang.s3b": "Что нужно иметь при себе",
      "mega.ang.l3b": "Требования",
      "mega.verf.l1c": "Аргонодуговая (TIG)",
      "mega.verf.h2": "Технические основы",
      "skip": "Перейти к содержанию",
      "util.bar_label": "Сервисная строка",
      "util.loc": "Кёльн · Северный Рейн-Вестфалия",
      "util.hours": "Пн. – Пт. · 08:00 – 17:00",
      "util.lang_label": "Выбрать язык",
      "nav.main_label": "Главное меню",
      "nav.menu_open": "Открыть меню",
      "nav.menu_close": "Закрыть меню",
      "nav.edu": "Программы обучения",
      "nav.edu_job": "Для соискателей",
      "nav.edu_job_sub": "Квалификация с финансированием",
      "nav.edu_comp": "Для компаний",
      "nav.edu_comp_sub": "Повышение квалификации и внутри компании",
      "nav.proc": "Методы сварки",
      "nav.proc_sub": "ММА · MAG · TIG",
      "nav.process": "Процесс",
      "nav.fund": "Финансирование",
      "nav.about": "О нас",
      "nav.faq": "Вопросы",
      "nav.cta": "Запросить консультацию",
      "brand.name": "BildungsCenter Cologne",
      "brand.sub": "UG (ограниченная ответственность)",
      "brand.aria": "BC BildungsCenter Cologne – Главная",
      "hero.eye": "Образовательный центр · 2026 · Кёльн",
      "hero.h1_html": "Квалификация в сварочной технике — практично, модульно, <span class=\"acc\">сертифицировано.</span>",
      "hero.lead_html": "BC BildungsCenter Cologne готовит взрослых участников к рынку труда — с помощью модульных курсов сварки, профессиональной языковой поддержки и признанного <strong>экзамена по сварке с сертификацией TÜV</strong>. Финансирование через Agentur für Arbeit и Jobcenter возможно.",
      "hero.cta1": "Бесплатная консультация",
      "hero.cta2": "Программы обучения",
      "hero.facts_label": "Основные факты",
      "hero.f1_k": "Экзамен",
      "hero.f1_v": "Экзамен по сварке с сертификацией TÜV",
      "hero.f2_k": "Финансирование",
      "hero.f2_v": "Bildungsgutschein & AVGS",
      "hero.f3_k": "Методы",
      "hero.f4_k": "Языки",
      "hero.visual_alt": "Сварной шов с электрической дугой и искрами между двумя стальными пластинами",
      "hero.cap_seam_html": "<b>Стыковой шов</b> · Сварка в среде активного газа",
      "hero.cap_loc_html": "BC&nbsp;·&nbsp;Кёльн",
      "trust.bar_label": "Партнёры по финансированию и сертификаты",
      "trust.label": "Финансирование и Признание",
      "trust.tuv": "Сертификат TÜV",
      "trust.azav": "Соответствие AZAV",
      "trust.voucher": "Bildungsgutschein",
      "trust.jobcenter": "Agentur für Arbeit / Jobcenter",
      "ang.eye": "Программы обучения",
      "ang.h2_html": "Для соискателей.<br/>Для компаний.",
      "ang.lead": "Мы разрабатываем наши квалификации с учётом конкретных жизненных ситуаций и требований предприятий — практично, последовательно и с реальной связью с рынком труда.",
      "ang.meta": "Два пути · одна цель",
      "ang.c1.num": "01 · Частные лица",
      "ang.c1.title": "Для соискателей",
      "ang.c1.sub": "Новая профессиональная перспектива через сварку.",
      "ang.c1.p": "Мы готовим вас модульно и практически для входа или возвращения на рынок труда — с профессиональной, языковой и личной поддержкой.",
      "ang.c1.pill1": "Подлежит финансированию",
      "ang.c1.pill2": "Модульная структура",
      "ang.c1.pill3": "С языковой поддержкой",
      "ang.c1.li1": "Модульная квалификация в сварочной технике",
      "ang.c1.li2": "Профессиональная языковая поддержка в сварочной технике",
      "ang.c1.li3": "Индивидуальное сопровождение и практическая направленность",
      "ang.c1.li4": "Финансирование через Agentur für Arbeit или Jobcenter",
      "ang.c1.cta": "Получить консультацию",
      "ang.c1.more": "Программы подробно",
      "ang.c2.num": "02 · Предприятия",
      "ang.c2.title": "Для компаний",
      "ang.c2.sub": "Квалифицируйте специалистов, обеспечивайте компетенции.",
      "ang.c2.p": "Мы поддерживаем ваше предприятие с целевым обучением сварочной технике для ваших сотрудников — включая экзамен и оценку компетенций.",
      "ang.c2.pill1": "Экзамен TÜV",
      "ang.c2.pill2": "Внутри компании возможно",
      "ang.c2.pill3": "Оценка включена",
      "ang.c2.li1": "Обучение сварке для сотрудников",
      "ang.c2.li2": "Экзамен по сварке с сертификацией TÜV",
      "ang.c2.li3": "Экспертная оценка сварочных компетенций",
      "ang.c2.li4": "Индивидуальные решения внутри компании по запросу",
      "ang.c2.cta": "Запросить предложение",
      "ang.c2.more": "Сервис и Финансирование",
      "ang.note_html": "<strong>Не уверены, какой путь вам подходит?</strong> Мы консультируем вас бесплатно и без обязательств — на немецком и шести других языках.",
      "ang.note_cta": "Бесплатная консультация",
      "verf.eye": "Спектр услуг",
      "verf.h2": "Методы сварки, востребованные на рынке труда",
      "verf.lead": "Наше содержание объединяет теоретические основы, практические упражнения и компетенции, релевантные работе — обоснованно, последовательно и с ориентацией на экзамен.",
      "verf.s1.title": "Ручная дуговая сварка (ММА)",
      "verf.s1.p": "Классический метод с покрытыми электродами — гибкий и универсальный в применении.",
      "verf.s2.title": "Сварка в среде активного газа (MAG)",
      "verf.s2.p": "Экономичный метод для нелегированных и низколегированных сталей в промышленности.",
      "verf.s3.title": "Аргонодуговая сварка (TIG / WIG)",
      "verf.s3.p": "Высококачественные швы для требовательных материалов, таких как нержавеющая сталь и алюминий.",
      "verf.s4.label": "Языковая поддержка · DaZ",
      "verf.s4.title": "Профессиональная языковая поддержка",
      "verf.s4.p": "Технический язык сварки — понятный, применимый и проверенный в повседневной работе.",
      "verf.s5.label": "Экзамен · TÜV",
      "verf.s5.title": "Экзамен по сварке с сертификацией TÜV",
      "verf.s5.p": "Признанный квалификационный документ — чёткое преимущество на рынке труда.",
      "verf.s6.label": "Оценка",
      "verf.s6.title": "Оценка компетенций",
      "verf.s6.p": "Экспертная оценка ваших сварочных способностей и направлений развития.",
      "verf.more": "Узнать больше",
      "abl.eye": "Как это работает",
      "abl.h2": "В четыре шага к признанной квалификации",
      "abl.lead": "От первой консультации до успешного экзамена — мы надёжно сопровождаем вас на каждом этапе вашей квалификации.",
      "abl.s1.h": "Консультация",
      "abl.s1.p": "Личная беседа, анализ ситуации и определение финансирования.",
      "abl.s2.h": "Квалификация",
      "abl.s2.p": "Модульная сварочная техника с теорией, практикой и профессиональной языковой поддержкой.",
      "abl.s3.h": "Экзамен",
      "abl.s3.p": "Экзамен по сварке с сертификацией TÜV — ваш признанный квалификационный документ.",
      "abl.s4.h": "Переход",
      "abl.s4.p": "Целевое сопровождение на пути к трудоустройству или специализации.",
      "fund.eye": "Сервис и Финансирование",
      "fund.h3": "Ваше обучение финансируется.",
      "fund.p_html": "Мы проверяем вместе с вами, какая форма финансирования вам подходит — например, <strong>Bildungsgutschein</strong> или <strong>AVGS</strong> от Agentur für Arbeit или Jobcenter. Во многих случаях вы не платите <strong>собственного взноса</strong>.",
      "fund.p1": "Bildungsgutschein",
      "fund.p2": "AVGS",
      "fund.p3": "Agentur für Arbeit",
      "fund.p4": "Jobcenter",
      "fund.p5": "Соответствие AZAV",
      "fund.cta": "Проверить финансирование",
      "ueb.visual_alt": "Символическое изображение: учебный центр Кёльн",
      "ueb.s1_l": "Год основания",
      "ueb.s2_l": "Методы",
      "ueb.s3_l": "Языки",
      "ueb.eye": "О нас",
      "ueb.h2": "Укоренены в Кёльне. Ориентированы на рынок труда.",
      "ueb.p1_html": "<strong>BC BildungsCenter Cologne UG (ограниченная ответственность)</strong> была основана в 2026 году — движимая убеждением, что профессиональное образование открывает перспективы, укрепляет индивидуальные способности и создаёт основу для устойчивого профессионального будущего.",
      "ueb.p2_html": "Мы последовательно ориентируем наши квалификации на требования рынка труда, а также на актуальные технические и технологические разработки. Особый акцент делается на промышленно-технических профессиях, в частности на <strong>сварочной технике</strong>.",
      "ueb.li1_html": "<strong>Сертифицированное качество.</strong> Мы следуем чётким, признанным стандартам образовательной работы.",
      "ueb.li2_html": "<strong>Практичность.</strong> Обучение в реалистичных ситуациях применения — не по учебнику.",
      "ueb.li3_html": "<strong>Индивидуальная поддержка.</strong> Профессиональная, языковая и личная — адаптированная к вашему темпу.",
      "ueb.li4_html": "<strong>Сетевое взаимодействие.</strong> Компетентность через сильных партнёров из экономики и образования.",
      "ueb.cta1": "Связаться",
      "ueb.cta2": "Наши методы",
      "faq.eye": "Частые вопросы",
      "faq.h2": "Ответы на ваши главные вопросы",
      "faq.lead": "Не нашли свой ответ? Мы с удовольствием ответим на ваши вопросы лично.",
      "faq.q1": "Кто может участвовать в квалификации?",
      "faq.a1": "Наши предложения адресованы взрослым участникам — особенно соискателям, стремящимся к профессиональной переориентации в промышленно-технической области, а также компаниям, желающим квалифицировать своих сотрудников.",
      "faq.q2": "Финансируются ли расходы на квалификацию?",
      "faq.a2_html": "Финансирование через <strong>Agentur für Arbeit</strong> или <strong>Jobcenter</strong> возможно — например, через Bildungsgutschein или AVGS. Мы проверяем вместе с вами, какая форма поддержки подходит. Во многих случаях для вас нет собственных расходов.",
      "faq.q3": "На каких языках доступна консультация?",
      "faq.a3_html": "Квалификация проводится на немецком языке и сопровождается профессиональной языковой поддержкой в области сварочной техники. Консультация и информация дополнительно доступны на <strong>турецком, русском, английском, арабском, французском и испанском</strong>.",
      "faq.q4": "Получу ли я в конце признанный документ?",
      "faq.a4_html": "Да. В зависимости от модуля и метода квалификация завершается <strong>экзаменом по сварке с сертификацией TÜV</strong> — признанным на рынке труда квалификационным документом.",
      "faq.q5": "Предлагаете ли вы решения внутри компании?",
      "faq.a5": "Да, по запросу мы разрабатываем индивидуальные программы обучения и экзаменов для вашего предприятия — включая оценку компетенций ваших сотрудников.",
      "kon.eye": "Контакт",
      "kon.h2": "Мы будем рады вашему запросу",
      "kon.lead": "Напишите нам лично, коротко и без обязательств — мы ответим в течение 1–2 рабочих дней.",
      "kon.info_eye": "Как с нами связаться",
      "kon.info_sub": "UG (ограниченная ответственность) · Кёльн, Северный Рейн-Вестфалия",
      "kon.l_loc": "Местоположение",
      "kon.l_loc_v": "Кёльн · Северный Рейн-Вестфалия",
      "kon.l_mail": "Эл. почта",
      "kon.l_phone": "Телефон",
      "kon.l_hours": "Часы приёма",
      "kon.l_hours_v": "Пн. – Пт. · 08:00 – 17:00",
      "kon.f_name": "Имя и фамилия",
      "kon.f_name_ph": "Иван Иванов",
      "kon.f_mail": "Эл. почта",
      "kon.f_email_ph": "ваш@адрес.ру",
      "kon.f_phone": "Телефон",
      "kon.f_phone_ph": "+49 …",
      "kon.f_topic": "Меня интересует",
      "kon.f_o1": "Квалификация по сварке",
      "kon.f_o2": "Профессиональная языковая поддержка",
      "kon.f_o3": "Экзамен по сварке с сертификацией TÜV",
      "kon.f_o4": "Обучение для сотрудников",
      "kon.f_o5": "Финансирование / Bildungsgutschein",
      "kon.f_o6": "Общий запрос",
      "kon.f_msg": "Ваше сообщение",
      "kon.f_msg_ph": "Расскажите коротко, о чём ваш запрос …",
      "kon.f_check_html": "Я ознакомился с <a href=\"#\" style=\"text-decoration:underline\">политикой конфиденциальности</a> и согласен на обработку моих данных для рассмотрения моего запроса.",
      "kon.f_submit": "Отправить запрос",
      "kon.f_reply": "Мы отвечаем в течение 1–2 рабочих дней.",
      "foot.desc": "Практичная квалификация в сварочной технике — укоренены в Кёльне, ориентированы на рынок труда.",
      "foot.langs_label": "Доступные языки",
      "foot.h_edu": "Образование",
      "foot.l_off": "Программы обучения",
      "foot.l_proc": "Методы сварки",
      "foot.l_process": "Процесс",
      "foot.l_fund": "Сервис и Финансирование",
      "foot.h_comp": "Компания",
      "foot.l_about": "О нас",
      "foot.l_faq": "Частые вопросы",
      "foot.l_contact": "Контакт",
      "foot.l_career": "Карьера — скоро",
      "foot.h_contact": "Контакт",
      "foot.l_loc": "Кёльн · NRW",
      "foot.l_hours": "Пн. – Пт. · 08 – 17",
      "foot.copy": "Все права защищены.",
      "foot.legal_label": "Правовая информация",
      "foot.l_imp": "Выходные данные",
      "foot.l_pri": "Конфиденциальность",
      "foot.l_agb": "Условия",
      "foot.l_cook": "Cookies"
    },
    ar: {
      "rg.feat1_t": "تفعيل سريع",
      "rg.feat1_p": "تتم مراجعة بياناتك وتفعيل وصولك خلال 1–2 يوم عمل.",
      "rg.feat2_t": "متوافق مع GDPR ومشفَّر بـ SSL",
      "rg.feat2_p": "تُعالَج بياناتك حصرياً على خوادم في ألمانيا.",
      "rg.feat3_t": "مرافقة شخصية",
      "rg.feat3_p": "للاستفسارات يمكنك الوصول إلينا من الإثنين إلى الجمعة من الساعة 08:00 إلى 17:00 مباشرة في مركز التدريب.",
      "rg.feat4_t": "مجاني وبدون التزام",
      "rg.feat4_p": "إنشاء الحساب نفسه مجاني — لا رسوم خفية ولا عقود.",
      "rg.h.tag": "إنشاء حساب · متوافق مع اللائحة العامة لحماية البيانات",
      "rg.h.eye": "التسجيل",
      "rg.h.h1_html": "إنشاء حساب — <span class=\"acc\">جاهز في خطوات قليلة.</span>",
      "rg.h.lead": "اختر ما إذا كنت تريد التسجيل كمشارك أو كشركة. بعد التسجيل نراجع بياناتك ونفعّل وصولك خلال 1-2 يوم عمل.",
      "rg.tabs_label": "اختيار التسجيل",
      "rg.tab_part": "المشاركون",
      "rg.tab_comp": "الشركات",
      "rg.part.intro": "أنشئ حسابك الشخصي كمشارك — لمواد التعلم والجدول ونتائج الامتحانات.",
      "rg.comp.intro": "أنشئ حساب شركة للوحة تحكم عملك — إدارة الموظفين والتدريبات والشهادات مركزياً.",
      "rg.f_first": "الاسم الأول",
      "rg.f_first_ph": "Max",
      "rg.f_last": "اسم العائلة",
      "rg.f_last_ph": "Mustermann",
      "rg.f_email": "عنوان البريد الإلكتروني",
      "rg.f_email_ph": "بريدك@العنوان.com",
      "rg.f_company": "اسم الشركة",
      "rg.f_company_ph": "شركتك المحدودة",
      "rg.f_contact": "الشخص المسؤول",
      "rg.f_contact_ph": "Maria Mustermann",
      "rg.f_email_comp": "بريد العمل",
      "rg.f_email_comp_ph": "contact@company.com",
      "rg.f_phone": "الهاتف (اختياري)",
      "rg.f_pw": "كلمة المرور",
      "rg.f_pw_ph": "8 أحرف على الأقل",
      "rg.f_pw2": "تأكيد كلمة المرور",
      "rg.f_pw_show": "إظهار كلمة المرور",
      "rg.forgot_lead": "نسيت كلمة المرور؟",
      "rg.forgot_link": "اطلب رابط إعادة التعيين",
      "rg.f_agb_html": "أوافق على <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">الشروط</a> و<a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">سياسة الخصوصية</a>.",
      "rg.f_agb_comp_html": "نحن نقبل <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">الشروط</a> و<a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">سياسة الخصوصية</a> و<a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">اتفاقية معالجة البيانات</a>.",
      "rg.f_submit_part": "إنشاء حساب مشارك",
      "rg.f_submit_comp": "إنشاء حساب شركة",
      "rg.divider": "أو",
      "rg.login_html": "مسجَّل بالفعل؟ <a href=\"login.php\">إلى تسجيل الدخول</a>.",
      "rg.login_comp_html": "مسجَّل بالفعل؟ <a href=\"login.php\">إلى تسجيل الدخول</a> أو <a href=\"kontakt.html\">اطلب تدريباً داخلياً مخصصاً</a>.",
      "rg.trust_ssl": "مشفَّر بـ SSL",
      "rg.trust_dsgvo": "متوافق مع GDPR",
      "rg.trust_data": "البيانات في ألمانيا",
      "rg.demo_alert": "الواجهة الخلفية للتسجيل غير متصلة بعد.",
      "rg.pw_mismatch": "كلمات المرور غير متطابقة.",
      "lg.h.tag": "منطقة محمية · متوافق مع اللائحة العامة لحماية البيانات",
      "lg.h.eye": "تسجيل دخول العملاء",
      "lg.h.h1_html": "مرحباً بعودتك — <span class=\"acc\">إلى منطقتك المحمية.</span>",
      "lg.h.lead": "سجِّل الدخول ببيانات الاعتماد الخاصة بك. نقدّم وصولاً منفصلاً للمشاركين والشركات — اختر المنطقة المناسبة في الأسفل.",
      "lg.tabs_label": "اختيار تسجيل الدخول",
      "lg.tab_part": "المشاركون",
      "lg.tab_comp": "الشركات",
      "lg.part.intro": "الوصول إلى مواد التعلم، الجدول، نتائج الامتحانات وتقدم التعلم الشخصي.",
      "lg.comp.intro": "الوصول إلى لوحة الشركة: إدارة الموظفين، حجز التدريبات، جلب الشهادات.",
      "lg.f_email": "عنوان البريد الإلكتروني",
      "lg.f_email_ph": "بريدك@العنوان.com",
      "lg.f_email_comp": "بريد العمل",
      "lg.f_email_comp_ph": "contact@company.com",
      "lg.f_pw": "كلمة المرور",
      "lg.f_pw_show": "إظهار كلمة المرور",
      "lg.f_remember": "البقاء متصلاً",
      "lg.f_forgot": "نسيت كلمة المرور؟",
      "lg.f_submit_part": "تسجيل الدخول كمشارك",
      "lg.f_submit_comp": "تسجيل الدخول كشركة",
      "lg.divider": "أو",
      "lg.register_html": "ليس لديك حساب بعد؟ <a href=\"register.php\">أنشئ حساباً</a> أو <a href=\"kontakt.html\">اطلب استشارة</a>.",
      "lg.register_comp_html": "لا تملك وصول شركة بعد؟ <a href=\"register.php\">أنشئ حساباً</a> أو <a href=\"kontakt.html\">اطلب تدريباً داخلياً</a>.",
      "lg.trust_ssl": "مشفَّر بـ SSL",
      "lg.trust_dsgvo": "متوافق مع GDPR",
      "lg.trust_data": "البيانات في ألمانيا",
      "lg.demo_alert": "الواجهة الخلفية لتسجيل الدخول غير متصلة بعد.",
      "nav.login": "تسجيل دخول العملاء",
      "mega.verf.l3b": "الفحص غير الإتلافي",
      "mega.ang.h1": "الفئات المستهدفة",
      "mega.ang.l3a": "الشكل والخدمات",
      "mega.verf.h1": "الطرق والامتحان",
      "mega.ang.s3a": "كامل · جزئي · مدرج",
      "mega.ang.l2c": "غاز نشط (MAG)",
      "mega.ang.s1b": "تدريب مهني وداخل الشركة",
      "mega.ang.l1b": "للشركات",
      "mega.verf.l2a": "أوضاع اللحام",
      "mega.ang.l1a": "للباحثين عن عمل",
      "mega.verf.l2b": "المواد",
      "mega.verf.s2b": "فولاذ · مقاوم للصدأ · ألمنيوم · نحاس",
      "mega.verf.s1e": "تحليل المهارات",
      "mega.verf.l1b": "غاز نشط (MAG)",
      "mega.ang.l2d": "غاز خامل وتنغستن (TIG)",
      "mega.ang.h2": "البرامج بالتفصيل",
      "mega.verf.l1a": "يدوي بقوس كهربائي (MMA)",
      "mega.ang.s1a": "تأهيل بدعم تمويلي",
      "mega.verf.s3a": "PPE وفق DGUV",
      "mega.verf.l1e": "تقييم الكفاءات",
      "mega.ang.l3c": "استشارة مجانية",
      "mega.verf.l3a": "معدات الوقاية الشخصية",
      "mega.verf.h3": "الجودة والأمان",
      "mega.ang.l2e": "تحضير امتحان TÜV",
      "mega.ang.l2f": "دعم لغوي مهني",
      "mega.ang.l2a": "أساسيات اللحام",
      "mega.ang.s3c": "رد خلال 1–2 يوم عمل",
      "mega.verf.l2c": "الغازات الواقية",
      "mega.ang.l1c": "من يستفيد؟",
      "mega.ang.h3": "عملي",
      "mega.verf.s1d": "شهادة معترف بها",
      "mega.verf.l1d": "امتحان لحام TÜV",
      "mega.ang.l2b": "يدوي بقوس كهربائي (MMA)",
      "mega.ang.s1c": "6 حالات نموذجية",
      "mega.ang.s3b": "ما يجب أن تحضره",
      "mega.ang.l3b": "المتطلبات",
      "mega.verf.l1c": "غاز خامل وتنغستن (TIG)",
      "mega.verf.h2": "الأساسيات التقنية",
      "skip": "تخطّي إلى المحتوى",
      "util.bar_label": "شريط الخدمة",
      "util.loc": "كولونيا · شمال الراين-وستفاليا",
      "util.hours": "الإثنين – الجمعة · 08:00 – 17:00",
      "util.lang_label": "اختر اللغة",
      "nav.main_label": "القائمة الرئيسية",
      "nav.menu_open": "فتح القائمة",
      "nav.menu_close": "إغلاق القائمة",
      "nav.edu": "البرامج التعليمية",
      "nav.edu_job": "للباحثين عن عمل",
      "nav.edu_job_sub": "تأهيل بدعم تمويلي",
      "nav.edu_comp": "للشركات",
      "nav.edu_comp_sub": "تدريب مهني وداخل الشركة",
      "nav.proc": "تقنيات اللحام",
      "nav.proc_sub": "MMA · MAG · TIG",
      "nav.process": "الخطوات",
      "nav.fund": "التمويل",
      "nav.about": "من نحن",
      "nav.faq": "الأسئلة الشائعة",
      "nav.cta": "طلب استشارة",
      "brand.name": "BildungsCenter Cologne",
      "brand.sub": "UG (ذات مسؤولية محدودة)",
      "brand.aria": "BC BildungsCenter Cologne – الصفحة الرئيسية",
      "hero.eye": "مركز تأهيل مهني · تأسس 2026 · كولونيا",
      "hero.h1_html": "تأهيل في تقنية اللحام — عملي، معياري، <span class=\"acc\">معتمد.</span>",
      "hero.lead_html": "يُؤهّل BC BildungsCenter Cologne المشاركين البالغين لسوق العمل — عبر دورات لحام معيارية، ودعم لغوي مهني، و<strong>امتحان اللحام المعتمد من TÜV</strong>. تمويل ممكن عبر وكالة العمل (Agentur für Arbeit) ومركز التشغيل (Jobcenter).",
      "hero.cta1": "استشارة مجانية",
      "hero.cta2": "عرض البرامج",
      "hero.facts_label": "بيانات رئيسية",
      "hero.f1_k": "الامتحان",
      "hero.f1_v": "امتحان لحام معتمد من TÜV",
      "hero.f2_k": "التمويل",
      "hero.f2_v": "Bildungsgutschein & AVGS",
      "hero.f3_k": "التقنيات",
      "hero.f4_k": "اللغات",
      "hero.visual_alt": "لحمة لحام مع قوس وشرارات بين لوحين فولاذيين",
      "hero.cap_seam_html": "<b>لحام تناكبي</b> · لحام بغاز نشط (MAG)",
      "hero.cap_loc_html": "BC&nbsp;·&nbsp;كولونيا",
      "trust.bar_label": "شركاء التمويل والشهادات",
      "trust.label": "التمويل والاعتراف",
      "trust.tuv": "اعتماد TÜV",
      "trust.azav": "متوافق مع AZAV",
      "trust.voucher": "Bildungsgutschein",
      "trust.jobcenter": "Agentur für Arbeit / Jobcenter",
      "ang.eye": "البرامج التعليمية",
      "ang.h2_html": "للباحثين عن عمل.<br/>للشركات.",
      "ang.lead": "نطوّر برامج التأهيل وفق ظروف معيشية محددة ومتطلبات تشغيلية فعلية — بشكل عملي ومستدام ومرتبط بسوق العمل.",
      "ang.meta": "طريقان · هدف واحد",
      "ang.c1.num": "01 · الأفراد",
      "ang.c1.title": "للباحثين عن عمل",
      "ang.c1.sub": "آفاق مهنية جديدة عبر تقنية اللحام.",
      "ang.c1.p": "نُأهّلك بشكل معياري وعملي للدخول أو العودة إلى سوق العمل — بدعم مهني ولغوي وشخصي.",
      "ang.c1.pill1": "مؤهل للتمويل",
      "ang.c1.pill2": "بنية معيارية",
      "ang.c1.pill3": "مع دعم لغوي",
      "ang.c1.li1": "تأهيل معياري في تقنية اللحام",
      "ang.c1.li2": "دعم لغوي مهني في تقنية اللحام",
      "ang.c1.li3": "إرشاد تعلّم فردي وتوجّه عملي",
      "ang.c1.li4": "تمويل عبر وكالة العمل أو مركز التشغيل",
      "ang.c1.cta": "احصل على استشارة",
      "ang.c1.more": "تفاصيل البرامج",
      "ang.c2.num": "02 · الشركات",
      "ang.c2.title": "للشركات",
      "ang.c2.sub": "تأهيل الكفاءات وتأمين الكفاءات.",
      "ang.c2.p": "ندعم شركتك بتدريب مستهدف في تقنية اللحام لموظفيك — بما في ذلك الامتحان وتقييم الكفاءات.",
      "ang.c2.pill1": "امتحان TÜV",
      "ang.c2.pill2": "داخل الشركة ممكن",
      "ang.c2.pill3": "تقييم مدرج",
      "ang.c2.li1": "تدريب لحام مهني للموظفين",
      "ang.c2.li2": "امتحان لحام معتمد من TÜV",
      "ang.c2.li3": "تقييم خبير لكفاءات اللحام",
      "ang.c2.li4": "حلول داخلية مخصصة عند الطلب",
      "ang.c2.cta": "طلب عرض",
      "ang.c2.more": "الخدمة والتمويل",
      "ang.note_html": "<strong>لست متأكدًا أي مسار يناسبك؟</strong> نقدّم استشارة مجانية دون التزام — بالألمانية وستّ لغات أخرى.",
      "ang.note_cta": "استشارة مجانية",
      "verf.eye": "نطاق الخدمات",
      "verf.h2": "تقنيات لحام مطلوبة في سوق العمل",
      "verf.lead": "تجمع محتوياتنا بين الأسس النظرية والتمارين العملية والكفاءات ذات الصلة بالعمل — موثوقة وقابلة للتطبيق وموجّهة للامتحان.",
      "verf.s1.title": "اللحام اليدوي بقوس كهربائي (MMA)",
      "verf.s1.p": "تقنية كلاسيكية بأقطاب مغلّفة — مرنة ومتعددة الاستخدام.",
      "verf.s2.title": "اللحام بغاز نشط (MAG)",
      "verf.s2.p": "تقنية اقتصادية للفولاذ غير المخلوط وذي السبائك المنخفضة في الصناعة.",
      "verf.s3.title": "اللحام بغاز خامل وتنغستن (TIG / WIG)",
      "verf.s3.p": "لحمات عالية الجودة لمواد متطلّبة مثل الفولاذ المقاوم للصدأ والألمنيوم.",
      "verf.s4.label": "دعم لغوي · DaZ",
      "verf.s4.title": "دعم لغوي مهني",
      "verf.s4.p": "لغة تقنية اللحام — مفهومة، قابلة للتطبيق، ومجرّبة في العمل اليومي.",
      "verf.s5.label": "الامتحان · TÜV",
      "verf.s5.title": "امتحان لحام معتمد من TÜV",
      "verf.s5.p": "إثبات تأهيل معترف به — ميزة واضحة في سوق العمل.",
      "verf.s6.label": "تقييم",
      "verf.s6.title": "تقييم الكفاءات",
      "verf.s6.p": "تقييم خبير لمهاراتك في اللحام ومجالات التطوير.",
      "verf.more": "اعرف المزيد",
      "abl.eye": "كيف يسير الأمر",
      "abl.h2": "في أربع خطوات إلى تأهيل معترف به",
      "abl.lead": "من الاستشارة الأولى إلى الامتحان الناجح — نرافقك بشكل موثوق في كل مرحلة من مراحل تأهيلك.",
      "abl.s1.h": "استشارة",
      "abl.s1.p": "حوار شخصي، تحليل الوضع، وتوضيح التمويل.",
      "abl.s2.h": "تأهيل",
      "abl.s2.p": "تقنية لحام معيارية مع نظرية وتطبيق ودعم لغوي مهني.",
      "abl.s3.h": "امتحان",
      "abl.s3.p": "امتحان لحام معتمد من TÜV — إثبات تأهيلك المعترف به.",
      "abl.s4.h": "انتقال",
      "abl.s4.p": "دعم مستهدف في طريقك إلى العمل أو التخصص.",
      "fund.eye": "الخدمة والتمويل",
      "fund.h3": "تدريبك ممول.",
      "fund.p_html": "نتحقق معك من شكل التمويل المناسب — مثل <strong>Bildungsgutschein</strong> أو <strong>AVGS</strong> من وكالة العمل أو مركز التشغيل. في حالات كثيرة لا تدفع <strong>حصة شخصية</strong>.",
      "fund.p1": "Bildungsgutschein",
      "fund.p2": "AVGS",
      "fund.p3": "Agentur für Arbeit",
      "fund.p4": "Jobcenter",
      "fund.p5": "متوافق مع AZAV",
      "fund.cta": "تحقّق من التمويل",
      "ueb.visual_alt": "تمثيل رمزي: مركز تأهيل كولونيا",
      "ueb.s1_l": "سنة التأسيس",
      "ueb.s2_l": "التقنيات",
      "ueb.s3_l": "اللغات",
      "ueb.eye": "من نحن",
      "ueb.h2": "متجذّرون في كولونيا. موجّهون نحو سوق العمل.",
      "ueb.p1_html": "تأسست <strong>BC BildungsCenter Cologne UG (ذات مسؤولية محدودة)</strong> عام 2026 — مدفوعة بالقناعة بأن التعليم المهني يفتح آفاقًا، ويعزّز القدرات الفردية، ويرسي أساسًا لمستقبل مهني مستدام.",
      "ueb.p2_html": "نوجّه تأهيلاتنا باستمرار وفق متطلبات سوق العمل والتطورات التقنية والتكنولوجية الحالية. ينصبّ تركيزنا الخاص على المهن الصناعية-التقنية، ولا سيما <strong>تقنية اللحام</strong>.",
      "ueb.li1_html": "<strong>جودة معتمدة.</strong> نتبع معايير واضحة ومعترف بها في العمل التعليمي.",
      "ueb.li2_html": "<strong>قرب من التطبيق.</strong> التعلّم في مواقف واقعية — وليس من الكتاب.",
      "ueb.li3_html": "<strong>دعم فردي.</strong> مهني، لغوي وشخصي — متكيّف مع وتيرتك.",
      "ueb.li4_html": "<strong>شبكات تعاون.</strong> كفاءة من خلال شركاء أقوياء من الاقتصاد والتعليم.",
      "ueb.cta1": "تواصل معنا",
      "ueb.cta2": "تقنياتنا",
      "faq.eye": "أسئلة شائعة",
      "faq.h2": "إجابات على أهم أسئلتك",
      "faq.lead": "لم تجد إجابتك؟ يسعدنا الإجابة على أسئلتك شخصيًا.",
      "faq.q1": "من يمكنه المشاركة في التأهيل؟",
      "faq.a1": "تستهدف برامجنا المشاركين البالغين — وخاصة الباحثين عن عمل الراغبين في إعادة توجيه مهني في المجال الصناعي-التقني، والشركات الراغبة في تأهيل موظفيها.",
      "faq.q2": "هل يتم تمويل تكاليف التأهيل؟",
      "faq.a2_html": "التمويل عبر <strong>وكالة العمل</strong> أو <strong>مركز التشغيل</strong> ممكن — مثلًا عبر Bildungsgutschein أو AVGS. نتحقق معك من شكل الدعم المناسب. في حالات كثيرة لا تترتب عليك تكاليف شخصية.",
      "faq.q3": "بأي اللغات أحصل على استشارة؟",
      "faq.a3_html": "يجري التأهيل باللغة الألمانية ويُرافق بدعم لغوي مهني في مجال تقنية اللحام. نقدّم الاستشارة والمعلومات إضافيًا بـ <strong>التركية والروسية والإنجليزية والعربية والفرنسية والإسبانية</strong>.",
      "faq.q4": "هل أحصل في النهاية على شهادة معترف بها؟",
      "faq.a4_html": "نعم. ينتهي التأهيل — حسب الوحدة والتقنية — بـ<strong>امتحان اللحام المعتمد من TÜV</strong>، وهو إثبات تأهيل معترف به في سوق العمل.",
      "faq.q5": "هل تقدّمون حلولًا داخل الشركة أيضًا؟",
      "faq.a5": "نعم، حسب الطلب نصمّم برامج تدريب وامتحان مخصّصة لشركتك — بما في ذلك تقييم كفاءات موظفيك.",
      "kon.eye": "اتصال",
      "kon.h2": "نتطلّع إلى طلبك",
      "kon.lead": "اكتب لنا شخصيًا، باختصار ودون التزام — نردّ خلال 1–2 يوم عمل.",
      "kon.info_eye": "كيف تتواصل معنا",
      "kon.info_sub": "UG (ذات مسؤولية محدودة) · كولونيا، شمال الراين-وستفاليا",
      "kon.l_loc": "الموقع",
      "kon.l_loc_v": "كولونيا · شمال الراين-وستفاليا",
      "kon.l_mail": "البريد الإلكتروني",
      "kon.l_phone": "الهاتف",
      "kon.l_hours": "ساعات العمل",
      "kon.l_hours_v": "الإثنين – الجمعة · 08:00 – 17:00",
      "kon.f_name": "الاسم الأول واسم العائلة",
      "kon.f_name_ph": "محمد علي",
      "kon.f_mail": "البريد الإلكتروني",
      "kon.f_email_ph": "your@address.com",
      "kon.f_phone": "الهاتف",
      "kon.f_phone_ph": "+49 …",
      "kon.f_topic": "أنا مهتم بـ",
      "kon.f_o1": "تأهيل في تقنية اللحام",
      "kon.f_o2": "دعم لغوي مهني",
      "kon.f_o3": "امتحان لحام معتمد من TÜV",
      "kon.f_o4": "تدريب الموظفين",
      "kon.f_o5": "تمويل / Bildungsgutschein",
      "kon.f_o6": "استفسار عام",
      "kon.f_msg": "رسالتك",
      "kon.f_msg_ph": "اخبرنا باختصار عن موضوع طلبك …",
      "kon.f_check_html": "قرأت <a href=\"#\" style=\"text-decoration:underline\">سياسة الخصوصية</a> وأوافق على معالجة بياناتي لمعالجة طلبي.",
      "kon.f_submit": "إرسال الطلب",
      "kon.f_reply": "نردّ خلال 1–2 يوم عمل.",
      "foot.desc": "تأهيل عملي في تقنية اللحام — متجذّر في كولونيا، موجّه نحو سوق العمل.",
      "foot.langs_label": "اللغات المتاحة",
      "foot.h_edu": "التعليم",
      "foot.l_off": "البرامج التعليمية",
      "foot.l_proc": "تقنيات اللحام",
      "foot.l_process": "الخطوات",
      "foot.l_fund": "الخدمة والتمويل",
      "foot.h_comp": "الشركة",
      "foot.l_about": "من نحن",
      "foot.l_faq": "الأسئلة الشائعة",
      "foot.l_contact": "اتصال",
      "foot.l_career": "الوظائف — قريبًا",
      "foot.h_contact": "اتصال",
      "foot.l_loc": "كولونيا · NRW",
      "foot.l_hours": "الإثنين – الجمعة · 08 – 17",
      "foot.copy": "جميع الحقوق محفوظة.",
      "foot.legal_label": "معلومات قانونية",
      "foot.l_imp": "بيانات الناشر",
      "foot.l_pri": "الخصوصية",
      "foot.l_agb": "الشروط",
      "foot.l_cook": "ملفات تعريف الارتباط"
    },
    fr: {
      "rg.feat1_t": "Activation rapide",
      "rg.feat1_p": "Vos données sont examinées et votre accès activé sous 1 à 2 jours ouvrés.",
      "rg.feat2_t": "Conforme RGPD & chiffré SSL",
      "rg.feat2_p": "Vos données sont traitées exclusivement sur des serveurs en Allemagne.",
      "rg.feat3_t": "Accompagnement personnel",
      "rg.feat3_p": "Pour toute question, joignez-nous du lun. au ven. de 08h00 à 17h00 directement au centre de formation.",
      "rg.feat4_t": "Gratuit & sans engagement",
      "rg.feat4_p": "La création du compte est gratuite — sans frais cachés ni contrat.",
      "rg.h.tag": "Créer un compte · conforme RGPD",
      "rg.h.eye": "Inscription",
      "rg.h.h1_html": "Créer un compte — <span class=\"acc\">prêt en quelques étapes.</span>",
      "rg.h.lead": "Choisissez si vous souhaitez vous inscrire en tant que participant ou en tant qu'entreprise. Après l'inscription, nous examinons vos données et activons votre accès sous 1 à 2 jours ouvrés.",
      "rg.tabs_label": "Sélection d'inscription",
      "rg.tab_part": "Participants",
      "rg.tab_comp": "Entreprises",
      "rg.part.intro": "Créez votre compte personnel de participant — pour les supports d'apprentissage, l'emploi du temps et les résultats d'examen.",
      "rg.comp.intro": "Créez un compte entreprise pour votre tableau de bord — gérer collaborateurs, formations et certificats de manière centralisée.",
      "rg.f_first": "Prénom",
      "rg.f_first_ph": "Max",
      "rg.f_last": "Nom",
      "rg.f_last_ph": "Mustermann",
      "rg.f_email": "Adresse e-mail",
      "rg.f_email_ph": "votre@adresse.com",
      "rg.f_company": "Nom de l'entreprise",
      "rg.f_company_ph": "Votre Société SARL",
      "rg.f_contact": "Personne de contact",
      "rg.f_contact_ph": "Maria Mustermann",
      "rg.f_email_comp": "E-mail professionnel",
      "rg.f_email_comp_ph": "contact@entreprise.com",
      "rg.f_phone": "Téléphone (facultatif)",
      "rg.f_pw": "Mot de passe",
      "rg.f_pw_ph": "au moins 8 caractères",
      "rg.f_pw2": "Confirmer le mot de passe",
      "rg.f_pw_show": "Afficher le mot de passe",
      "rg.forgot_lead": "Mot de passe oublié ?",
      "rg.forgot_link": "Demander un lien de réinitialisation",
      "rg.f_agb_html": "J'accepte les <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">CGV</a> et la <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Politique de confidentialité</a>.",
      "rg.f_agb_comp_html": "Nous acceptons les <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">CGV</a>, la <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Politique de confidentialité</a> et l'<a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Accord de traitement des données</a>.",
      "rg.f_submit_part": "Créer un compte participant",
      "rg.f_submit_comp": "Créer un compte entreprise",
      "rg.divider": "ou",
      "rg.login_html": "Déjà inscrit ? <a href=\"login.php\">Aller à la connexion</a>.",
      "rg.login_comp_html": "Déjà inscrit ? <a href=\"login.php\">Aller à la connexion</a> ou <a href=\"kontakt.html\">demander une formation interne sur mesure</a>.",
      "rg.trust_ssl": "Chiffré SSL",
      "rg.trust_dsgvo": "Conforme RGPD",
      "rg.trust_data": "Données en Allemagne",
      "rg.demo_alert": "Le backend d'inscription n'est pas encore connecté.",
      "rg.pw_mismatch": "Les mots de passe ne correspondent pas.",
      "lg.h.tag": "Espace protégé · conforme RGPD",
      "lg.h.eye": "Espace client",
      "lg.h.h1_html": "Bienvenue à nouveau — <span class=\"acc\">dans votre espace protégé.</span>",
      "lg.h.lead": "Connectez-vous avec vos identifiants. Nous proposons des accès séparés pour les participants et les entreprises — choisissez la zone adaptée ci-dessous.",
      "lg.tabs_label": "Sélection de connexion",
      "lg.tab_part": "Participants",
      "lg.tab_comp": "Entreprises",
      "lg.part.intro": "Accès aux supports d'apprentissage, à l'emploi du temps, aux résultats d'examen et à votre progression personnelle.",
      "lg.comp.intro": "Accès au tableau de bord entreprise : gérer les collaborateurs, réserver des formations, récupérer les certificats.",
      "lg.f_email": "Adresse e-mail",
      "lg.f_email_ph": "votre@adresse.com",
      "lg.f_email_comp": "E-mail professionnel",
      "lg.f_email_comp_ph": "contact@entreprise.com",
      "lg.f_pw": "Mot de passe",
      "lg.f_pw_show": "Afficher le mot de passe",
      "lg.f_remember": "Rester connecté",
      "lg.f_forgot": "Mot de passe oublié ?",
      "lg.f_submit_part": "Se connecter en tant que participant",
      "lg.f_submit_comp": "Se connecter en tant qu'entreprise",
      "lg.divider": "ou",
      "lg.register_html": "Pas encore de compte ? <a href=\"register.php\">Créer un compte</a> ou <a href=\"kontakt.html\">demander un conseil</a>.",
      "lg.register_comp_html": "Pas encore d'accès entreprise ? <a href=\"register.php\">Créer un compte</a> ou <a href=\"kontakt.html\">demander une formation interne</a>.",
      "lg.trust_ssl": "Chiffré SSL",
      "lg.trust_dsgvo": "Conforme RGPD",
      "lg.trust_data": "Données en Allemagne",
      "lg.demo_alert": "Le backend de connexion n'est pas encore connecté.",
      "nav.login": "Espace client",
      "mega.verf.l3b": "Contrôle non destructif",
      "mega.ang.h1": "Publics cibles",
      "mega.ang.l3a": "Format et services",
      "mega.verf.h1": "Procédés et examen",
      "mega.ang.s3a": "Plein · Partiel · Inclus",
      "mega.ang.l2c": "Soudage MAG",
      "mega.ang.s1b": "Formation continue & en interne",
      "mega.ang.l1b": "Pour entreprises",
      "mega.verf.l2a": "Positions de soudage",
      "mega.ang.l1a": "Pour demandeurs d'emploi",
      "mega.verf.l2b": "Matériaux",
      "mega.verf.s2b": "Acier · Inox · Aluminium · Cuivre",
      "mega.verf.s1e": "Analyse des compétences",
      "mega.verf.l1b": "Soudage MAG",
      "mega.ang.l2d": "Soudage TIG",
      "mega.ang.h2": "Programmes en détail",
      "mega.verf.l1a": "Arc électrique (EE)",
      "mega.ang.s1a": "Qualification avec financement",
      "mega.verf.s3a": "EPI selon DGUV",
      "mega.verf.l1e": "Évaluation des compétences",
      "mega.ang.l3c": "Conseil gratuit",
      "mega.verf.l3a": "Équipement de protection individuelle",
      "mega.verf.h3": "Qualité et sécurité",
      "mega.ang.l2e": "Préparation examen TÜV",
      "mega.ang.l2f": "Soutien linguistique professionnel",
      "mega.ang.l2a": "Fondamentaux soudage",
      "mega.ang.s3c": "Réponse sous 1–2 jours ouvrés",
      "mega.verf.l2c": "Gaz de protection",
      "mega.ang.l1c": "Qui en bénéficie ?",
      "mega.ang.h3": "Pratique",
      "mega.verf.s1d": "Qualification reconnue",
      "mega.verf.l1d": "Examen soudure TÜV",
      "mega.ang.l2b": "Arc électrique (EE)",
      "mega.ang.s1c": "6 situations types",
      "mega.ang.s3b": "Ce que vous devez apporter",
      "mega.ang.l3b": "Conditions",
      "mega.verf.l1c": "Soudage TIG",
      "mega.verf.h2": "Fondamentaux techniques",
      "skip": "Aller au contenu",
      "util.bar_label": "Barre de service",
      "util.loc": "Cologne · Rhénanie-du-Nord-Westphalie",
      "util.hours": "Lun. – Ven. · 08:00 – 17:00",
      "util.lang_label": "Choisir la langue",
      "nav.main_label": "Navigation principale",
      "nav.menu_open": "Ouvrir le menu",
      "nav.menu_close": "Fermer le menu",
      "nav.edu": "Formations",
      "nav.edu_job": "Pour les demandeurs d'emploi",
      "nav.edu_job_sub": "Qualification avec financement",
      "nav.edu_comp": "Pour les entreprises",
      "nav.edu_comp_sub": "Formation continue & en interne",
      "nav.proc": "Procédés de soudage",
      "nav.proc_sub": "EE · MAG · TIG",
      "nav.process": "Déroulement",
      "nav.fund": "Financement",
      "nav.about": "À propos",
      "nav.faq": "FAQ",
      "nav.cta": "Demander un conseil",
      "brand.name": "BildungsCenter Cologne",
      "brand.sub": "UG (responsabilité limitée)",
      "brand.aria": "BC BildungsCenter Cologne – Accueil",
      "hero.eye": "Centre de formation · fondé 2026 · Cologne",
      "hero.h1_html": "Qualification en soudage — pratique, modulaire, <span class=\"acc\">certifiée.</span>",
      "hero.lead_html": "BC BildungsCenter Cologne forme des participants adultes pour le marché du travail — avec des cours modulaires de soudage, un accompagnement linguistique professionnel et l'<strong>examen de soudure agréé TÜV</strong>. Financement via l'Agentur für Arbeit et le Jobcenter possible.",
      "hero.cta1": "Conseil gratuit",
      "hero.cta2": "Voir les formations",
      "hero.facts_label": "Données clés",
      "hero.f1_k": "Examen",
      "hero.f1_v": "Examen de soudure agréé TÜV",
      "hero.f2_k": "Financement",
      "hero.f2_v": "Bildungsgutschein & AVGS",
      "hero.f3_k": "Procédés",
      "hero.f4_k": "Langues",
      "hero.visual_alt": "Cordon de soudure avec arc électrique et étincelles entre deux plaques d'acier",
      "hero.cap_seam_html": "<b>Soudure bout à bout</b> · Soudage MAG",
      "hero.cap_loc_html": "BC&nbsp;·&nbsp;Cologne",
      "trust.bar_label": "Partenaires de financement et certifications",
      "trust.label": "Financement & Reconnaissance",
      "trust.tuv": "Agréé TÜV",
      "trust.azav": "Conforme AZAV",
      "trust.voucher": "Bildungsgutschein",
      "trust.jobcenter": "Agentur für Arbeit / Jobcenter",
      "ang.eye": "Formations",
      "ang.h2_html": "Pour les demandeurs d'emploi.<br/>Pour les entreprises.",
      "ang.lead": "Nous concevons nos qualifications selon des situations de vie concrètes et des exigences opérationnelles — pratique, transférable et avec un lien réel avec le marché du travail.",
      "ang.meta": "Deux voies · un objectif",
      "ang.c1.num": "01 · Particuliers",
      "ang.c1.title": "Pour les demandeurs d'emploi",
      "ang.c1.sub": "Une nouvelle perspective professionnelle par le soudage.",
      "ang.c1.p": "Nous vous qualifions de manière modulaire et pratique pour entrer ou revenir sur le marché du travail — avec un accompagnement technique, linguistique et personnel.",
      "ang.c1.pill1": "Éligible au financement",
      "ang.c1.pill2": "Structure modulaire",
      "ang.c1.pill3": "Avec soutien linguistique",
      "ang.c1.li1": "Qualification modulaire en soudage",
      "ang.c1.li2": "Soutien linguistique professionnel en soudage",
      "ang.c1.li3": "Accompagnement individuel & orientation pratique",
      "ang.c1.li4": "Financement via Agentur für Arbeit ou Jobcenter",
      "ang.c1.cta": "Demander un conseil",
      "ang.c1.more": "Programmes en détail",
      "ang.c2.num": "02 · Entreprises",
      "ang.c2.title": "Pour les entreprises",
      "ang.c2.sub": "Qualifier les compétences, sécuriser le savoir-faire.",
      "ang.c2.p": "Nous accompagnons votre entreprise par une formation ciblée en soudage pour vos collaborateurs — examen et évaluation des compétences inclus.",
      "ang.c2.pill1": "Examen TÜV",
      "ang.c2.pill2": "En interne possible",
      "ang.c2.pill3": "Évaluation incluse",
      "ang.c2.li1": "Formation continue en soudage pour collaborateurs",
      "ang.c2.li2": "Examen de soudure agréé TÜV",
      "ang.c2.li3": "Évaluation experte des compétences en soudage",
      "ang.c2.li4": "Solutions internes sur mesure sur demande",
      "ang.c2.cta": "Demander une offre",
      "ang.c2.more": "Service & Financement",
      "ang.note_html": "<strong>Vous n'êtes pas sûr du parcours qui vous convient ?</strong> Nous vous conseillons gratuitement et sans engagement — en allemand et dans six autres langues.",
      "ang.note_cta": "Conseil gratuit",
      "verf.eye": "Gamme de services",
      "verf.h2": "Procédés de soudage recherchés sur le marché du travail",
      "verf.lead": "Nos contenus allient bases théoriques, exercices pratiques et compétences pertinentes — fondés, transférables et orientés vers l'examen.",
      "verf.s1.title": "Soudage à l'arc électrique (EE)",
      "verf.s1.p": "Procédé classique avec électrodes enrobées — flexible et polyvalent.",
      "verf.s2.title": "Soudage MAG",
      "verf.s2.p": "Procédé économique pour aciers non alliés et faiblement alliés en industrie.",
      "verf.s3.title": "Soudage TIG (WIG)",
      "verf.s3.p": "Soudures de haute qualité pour matériaux exigeants comme l'inox et l'aluminium.",
      "verf.s4.label": "Soutien linguistique · DaZ",
      "verf.s4.title": "Soutien linguistique professionnel",
      "verf.s4.p": "Langage technique du soudage — compréhensible, applicable, éprouvé au quotidien.",
      "verf.s5.label": "Examen · TÜV",
      "verf.s5.title": "Examen de soudure agréé TÜV",
      "verf.s5.p": "Qualification reconnue — un avantage clair sur le marché du travail.",
      "verf.s6.label": "Évaluation",
      "verf.s6.title": "Évaluation des compétences",
      "verf.s6.p": "Évaluation experte de vos compétences en soudage et domaines de développement.",
      "verf.more": "En savoir plus",
      "abl.eye": "Comment ça marche",
      "abl.h2": "Quatre étapes vers une qualification reconnue",
      "abl.lead": "Du premier conseil à l'examen réussi — nous vous accompagnons à chaque étape de votre qualification.",
      "abl.s1.h": "Conseil",
      "abl.s1.p": "Entretien personnel, analyse de situation et clarification du financement.",
      "abl.s2.h": "Qualification",
      "abl.s2.p": "Soudage modulaire avec théorie, pratique et soutien linguistique professionnel.",
      "abl.s3.h": "Examen",
      "abl.s3.p": "Examen de soudure agréé TÜV — votre qualification reconnue.",
      "abl.s4.h": "Transition",
      "abl.s4.p": "Accompagnement ciblé vers l'emploi ou la spécialisation.",
      "fund.eye": "Service & Financement",
      "fund.h3": "Votre formation est financée.",
      "fund.p_html": "Nous vérifions avec vous la forme de financement adaptée — par ex. <strong>Bildungsgutschein</strong> ou <strong>AVGS</strong> de l'Agentur für Arbeit ou du Jobcenter. Dans de nombreux cas, vous ne payez <strong>aucune participation</strong>.",
      "fund.p1": "Bildungsgutschein",
      "fund.p2": "AVGS",
      "fund.p3": "Agentur für Arbeit",
      "fund.p4": "Jobcenter",
      "fund.p5": "Conforme AZAV",
      "fund.cta": "Vérifier l'éligibilité",
      "ueb.visual_alt": "Représentation symbolique : centre de formation Cologne",
      "ueb.s1_l": "Année de fondation",
      "ueb.s2_l": "Procédés",
      "ueb.s3_l": "Langues",
      "ueb.eye": "À propos",
      "ueb.h2": "Ancré à Cologne. Orienté vers le marché du travail.",
      "ueb.p1_html": "<strong>BC BildungsCenter Cologne UG (responsabilité limitée)</strong> a été fondée en 2026 — portée par la conviction que la formation professionnelle ouvre des perspectives, renforce les capacités individuelles et crée la base d'un avenir professionnel durable.",
      "ueb.p2_html": "Nous alignons nos qualifications sur les exigences du marché du travail et les développements techniques et technologiques actuels. Une attention particulière est portée aux métiers industriels-techniques, notamment au <strong>soudage</strong>.",
      "ueb.li1_html": "<strong>Qualité certifiée.</strong> Nous suivons des standards clairs et reconnus.",
      "ueb.li2_html": "<strong>Proximité pratique.</strong> Apprendre en situations réelles — pas dans les livres.",
      "ueb.li3_html": "<strong>Accompagnement individuel.</strong> Technique, linguistique et personnel — adapté à votre rythme.",
      "ueb.li4_html": "<strong>Mise en réseau.</strong> Compétence par de solides partenaires économiques et éducatifs.",
      "ueb.cta1": "Nous contacter",
      "ueb.cta2": "Nos procédés",
      "faq.eye": "Questions fréquentes",
      "faq.h2": "Réponses à vos principales questions",
      "faq.lead": "Vous ne trouvez pas votre réponse ? Nous répondons volontiers en personne.",
      "faq.q1": "Qui peut participer à une qualification ?",
      "faq.a1": "Nos offres s'adressent à des participants adultes — particulièrement aux demandeurs d'emploi visant une réorientation dans le domaine industriel-technique, ainsi qu'aux entreprises souhaitant qualifier leurs collaborateurs.",
      "faq.q2": "Les frais de la qualification sont-ils financés ?",
      "faq.a2_html": "Un financement via l'<strong>Agentur für Arbeit</strong> ou le <strong>Jobcenter</strong> est possible — par exemple via Bildungsgutschein ou AVGS. Nous vérifions ensemble la forme de soutien adaptée. Souvent, aucun frais propre n'est à votre charge.",
      "faq.q3": "Dans quelles langues puis-je recevoir un conseil ?",
      "faq.a3_html": "La qualification se déroule en allemand et est accompagnée d'un soutien linguistique professionnel en soudage. Le conseil et l'information sont également disponibles en <strong>turc, russe, anglais, arabe, français et espagnol</strong>.",
      "faq.q4": "Recevrai-je un certificat reconnu à la fin ?",
      "faq.a4_html": "Oui. Selon le module et le procédé, la qualification se termine par l'<strong>examen de soudure agréé TÜV</strong>, une qualification reconnue sur le marché du travail.",
      "faq.q5": "Proposez-vous des solutions internes pour les entreprises ?",
      "faq.a5": "Oui, sur demande nous concevons des programmes de formation et d'examen sur mesure — incluant l'évaluation des compétences de vos collaborateurs.",
      "kon.eye": "Contact",
      "kon.h2": "Nous attendons votre demande",
      "kon.lead": "Écrivez-nous personnellement, brièvement et sans engagement — nous répondons sous 1–2 jours ouvrés.",
      "kon.info_eye": "Comment nous joindre",
      "kon.info_sub": "UG (responsabilité limitée) · Cologne, Rhénanie-du-Nord-Westphalie",
      "kon.l_loc": "Lieu",
      "kon.l_loc_v": "Cologne · Rhénanie-du-Nord-Westphalie",
      "kon.l_mail": "E-mail",
      "kon.l_phone": "Téléphone",
      "kon.l_hours": "Horaires",
      "kon.l_hours_v": "Lun. – Ven. · 08:00 – 17:00",
      "kon.f_name": "Prénom et nom",
      "kon.f_name_ph": "Jean Dupont",
      "kon.f_mail": "E-mail",
      "kon.f_email_ph": "votre@adresse.fr",
      "kon.f_phone": "Téléphone",
      "kon.f_phone_ph": "+49 …",
      "kon.f_topic": "Je suis intéressé(e) par",
      "kon.f_o1": "Qualification en soudage",
      "kon.f_o2": "Soutien linguistique professionnel",
      "kon.f_o3": "Examen de soudure agréé TÜV",
      "kon.f_o4": "Formation pour collaborateurs",
      "kon.f_o5": "Financement / Bildungsgutschein",
      "kon.f_o6": "Demande générale",
      "kon.f_msg": "Votre message",
      "kon.f_msg_ph": "Dites-nous brièvement de quoi il s'agit …",
      "kon.f_check_html": "J'ai lu la <a href=\"#\" style=\"text-decoration:underline\">politique de confidentialité</a> et consens au traitement de mes données pour le traitement de ma demande.",
      "kon.f_submit": "Envoyer la demande",
      "kon.f_reply": "Nous répondons sous 1–2 jours ouvrés.",
      "foot.desc": "Qualification pratique en soudage — ancrée à Cologne, orientée vers le marché du travail.",
      "foot.langs_label": "Langues disponibles",
      "foot.h_edu": "Formation",
      "foot.l_off": "Formations",
      "foot.l_proc": "Procédés de soudage",
      "foot.l_process": "Déroulement",
      "foot.l_fund": "Service & Financement",
      "foot.h_comp": "Entreprise",
      "foot.l_about": "À propos",
      "foot.l_faq": "FAQ",
      "foot.l_contact": "Contact",
      "foot.l_career": "Carrières — bientôt",
      "foot.h_contact": "Contact",
      "foot.l_loc": "Cologne · NRW",
      "foot.l_hours": "Lun. – Ven. · 08 – 17",
      "foot.copy": "Tous droits réservés.",
      "foot.legal_label": "Mentions légales",
      "foot.l_imp": "Mentions légales",
      "foot.l_pri": "Confidentialité",
      "foot.l_agb": "CGV",
      "foot.l_cook": "Cookies"
    },
    es: {
      "rg.feat1_t": "Activación rápida",
      "rg.feat1_p": "Sus datos se revisan y su acceso se activa en 1–2 días laborables.",
      "rg.feat2_t": "Conforme al RGPD y cifrado SSL",
      "rg.feat2_p": "Sus datos se procesan exclusivamente en servidores en Alemania.",
      "rg.feat3_t": "Acompañamiento personal",
      "rg.feat3_p": "Para cualquier consulta puede contactarnos de lun. a vie. de 08:00 a 17:00 directamente en el centro de formación.",
      "rg.feat4_t": "Gratis y sin compromiso",
      "rg.feat4_p": "La creación de la cuenta en sí es gratuita — sin tarifas ocultas ni contratos.",
      "rg.h.tag": "Crear cuenta · conforme al RGPD",
      "rg.h.eye": "Registro",
      "rg.h.h1_html": "Crear cuenta — <span class=\"acc\">listo en pocos pasos.</span>",
      "rg.h.lead": "Elija si desea registrarse como participante o como empresa. Tras el registro revisamos sus datos y activamos su acceso en 1–2 días laborables.",
      "rg.tabs_label": "Selección de registro",
      "rg.tab_part": "Participantes",
      "rg.tab_comp": "Empresas",
      "rg.part.intro": "Cree su cuenta personal de participante — para materiales de aprendizaje, horario y resultados de exámenes.",
      "rg.comp.intro": "Cree una cuenta de empresa para su panel — gestione empleados, formaciones y certificados de forma centralizada.",
      "rg.f_first": "Nombre",
      "rg.f_first_ph": "Max",
      "rg.f_last": "Apellido",
      "rg.f_last_ph": "Mustermann",
      "rg.f_email": "Correo electrónico",
      "rg.f_email_ph": "su@direccion.com",
      "rg.f_company": "Nombre de la empresa",
      "rg.f_company_ph": "Su Empresa S.L.",
      "rg.f_contact": "Persona de contacto",
      "rg.f_contact_ph": "Maria Mustermann",
      "rg.f_email_comp": "Correo corporativo",
      "rg.f_email_comp_ph": "contacto@empresa.com",
      "rg.f_phone": "Teléfono (opcional)",
      "rg.f_pw": "Contraseña",
      "rg.f_pw_ph": "mínimo 8 caracteres",
      "rg.f_pw2": "Confirmar contraseña",
      "rg.f_pw_show": "Mostrar contraseña",
      "rg.forgot_lead": "¿Olvidó su contraseña?",
      "rg.forgot_link": "Solicitar enlace de restablecimiento",
      "rg.f_agb_html": "Acepto las <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Condiciones</a> y la <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Política de Privacidad</a>.",
      "rg.f_agb_comp_html": "Aceptamos las <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Condiciones</a>, la <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Política de Privacidad</a> y el <a href=\"#\" style=\"color:var(--primary);text-decoration:underline\">Acuerdo de Tratamiento de Datos</a>.",
      "rg.f_submit_part": "Crear cuenta de participante",
      "rg.f_submit_comp": "Crear cuenta de empresa",
      "rg.divider": "o",
      "rg.login_html": "¿Ya está registrado? <a href=\"login.php\">Ir al acceso</a>.",
      "rg.login_comp_html": "¿Ya está registrado? <a href=\"login.php\">Ir al acceso</a> o <a href=\"kontakt.html\">solicitar formación in-company personalizada</a>.",
      "rg.trust_ssl": "Cifrado SSL",
      "rg.trust_dsgvo": "Conforme al RGPD",
      "rg.trust_data": "Datos en Alemania",
      "rg.demo_alert": "El backend de registro aún no está conectado.",
      "rg.pw_mismatch": "Las contraseñas no coinciden.",
      "lg.h.tag": "Área protegida · conforme al RGPD",
      "lg.h.eye": "Acceso clientes",
      "lg.h.h1_html": "Bienvenido de nuevo — <span class=\"acc\">a su área protegida.</span>",
      "lg.h.lead": "Inicie sesión con sus credenciales. Ofrecemos accesos separados para participantes y empresas — elija el área adecuada abajo.",
      "lg.tabs_label": "Selección de acceso",
      "lg.tab_part": "Participantes",
      "lg.tab_comp": "Empresas",
      "lg.part.intro": "Acceso a materiales de aprendizaje, horario, resultados de exámenes y progreso personal de aprendizaje.",
      "lg.comp.intro": "Acceso al panel de empresa: gestionar empleados, reservar formaciones, obtener certificados.",
      "lg.f_email": "Correo electrónico",
      "lg.f_email_ph": "su@direccion.com",
      "lg.f_email_comp": "Correo corporativo",
      "lg.f_email_comp_ph": "contacto@empresa.com",
      "lg.f_pw": "Contraseña",
      "lg.f_pw_show": "Mostrar contraseña",
      "lg.f_remember": "Mantener sesión iniciada",
      "lg.f_forgot": "¿Olvidó su contraseña?",
      "lg.f_submit_part": "Iniciar sesión como participante",
      "lg.f_submit_comp": "Iniciar sesión como empresa",
      "lg.divider": "o",
      "lg.register_html": "¿Aún no tiene cuenta? <a href=\"register.php\">Crear cuenta</a> o <a href=\"kontakt.html\">solicitar asesoramiento</a>.",
      "lg.register_comp_html": "¿Aún no tiene acceso de empresa? <a href=\"register.php\">Crear cuenta</a> o <a href=\"kontakt.html\">solicitar formación in-company</a>.",
      "lg.trust_ssl": "Cifrado SSL",
      "lg.trust_dsgvo": "Conforme al RGPD",
      "lg.trust_data": "Datos en Alemania",
      "lg.demo_alert": "El backend de inicio de sesión aún no está conectado.",
      "nav.login": "Acceso clientes",
      "mega.verf.l3b": "Ensayos no destructivos",
      "mega.ang.h1": "Públicos objetivo",
      "mega.ang.l3a": "Formato y servicios",
      "mega.verf.h1": "Procesos y examen",
      "mega.ang.s3a": "Completa · Parcial · Incluido",
      "mega.ang.l2c": "Soldadura MAG",
      "mega.ang.s1b": "Formación continua e in-house",
      "mega.ang.l1b": "Para empresas",
      "mega.verf.l2a": "Posiciones de soldadura",
      "mega.ang.l1a": "Para personas en búsqueda",
      "mega.verf.l2b": "Materiales",
      "mega.verf.s2b": "Acero · Inox · Aluminio · Cobre",
      "mega.verf.s1e": "Análisis de habilidades",
      "mega.verf.l1b": "Soldadura MAG",
      "mega.ang.l2d": "Soldadura TIG",
      "mega.ang.h2": "Programas en detalle",
      "mega.verf.l1a": "Arco manual (SMAW)",
      "mega.ang.s1a": "Cualificación con financiación",
      "mega.verf.s3a": "EPI según DGUV",
      "mega.verf.l1e": "Evaluación de competencias",
      "mega.ang.l3c": "Asesoramiento gratuito",
      "mega.verf.l3a": "Equipo de protección individual",
      "mega.verf.h3": "Calidad y seguridad",
      "mega.ang.l2e": "Preparación examen TÜV",
      "mega.ang.l2f": "Apoyo lingüístico profesional",
      "mega.ang.l2a": "Fundamentos soldadura",
      "mega.ang.s3c": "Respuesta en 1–2 días laborables",
      "mega.verf.l2c": "Gases de protección",
      "mega.ang.l1c": "¿Quién se beneficia?",
      "mega.ang.h3": "Práctico",
      "mega.verf.s1d": "Cualificación reconocida",
      "mega.verf.l1d": "Examen soldadura TÜV",
      "mega.ang.l2b": "Arco manual (SMAW)",
      "mega.ang.s1c": "6 situaciones típicas",
      "mega.ang.s3b": "Lo que debe traer",
      "mega.ang.l3b": "Requisitos",
      "mega.verf.l1c": "Soldadura TIG",
      "mega.verf.h2": "Fundamentos técnicos",
      "skip": "Saltar al contenido",
      "util.bar_label": "Barra de servicio",
      "util.loc": "Colonia · Renania del Norte-Westfalia",
      "util.hours": "Lun. – Vie. · 08:00 – 17:00",
      "util.lang_label": "Seleccionar idioma",
      "nav.main_label": "Navegación principal",
      "nav.menu_open": "Abrir menú",
      "nav.menu_close": "Cerrar menú",
      "nav.edu": "Formaciones",
      "nav.edu_job": "Para personas en búsqueda de empleo",
      "nav.edu_job_sub": "Cualificación con financiación",
      "nav.edu_comp": "Para empresas",
      "nav.edu_comp_sub": "Formación continua e in-house",
      "nav.proc": "Procesos de soldadura",
      "nav.proc_sub": "SMAW · MAG · TIG",
      "nav.process": "Proceso",
      "nav.fund": "Financiación",
      "nav.about": "Sobre nosotros",
      "nav.faq": "Preguntas",
      "nav.cta": "Solicitar asesoramiento",
      "brand.name": "BildungsCenter Cologne",
      "brand.sub": "UG (responsabilidad limitada)",
      "brand.aria": "BC BildungsCenter Cologne – Inicio",
      "hero.eye": "Centro de formación · fundado 2026 · Colonia",
      "hero.h1_html": "Cualificación en soldadura — práctica, modular, <span class=\"acc\">certificada.</span>",
      "hero.lead_html": "BC BildungsCenter Cologne forma a participantes adultos para el mercado laboral — con cursos modulares de soldadura, apoyo lingüístico profesional y el <strong>examen de soldadura certificado por TÜV</strong>. Financiación a través de la Agentur für Arbeit y el Jobcenter posible.",
      "hero.cta1": "Asesoramiento gratuito",
      "hero.cta2": "Ver formaciones",
      "hero.facts_label": "Datos clave",
      "hero.f1_k": "Examen",
      "hero.f1_v": "Examen de soldadura certificado por TÜV",
      "hero.f2_k": "Financiación",
      "hero.f2_v": "Bildungsgutschein & AVGS",
      "hero.f3_k": "Procesos",
      "hero.f4_k": "Idiomas",
      "hero.visual_alt": "Cordón de soldadura con arco y chispas entre dos placas de acero",
      "hero.cap_seam_html": "<b>Soldadura a tope</b> · Soldadura MAG",
      "hero.cap_loc_html": "BC&nbsp;·&nbsp;Colonia",
      "trust.bar_label": "Socios de financiación y certificaciones",
      "trust.label": "Financiación y Reconocimiento",
      "trust.tuv": "Certificado TÜV",
      "trust.azav": "Conforme a AZAV",
      "trust.voucher": "Bildungsgutschein",
      "trust.jobcenter": "Agentur für Arbeit / Jobcenter",
      "ang.eye": "Formaciones",
      "ang.h2_html": "Para quienes buscan empleo.<br/>Para empresas.",
      "ang.lead": "Diseñamos nuestras cualificaciones según situaciones concretas y necesidades operativas — práctico, transferible y con conexión real al mercado laboral.",
      "ang.meta": "Dos caminos · un objetivo",
      "ang.c1.num": "01 · Particulares",
      "ang.c1.title": "Para personas en búsqueda de empleo",
      "ang.c1.sub": "Nueva perspectiva profesional con la soldadura.",
      "ang.c1.p": "Le cualificamos de forma modular y práctica para entrar o reincorporarse al mercado laboral — con acompañamiento técnico, lingüístico y personal.",
      "ang.c1.pill1": "Apta para financiación",
      "ang.c1.pill2": "Estructura modular",
      "ang.c1.pill3": "Con apoyo lingüístico",
      "ang.c1.li1": "Cualificación modular en soldadura",
      "ang.c1.li2": "Apoyo lingüístico profesional en soldadura",
      "ang.c1.li3": "Acompañamiento individual y enfoque práctico",
      "ang.c1.li4": "Financiación vía Agentur für Arbeit o Jobcenter",
      "ang.c1.cta": "Obtener asesoramiento",
      "ang.c1.more": "Programas en detalle",
      "ang.c2.num": "02 · Empresas",
      "ang.c2.title": "Para empresas",
      "ang.c2.sub": "Cualifique a sus profesionales, asegure las competencias.",
      "ang.c2.p": "Apoyamos a su empresa con formación específica en soldadura para sus empleados — incluyendo examen y evaluación de competencias.",
      "ang.c2.pill1": "Examen TÜV",
      "ang.c2.pill2": "In-house posible",
      "ang.c2.pill3": "Evaluación incluida",
      "ang.c2.li1": "Formación en soldadura para empleados",
      "ang.c2.li2": "Examen de soldadura certificado por TÜV",
      "ang.c2.li3": "Evaluación experta de competencias en soldadura",
      "ang.c2.li4": "Soluciones in-house personalizadas bajo petición",
      "ang.c2.cta": "Solicitar oferta",
      "ang.c2.more": "Servicio y Financiación",
      "ang.note_html": "<strong>¿No está seguro de qué camino le conviene?</strong> Le asesoramos de forma gratuita y sin compromiso — en alemán y en seis idiomas más.",
      "ang.note_cta": "Asesoramiento gratuito",
      "verf.eye": "Gama de servicios",
      "verf.h2": "Procesos de soldadura demandados en el mercado laboral",
      "verf.lead": "Nuestros contenidos combinan fundamentos teóricos, ejercicios prácticos y competencias relevantes para el trabajo — sólidos, transferibles y orientados al examen.",
      "verf.s1.title": "Soldadura manual por arco (SMAW)",
      "verf.s1.p": "Proceso clásico con electrodos revestidos — flexible y versátil.",
      "verf.s2.title": "Soldadura MAG",
      "verf.s2.p": "Proceso económico para aceros no aleados y de baja aleación en la industria.",
      "verf.s3.title": "Soldadura TIG (WIG)",
      "verf.s3.p": "Cordones de alta calidad para materiales exigentes como acero inoxidable y aluminio.",
      "verf.s4.label": "Apoyo lingüístico · DaZ",
      "verf.s4.title": "Apoyo lingüístico profesional",
      "verf.s4.p": "Lenguaje técnico de la soldadura — comprensible, aplicable y probado en el día a día.",
      "verf.s5.label": "Examen · TÜV",
      "verf.s5.title": "Examen de soldadura certificado por TÜV",
      "verf.s5.p": "Acreditación reconocida — una ventaja clara en el mercado laboral.",
      "verf.s6.label": "Evaluación",
      "verf.s6.title": "Evaluación de competencias",
      "verf.s6.p": "Evaluación experta de sus habilidades en soldadura y áreas de desarrollo.",
      "verf.more": "Saber más",
      "abl.eye": "Cómo funciona",
      "abl.h2": "En cuatro pasos a una cualificación reconocida",
      "abl.lead": "Desde el primer asesoramiento hasta el examen exitoso — le acompañamos de forma fiable en cada etapa.",
      "abl.s1.h": "Asesoramiento",
      "abl.s1.p": "Conversación personal, análisis de situación y aclaración de la financiación.",
      "abl.s2.h": "Cualificación",
      "abl.s2.p": "Soldadura modular con teoría, práctica y apoyo lingüístico profesional.",
      "abl.s3.h": "Examen",
      "abl.s3.p": "Examen de soldadura certificado por TÜV — su acreditación reconocida.",
      "abl.s4.h": "Transición",
      "abl.s4.p": "Acompañamiento específico hacia el empleo o la especialización.",
      "fund.eye": "Servicio y Financiación",
      "fund.h3": "Su formación está financiada.",
      "fund.p_html": "Comprobamos junto con usted qué forma de financiación le conviene — p. ej. <strong>Bildungsgutschein</strong> o <strong>AVGS</strong> de la Agentur für Arbeit o el Jobcenter. En muchos casos no paga <strong>ninguna aportación propia</strong>.",
      "fund.p1": "Bildungsgutschein",
      "fund.p2": "AVGS",
      "fund.p3": "Agentur für Arbeit",
      "fund.p4": "Jobcenter",
      "fund.p5": "Conforme a AZAV",
      "fund.cta": "Comprobar financiación",
      "ueb.visual_alt": "Representación simbólica: centro de formación Colonia",
      "ueb.s1_l": "Año de fundación",
      "ueb.s2_l": "Procesos",
      "ueb.s3_l": "Idiomas",
      "ueb.eye": "Sobre nosotros",
      "ueb.h2": "Arraigados en Colonia. Orientados al mercado laboral.",
      "ueb.p1_html": "<strong>BC BildungsCenter Cologne UG (responsabilidad limitada)</strong> se fundó en 2026 — guiada por la convicción de que la formación profesional abre perspectivas, fortalece capacidades individuales y crea la base para un futuro profesional sostenible.",
      "ueb.p2_html": "Orientamos nuestras cualificaciones de forma constante a las exigencias del mercado laboral y a los desarrollos técnicos y tecnológicos actuales. Un enfoque especial recae en las profesiones industriales-técnicas, en particular en la <strong>soldadura</strong>.",
      "ueb.li1_html": "<strong>Calidad certificada.</strong> Seguimos estándares claros y reconocidos de la formación profesional.",
      "ueb.li2_html": "<strong>Proximidad práctica.</strong> Aprender en situaciones reales — no en el libro.",
      "ueb.li3_html": "<strong>Apoyo individual.</strong> Técnico, lingüístico y personal — adaptado a su ritmo.",
      "ueb.li4_html": "<strong>Conexión en red.</strong> Competencia mediante socios sólidos de la economía y la educación.",
      "ueb.cta1": "Contactar",
      "ueb.cta2": "Nuestros procesos",
      "faq.eye": "Preguntas frecuentes",
      "faq.h2": "Respuestas a sus preguntas más importantes",
      "faq.lead": "¿No encuentra su respuesta? Respondemos con gusto personalmente.",
      "faq.q1": "¿Quién puede participar en una cualificación?",
      "faq.a1": "Nuestras ofertas se dirigen a participantes adultos — especialmente a personas en búsqueda de empleo que buscan una reorientación profesional en el ámbito industrial-técnico, así como a empresas que desean cualificar a sus empleados.",
      "faq.q2": "¿Se financian los costes de la cualificación?",
      "faq.a2_html": "Es posible una financiación a través de la <strong>Agentur für Arbeit</strong> o el <strong>Jobcenter</strong> — p. ej. mediante Bildungsgutschein o AVGS. Comprobamos junto con usted qué forma de apoyo es aplicable. En muchos casos no tiene costes propios.",
      "faq.q3": "¿En qué idiomas puedo recibir asesoramiento?",
      "faq.a3_html": "La cualificación se realiza en alemán y se complementa con apoyo lingüístico profesional en el ámbito de la soldadura. Asesoramiento e información están además disponibles en <strong>turco, ruso, inglés, árabe, francés y español</strong>.",
      "faq.q4": "¿Recibiré un certificado reconocido al final?",
      "faq.a4_html": "Sí. Según módulo y proceso, la cualificación concluye con el <strong>examen de soldadura certificado por TÜV</strong>, una acreditación reconocida en el mercado laboral.",
      "faq.q5": "¿Ofrecen también soluciones in-house para empresas?",
      "faq.a5": "Sí, bajo petición diseñamos programas de formación y examen a medida para su empresa — incluyendo la evaluación de competencias de sus empleados.",
      "kon.eye": "Contacto",
      "kon.h2": "Esperamos su consulta",
      "kon.lead": "Escríbanos personalmente, breve y sin compromiso — respondemos en 1–2 días laborables.",
      "kon.info_eye": "Cómo contactarnos",
      "kon.info_sub": "UG (responsabilidad limitada) · Colonia, Renania del Norte-Westfalia",
      "kon.l_loc": "Ubicación",
      "kon.l_loc_v": "Colonia · Renania del Norte-Westfalia",
      "kon.l_mail": "Correo",
      "kon.l_phone": "Teléfono",
      "kon.l_hours": "Horario",
      "kon.l_hours_v": "Lun. – Vie. · 08:00 – 17:00",
      "kon.f_name": "Nombre y apellido",
      "kon.f_name_ph": "Juan Pérez",
      "kon.f_mail": "Correo",
      "kon.f_email_ph": "su@direccion.es",
      "kon.f_phone": "Teléfono",
      "kon.f_phone_ph": "+49 …",
      "kon.f_topic": "Me interesa",
      "kon.f_o1": "Cualificación en soldadura",
      "kon.f_o2": "Apoyo lingüístico profesional",
      "kon.f_o3": "Examen de soldadura certificado por TÜV",
      "kon.f_o4": "Formación para empleados",
      "kon.f_o5": "Financiación / Bildungsgutschein",
      "kon.f_o6": "Consulta general",
      "kon.f_msg": "Su mensaje",
      "kon.f_msg_ph": "Cuéntenos brevemente de qué se trata …",
      "kon.f_check_html": "He leído la <a href=\"#\" style=\"text-decoration:underline\">política de privacidad</a> y consiento el tratamiento de mis datos para gestionar mi consulta.",
      "kon.f_submit": "Enviar consulta",
      "kon.f_reply": "Respondemos en 1–2 días laborables.",
      "foot.desc": "Cualificación práctica en soldadura — arraigada en Colonia, orientada al mercado laboral.",
      "foot.langs_label": "Idiomas disponibles",
      "foot.h_edu": "Formación",
      "foot.l_off": "Formaciones",
      "foot.l_proc": "Procesos de soldadura",
      "foot.l_process": "Proceso",
      "foot.l_fund": "Servicio y Financiación",
      "foot.h_comp": "Empresa",
      "foot.l_about": "Sobre nosotros",
      "foot.l_faq": "Preguntas frecuentes",
      "foot.l_contact": "Contacto",
      "foot.l_career": "Carrera — pronto",
      "foot.h_contact": "Contacto",
      "foot.l_loc": "Colonia · NRW",
      "foot.l_hours": "Lun. – Vie. · 08 – 17",
      "foot.copy": "Todos los derechos reservados.",
      "foot.legal_label": "Aviso legal",
      "foot.l_imp": "Aviso legal",
      "foot.l_pri": "Privacidad",
      "foot.l_agb": "Condiciones",
      "foot.l_cook": "Cookies"
    }
  };

  var RTL_LANGS = ['ar'];
  var SUPPORTED = ['de','en','tr','ru','ar','fr','es'];

  function applyI18n(lang){
    if(SUPPORTED.indexOf(lang) === -1) lang = 'de';
    var dict = I18N[lang] || I18N.de;
    var fallback = I18N.de;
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
    document.documentElement.dir  = (RTL_LANGS.indexOf(lang) !== -1) ? 'rtl' : 'ltr';

    document.querySelectorAll('.lang button[data-lang], .foot-langs button[data-lang]').forEach(function(b){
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

  applyI18n(detectLang());

  /* Burger menu */
  (function(){
    var t = document.querySelector('.burger');
    var n = document.getElementById('primary-nav');
    if(!t||!n) return;
    t.addEventListener('click', function(){
      var open = n.classList.toggle('open');
      t.setAttribute('aria-expanded', open ? 'true' : 'false');
      var lang = document.documentElement.lang || 'de';
      var dict = I18N[lang] || I18N.de;
      t.setAttribute('aria-label', open ? (dict['nav.menu_close'] || 'Menü schließen') : (dict['nav.menu_open'] || 'Menü öffnen'));
    });
    n.addEventListener('click', function(e){
      if(e.target.tagName === 'A'){
        n.classList.remove('open');
        t.setAttribute('aria-expanded','false');
      }
    });
  })();

  /* Language switcher — Event-Delegation (robuster auf Mobile/dynamisch) */
  (function(){
    // Ein einziger Listener auf document fängt ALLE [data-lang] Klicks ab,
    // egal ob im Header, Footer, oder später hinzugefügt.
    document.addEventListener('click', function(e){
      var btn = e.target.closest('[data-lang]');
      if(!btn) return;
      var lang = btn.getAttribute('data-lang');
      if(!lang) return;
      e.preventDefault();
      applyI18n(lang);
      showLangToast(lang);
      // Wenn Klick aus dem Footer kam, sanft nach oben scrollen,
      // damit der Nutzer die neue Übersetzung auch sieht.
      if(btn.closest('.foot-langs')){
        window.scrollTo({top:0, behavior:'smooth'});
      }
    });
  })();

  /* Kurzes Toast nach Sprachwechsel */
  function showLangToast(lang){
    var names = {de:'Deutsch',en:'English',tr:'Türkçe',ru:'Русский',ar:'العربية',fr:'Français',es:'Español'};
    var name = names[lang] || lang.toUpperCase();
    var t = document.getElementById('lang-toast');
    if(!t){
      t = document.createElement('div');
      t.id = 'lang-toast';
      t.setAttribute('role','status');
      t.setAttribute('aria-live','polite');
      t.style.cssText = 'position:fixed;left:50%;bottom:24px;transform:translateX(-50%) translateY(20px);'
        + 'background:#003874;color:#fff;padding:12px 22px;border-radius:99px;'
        + 'font-family:Inter,system-ui,sans-serif;font-size:.92rem;font-weight:600;'
        + 'box-shadow:0 8px 24px rgba(0,0,0,.18);z-index:9999;'
        + 'opacity:0;transition:opacity .25s ease,transform .25s ease;pointer-events:none;'
        + 'display:inline-flex;align-items:center;gap:10px;max-width:90vw';
      t.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/></svg><span class="lt-text"></span>';
      document.body.appendChild(t);
    }
    t.querySelector('.lt-text').textContent = name;
    requestAnimationFrame(function(){
      t.style.opacity = '1';
      t.style.transform = 'translateX(-50%) translateY(0)';
    });
    clearTimeout(showLangToast._hide);
    showLangToast._hide = setTimeout(function(){
      t.style.opacity = '0';
      t.style.transform = 'translateX(-50%) translateY(20px)';
    }, 1800);
  }

  /* Reveal on scroll */
  (function(){
    var all = document.querySelectorAll('.reveal, .reveal-stagger');
    if(!('IntersectionObserver' in window)){
      all.forEach(function(el){ el.classList.add('in'); });
      return;
    }
    var io = new IntersectionObserver(function(entries){
      entries.forEach(function(e){
        if(e.isIntersecting){
          e.target.classList.add('in');
          io.unobserve(e.target);
        }
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    all.forEach(function(el){ io.observe(el); });
  })();
</script>
</body>
</html>
