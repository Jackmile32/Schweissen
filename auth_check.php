<?php
// =====================================================================
// auth_check.php — Schutz für Dashboard-Seiten
// Verwendung am Anfang einer .php-Datei:
//   $REQUIRED_USER_TYPE = 'participant'; // oder 'company' (optional)
//   require __DIR__ . '/auth_check.php';
// Nach dem require steht $currentUser zur Verfügung.
// =====================================================================
declare(strict_types=1);

session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db.php';

$stmt = $pdo->prepare(
    'SELECT id, user_type, email, firstname, lastname, company_name, contact_person, phone, language, created_at, last_login_at
     FROM users WHERE id = ? AND is_active = 1'
);
$stmt->execute([(int)$_SESSION['user_id']]);
$currentUser = $stmt->fetch();

if (!$currentUser) {
    // User nicht (mehr) vorhanden oder deaktiviert
    session_destroy();
    header('Location: login.php');
    exit;
}

// Falls eine Seite einen bestimmten User-Typ verlangt → ggf. zur richtigen Dashboard-Seite weiterleiten
if (isset($REQUIRED_USER_TYPE) && $currentUser['user_type'] !== $REQUIRED_USER_TYPE) {
    if ($currentUser['user_type'] === 'admin') {
        header('Location: admin.php');
    } elseif ($currentUser['user_type'] === 'company') {
        header('Location: dashboard-unternehmen.php');
    } else {
        header('Location: dashboard.php');
    }
    exit;
}

// ---------- Anzeige-Daten berechnen ----------
if ($currentUser['user_type'] === 'admin') {
    $name = trim(($currentUser['firstname'] ?? '') . ' ' . ($currentUser['lastname'] ?? ''));
    $currentUser['display_name'] = $name !== '' ? $name : 'Admin';
    $currentUser['display_role'] = 'Administrator';
    $currentUser['avatar_initials'] = strtoupper(substr($currentUser['firstname'] ?? 'A', 0, 1) . substr($currentUser['lastname'] ?? 'D', 0, 1));
    $currentUser['first_name_only'] = $currentUser['firstname'] ?? 'Admin';
} elseif ($currentUser['user_type'] === 'company') {
    $currentUser['display_name'] = $currentUser['company_name'] ?? '—';
    $currentUser['display_role'] = 'Firmenkonto · ' . ($currentUser['contact_person'] ?? '');
    $words = preg_split('/\s+/', trim((string)$currentUser['company_name'])) ?: ['B','C'];
    $currentUser['avatar_initials'] = strtoupper(
        substr($words[0] ?? 'B', 0, 1) . substr($words[1] ?? 'C', 0, 1)
    );
    $currentUser['first_name_only'] = $currentUser['contact_person'] ?? '';
} else {
    $currentUser['display_name'] = trim(($currentUser['firstname'] ?? '') . ' ' . ($currentUser['lastname'] ?? ''));
    $currentUser['display_role'] = 'Teilnehmer';
    $currentUser['avatar_initials'] = strtoupper(substr($currentUser['firstname'] ?? 'T', 0, 1) . substr($currentUser['lastname'] ?? '', 0, 1));
    $currentUser['first_name_only'] = $currentUser['firstname'] ?? '';
}
