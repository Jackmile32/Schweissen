<?php
// =====================================================================
// seed_demo.php — Demo-Daten für den AKTUELLEN User einfügen
// Verwendung: einmal in Browser öffnen → Daten werden eingefügt
//             → automatische Weiterleitung zum Dashboard
// =====================================================================
declare(strict_types=1);
require __DIR__ . '/auth_check.php';

$uid  = (int)$currentUser['id'];
$type = $currentUser['user_type'];

// Vorhandene Daten dieses Users zuerst aufräumen
if ($type === 'participant') {
    $pdo->prepare('DELETE FROM enrollments  WHERE user_id = ?')->execute([$uid]);
    $pdo->prepare('DELETE FROM events       WHERE user_id = ?')->execute([$uid]);
    $pdo->prepare('DELETE FROM certificates WHERE user_id = ?')->execute([$uid]);
} else {
    // company
    $stmt = $pdo->prepare('SELECT id FROM employees WHERE company_user_id = ?');
    $stmt->execute([$uid]);
    $eids = array_column($stmt->fetchAll(), 'id');
    if ($eids) {
        $in = implode(',', array_fill(0, count($eids), '?'));
        $pdo->prepare("DELETE FROM employee_certificates WHERE employee_id IN ($in)")->execute($eids);
        $pdo->prepare("DELETE FROM employee_enrollments  WHERE employee_id IN ($in)")->execute($eids);
    }
    $pdo->prepare('DELETE FROM employees WHERE company_user_id = ?')->execute([$uid]);
    $pdo->prepare('DELETE FROM bookings  WHERE company_user_id = ?')->execute([$uid]);
    $pdo->prepare('DELETE FROM invoices  WHERE company_user_id = ?')->execute([$uid]);
}

if ($type === 'participant') {
    // 6 Enrollments
    $stmt = $pdo->prepare('INSERT INTO enrollments (user_id, module_id, status, progress_percent, start_date, expected_end_date, completed_date) VALUES (?,?,?,?,?,?,?)');
    $stmt->execute([$uid, 'M1', 'completed', 100, '2026-02-15', '2026-04-12', '2026-04-12']);
    $stmt->execute([$uid, 'M2', 'active',     62, '2026-04-15', '2026-07-30', null]);
    $stmt->execute([$uid, 'M3', 'planned',     0, null, null, null]);
    $stmt->execute([$uid, 'M4', 'planned',     0, null, null, null]);
    $stmt->execute([$uid, 'M5', 'planned',     0, null, null, null]);
    $stmt->execute([$uid, 'M6', 'active',     48, '2026-03-01', '2026-08-15', null]);

    // 5 Events
    $stmt = $pdo->prepare('INSERT INTO events (user_id, module_id, event_date, start_time, end_time, event_type, title, subtitle, location) VALUES (?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$uid, 'M2', date('Y-m-d', strtotime('+0 days')),  '08:30','12:00','practice','E-Hand Praxis · Position PA','Wurzel-Lagen üben','Werkstatt 2 · Kabine 4']);
    $stmt->execute([$uid, 'M6', date('Y-m-d', strtotime('+0 days')),  '13:00','14:30','theory',  'Sprachförderung M6 · Sicherheitsvokabular','Sicherheits- und Notfallbegriffe','Schulungsraum 1']);
    $stmt->execute([$uid, 'M2', date('Y-m-d', strtotime('+1 days')),  '08:30','16:00','practice','E-Hand Praxis · Position PB','Decklagen und Übergänge','Werkstatt 2 · Kabine 4']);
    $stmt->execute([$uid, 'M2', date('Y-m-d', strtotime('+4 days')),  '10:00','11:30','exam',    'Zwischentest · E-Hand-Naht (PA)','Sichtprüfung Wurzel','Werkstatt 2']);
    $stmt->execute([$uid, 'M5', date('Y-m-d', strtotime('+21 days')), '14:00','15:00','exam',    'TÜV-Schweißprüfung · Anmeldung','Anmeldegespräch und Unterlagen','Beratungsraum 1']);

    // Materialien (nur einfügen wenn noch nicht da)
    $count = (int)$pdo->query('SELECT COUNT(*) FROM materials')->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare('INSERT INTO materials (module_id,title,description,file_path,file_type,file_size_kb,is_public) VALUES (?,?,?,?,?,?,1)');
        $stmt->execute(['M2','WPS-M2-PA-002','Schweißanweisung Position PA','uploads/materials/wps-m2-pa-002.pdf','pdf',1228]);
        $stmt->execute(['M2','Stabelektroden-Übersicht','Werkstoffkunde · Klassifikation','uploads/materials/stabelektroden.pdf','pdf',840]);
        $stmt->execute(['M1','Sicherheitsunterweisung DGUV','PSA · Brandschutz · Schweißrauch','uploads/materials/dguv-sicherheit.pdf','pdf',1843]);
        $stmt->execute(['M6','Fachsprache-Glossar M6','DE-EN-TR-RU Werkstattbegriffe','uploads/materials/glossar-m6.pdf','pdf',620]);
    }

    // 2 Zertifikate
    $stmt = $pdo->prepare('INSERT INTO certificates (user_id,module_id,cert_type,title,norm_ref,issued_date,valid_until,status,file_path) VALUES (?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$uid, 'M1', 'completion', 'M1 · Grundlagen Schweißtechnik', null, '2026-04-12', null, 'issued', 'uploads/certs/m1-grundlagen.pdf']);
    $stmt->execute([$uid, 'M2', 'tuv',        'M2 · E-Hand · TÜV-Prüfung',      'EN ISO 9606 · 111 · PA · Stahl', null, null, 'pending', null]);

} else {
    // company seed
    // 7 Mitarbeiter
    $emp = $pdo->prepare('INSERT INTO employees (company_user_id, firstname, lastname, email, role, hire_date, is_active) VALUES (?,?,?,?,?,?,1)');
    $employees = [
        ['Markus','Berger',   'markus.berger@example.de',   'Schweißer · seit 2018',          '2018-04-01'],
        ['Ahmet','Yıldız',    'ahmet.yildiz@example.de',    'Schweißer · seit 2020',          '2020-09-15'],
        ['Sarah','Kowalski',  'sarah.kowalski@example.de',  'Auszubildende · 2. Lehrjahr',    '2024-08-01'],
        ['Dario','Marchetti', 'dario.marchetti@example.de', 'Schweißer · Neueinstellung',     '2026-03-15'],
        ['Reza','Aliyev',     'reza.aliyev@example.de',     'Quereinsteiger',                 '2025-11-10'],
        ['Jakob','Schmidt',   'jakob.schmidt@example.de',   'Vorarbeiter',                    '2015-02-12'],
        ['Elena','Horvath',   'elena.horvath@example.de',   'Auszubildende · 1. Lehrjahr',    '2025-08-01'],
    ];
    $empIds = [];
    foreach ($employees as $e) {
        $emp->execute([$uid, $e[0], $e[1], $e[2], $e[3], $e[4]]);
        $empIds[] = (int)$pdo->lastInsertId();
    }

    // Employee Enrollments
    $enr = $pdo->prepare('INSERT INTO employee_enrollments (employee_id, module_id, status, progress_percent, start_date, expected_end_date, completed_date) VALUES (?,?,?,?,?,?,?)');
    $enr->execute([$empIds[0], 'M5', 'exam',      85, '2026-04-22', '2026-05-28', null]);   // Berger
    $enr->execute([$empIds[1], 'M5', 'active',    70, '2026-04-22', '2026-06-06', null]);   // Yıldız
    $enr->execute([$empIds[2], 'M3', 'active',    55, '2026-03-28', '2026-07-15', null]);   // Kowalski
    $enr->execute([$empIds[3], 'M2', 'active',    40, '2026-04-15', '2026-08-02', null]);   // Marchetti
    $enr->execute([$empIds[4], 'M1', 'active',    30, '2026-04-01', '2026-08-22', null]);   // Aliyev
    $enr->execute([$empIds[5], 'M4', 'completed',100, '2025-12-01', '2026-04-12', '2026-04-12']); // Schmidt
    $enr->execute([$empIds[6], 'M6', 'active',    25, '2026-03-01', null, null]);            // Horvath

    // Employee Certificates
    $ec = $pdo->prepare('INSERT INTO employee_certificates (employee_id, cert_type, title, norm_ref, issued_date, valid_until, status, file_path) VALUES (?,?,?,?,?,?,?,?)');
    $ec->execute([$empIds[0],'tuv','Schweißerprüfung MAG · PB','EN ISO 9606 · 135 · PB · Stahl',   '2024-07-15','2026-07-15','expiring','uploads/certs/cert-berger-mag-pb.pdf']);
    $ec->execute([$empIds[1],'tuv','Schweißerprüfung E-Hand · PF','EN ISO 9606 · 111 · PF · Stahl', '2024-07-22','2026-07-22','expiring','uploads/certs/cert-yildiz-ehand-pf.pdf']);
    $ec->execute([$empIds[5],'tuv','Schweißerprüfung WIG · PA','EN ISO 9606 · 141 · PA · Edelstahl','2024-10-18','2026-10-18','valid','uploads/certs/cert-schmidt-wig-pa.pdf']);
    $ec->execute([$empIds[0],'tuv','Schweißerprüfung E-Hand · PA','EN ISO 9606 · 111 · PA · Stahl', '2025-02-03','2027-02-03','valid','uploads/certs/cert-berger-ehand-pa.pdf']);
    $ec->execute([$empIds[2],'completion','M1 · Grundlagen-Bescheinigung',null,                    '2025-12-01',null,'valid','uploads/certs/cert-kowalski-m1.pdf']);

    // Bookings (active trainings)
    $bk = $pdo->prepare('INSERT INTO bookings (company_user_id, module_id, participant_count, start_date, end_date, status, notes) VALUES (?,?,?,?,?,?,?)');
    $bk->execute([$uid, 'M2', 1, '2026-04-15', '2026-08-02', 'running', 'Teilnehmer: Dario Marchetti']);
    $bk->execute([$uid, 'M3', 1, '2026-03-28', '2026-07-15', 'running', 'Teilnehmerin: Sarah Kowalski']);
    $bk->execute([$uid, 'M5', 2, '2026-04-22', '2026-06-06', 'running', 'Teilnehmer: Markus Berger, Ahmet Yıldız']);

    // Invoices
    $iv = $pdo->prepare('INSERT INTO invoices (company_user_id, invoice_number, description, amount_eur, issue_date, due_date, paid_date, status) VALUES (?,?,?,?,?,?,?,?)');
    $iv->execute([$uid,'RE-2026-0418','M5 · TÜV-Prüfungsvorbereitung (2 Mitarbeitende)',2840.00,'2026-04-28','2026-05-28', null,'open']);
    $iv->execute([$uid,'RE-2026-0392','M3 · MAG-Qualifizierung (Sarah Kowalski)',         1620.00,'2026-04-02','2026-05-02','2026-04-15','paid']);
    $iv->execute([$uid,'RE-2026-0371','M2 · E-Hand-Qualifizierung (Dario Marchetti)',     1240.00,'2026-03-18','2026-04-18','2026-04-02','paid']);
}

// Weiterleitung
$redir = ($type === 'company') ? 'dashboard-unternehmen.php' : 'dashboard.php';
header('Location: ' . $redir . '?seeded=1');
exit;
