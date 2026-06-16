<?php
// =====================================================================
// _admin_actions.php — Gemeinsame Admin-POST-Handler
//
// Wird von admin.php und admin-user.php eingebunden.
// Voraussetzung: auth_check.php + _helpers.php sind bereits geladen
// und $pdo + $currentUser stehen zur Verfügung.
//
// Erwartet im POST:
//   - csrf_token
//   - action       (welche Operation)
//   - back_to_url  (URL für Redirect nach erfolg, z.B. "admin-user.php?id=42#sec-events")
// =====================================================================
declare(strict_types=1);

// ---------- Konstanten + Datei-Upload ----------
if (!defined('ADMIN_ALLOWED_MIMES')) {
    define('ADMIN_ALLOWED_MIMES', [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
    ]);
}
if (!defined('ADMIN_MAX_BYTES')) {
    define('ADMIN_MAX_BYTES', 10 * 1024 * 1024);
}

// ---------- Passwort-Bestätigung für destruktive Aktionen ----------
if (!function_exists('admin_require_password')) {
    /**
     * Prüft das Admin-Passwort aus $_POST['admin_password'] gegen den
     * aktuell eingeloggten User. Wirft RuntimeException bei Fehler.
     */
    function admin_require_password(PDO $pdo, array $currentUser): void {
        $pw = (string)($_POST['admin_password'] ?? '');
        if ($pw === '') {
            throw new RuntimeException('Bitte Ihr Passwort eingeben, um diese Aktion zu bestätigen.');
        }
        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int)$currentUser['id']]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($pw, (string)$row['password_hash'])) {
            throw new RuntimeException('Passwort ist falsch. Aktion abgebrochen.');
        }
    }
}

if (!function_exists('admin_handle_upload')) {
    function admin_handle_upload(string $field, string $subdir, bool $required = false): array {
        if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
            if ($required) throw new RuntimeException('Bitte eine Datei auswählen.');
            return ['path' => null, 'ext' => null, 'size_kb' => 0];
        }
        $f = $_FILES[$field];
        if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload-Fehler (Code ' . $f['error'] . ').');
        if ($f['size'] > ADMIN_MAX_BYTES) throw new RuntimeException('Datei zu groß (max. 10 MB).');
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($f['tmp_name']);
        if (!isset(ADMIN_ALLOWED_MIMES[$mime])) throw new RuntimeException('Dateityp nicht erlaubt: ' . $mime);
        $ext = ADMIN_ALLOWED_MIMES[$mime];
        $base = __DIR__ . '/uploads/' . $subdir;
        if (!is_dir($base)) mkdir($base, 0755, true);
        $filename = $subdir . '-admin-' . time() . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $dest = $base . '/' . $filename;
        if (!move_uploaded_file($f['tmp_name'], $dest)) throw new RuntimeException('Datei konnte nicht gespeichert werden.');
        return [
            'path'    => 'uploads/' . $subdir . '/' . $filename,
            'ext'     => $ext,
            'size_kb' => (int)round($f['size'] / 1024),
        ];
    }
}

// ---------- POST verarbeiten ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $action = $_POST['action'] ?? '';
    $flash = ''; $flashType = 'ok';

    try {
        switch ($action) {

            // ---- Buchungen ----
            case 'booking_confirm': {
                $bid = (int)($_POST['id'] ?? 0);
                $stmt = $pdo->prepare("SELECT b.*, u.user_type FROM bookings b JOIN users u ON u.id = b.company_user_id WHERE b.id = ?");
                $stmt->execute([$bid]);
                $b = $stmt->fetch();
                if (!$b) throw new RuntimeException('Buchung nicht gefunden.');
                $pdo->prepare("UPDATE bookings SET status='confirmed' WHERE id = ?")->execute([$bid]);
                if ($b['user_type'] === 'participant') {
                    $ex = $pdo->prepare('SELECT id FROM enrollments WHERE user_id=? AND module_id=?');
                    $ex->execute([(int)$b['company_user_id'], $b['module_id']]);
                    if (!$ex->fetch()) {
                        $pdo->prepare('INSERT INTO enrollments (user_id, module_id, status, progress_percent, start_date, expected_end_date) VALUES (?,?,?,?,?,?)')
                            ->execute([(int)$b['company_user_id'], $b['module_id'], 'planned', 0, $b['start_date'], $b['end_date']]);
                    }
                }
                $flash = 'Buchung bestätigt' . ($b['user_type'] === 'participant' ? ' & Enrollment angelegt.' : '.');
                break;
            }
            case 'booking_running':
                $pdo->prepare("UPDATE bookings SET status='running' WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
                $flash = 'Buchung als laufend markiert.';
                break;
            case 'booking_cancel':
                $pdo->prepare("UPDATE bookings SET status='cancelled' WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
                $flash = 'Buchung storniert.';
                break;

            // ---- Benutzer ----
            case 'user_toggle': {
                $uid2 = (int)($_POST['id'] ?? 0);
                if ($uid2 === (int)$currentUser['id']) throw new RuntimeException('Eigenes Konto kann nicht deaktiviert werden.');
                $pdo->prepare("UPDATE users SET is_active = 1 - is_active WHERE id = ?")->execute([$uid2]);
                $flash = 'Status geändert.';
                break;
            }
            case 'user_delete': {
                $uid2 = (int)($_POST['id'] ?? 0);
                if ($uid2 === (int)$currentUser['id']) throw new RuntimeException('Eigenes Konto kann nicht gelöscht werden.');
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid2]);
                $flash = 'Benutzer gelöscht.';
                break;
            }
            case 'user_promote': {
                // Wechselt user_type: participant/company <-> admin
                $uid2 = (int)($_POST['id'] ?? 0);
                $newType = $_POST['new_type'] ?? '';
                if (!in_array($newType, ['participant','company','admin'], true)) {
                    throw new RuntimeException('Ungültiger User-Typ.');
                }
                if ($uid2 === (int)$currentUser['id']) throw new RuntimeException('Eigenen User-Typ können Sie nicht ändern.');
                $pdo->prepare('UPDATE users SET user_type = ? WHERE id = ?')->execute([$newType, $uid2]);
                $flash = 'User-Typ geändert.';
                break;
            }
            case 'note_save': {
                $uid2 = (int)($_POST['id'] ?? 0);
                $note = trim((string)($_POST['internal_note'] ?? ''));
                $pdo->prepare('UPDATE users SET internal_note = ? WHERE id = ?')->execute([$note !== '' ? $note : null, $uid2]);
                $flash = 'Notiz gespeichert.';
                break;
            }
            case 'user_password_reset': {
                // Admin setzt das Passwort eines Nutzers neu (auch eigenes erlaubt).
                $uid2 = (int)($_POST['id'] ?? 0);
                $pw1  = (string)($_POST['new_password'] ?? '');
                $pw2  = (string)($_POST['new_password_confirm'] ?? '');
                if ($uid2 <= 0) throw new RuntimeException('Ungültiger Nutzer.');
                if (strlen($pw1) < 8) throw new RuntimeException('Passwort muss mindestens 8 Zeichen lang sein.');
                if ($pw1 !== $pw2)   throw new RuntimeException('Die beiden Passwörter stimmen nicht überein.');
                $check = $pdo->prepare('SELECT id, email FROM users WHERE id = ?');
                $check->execute([$uid2]);
                $u = $check->fetch();
                if (!$u) throw new RuntimeException('Nutzer nicht gefunden.');
                $hash = password_hash($pw1, PASSWORD_DEFAULT);
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $uid2]);
                $flash = 'Passwort für ' . $u['email'] . ' wurde neu gesetzt.';
                break;
            }
            case 'user_create': {
                $newType = $_POST['new_type'] ?? '';
                $email   = trim((string)($_POST['email'] ?? ''));
                $pw      = (string)($_POST['password'] ?? '');
                if (!in_array($newType, ['participant','company','admin'], true)) throw new RuntimeException('Ungültiger Konto-Typ.');
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Bitte eine gültige E-Mail eingeben.');
                if (strlen($pw) < 8) throw new RuntimeException('Passwort muss mindestens 8 Zeichen lang sein.');
                // Duplikat-Check
                $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
                $check->execute([$email]);
                if ($check->fetch()) throw new RuntimeException('Diese E-Mail-Adresse ist bereits vergeben.');

                $hash = password_hash($pw, PASSWORD_DEFAULT);

                if ($newType === 'company') {
                    $companyName = trim((string)($_POST['company_name'] ?? ''));
                    $contact     = trim((string)($_POST['contact_person'] ?? '')) ?: null;
                    $phone       = trim((string)($_POST['phone'] ?? '')) ?: null;
                    if ($companyName === '') throw new RuntimeException('Firmenname ist Pflicht.');
                    $pdo->prepare(
                        'INSERT INTO users (user_type, email, password_hash, company_name, contact_person, phone, is_active, agb_accepted, agb_accepted_at) VALUES (?, ?, ?, ?, ?, ?, 1, 1, NOW())'
                    )->execute(['company', $email, $hash, $companyName, $contact, $phone]);
                    $flash = 'Firma „' . $companyName . '" angelegt.';
                } else {
                    $firstname = trim((string)($_POST['firstname'] ?? ''));
                    $lastname  = trim((string)($_POST['lastname'] ?? ''));
                    if ($firstname === '' || $lastname === '') throw new RuntimeException('Vor- und Nachname sind Pflicht.');
                    $pdo->prepare(
                        'INSERT INTO users (user_type, email, password_hash, firstname, lastname, is_active, agb_accepted, agb_accepted_at) VALUES (?, ?, ?, ?, ?, 1, 1, NOW())'
                    )->execute([$newType, $email, $hash, $firstname, $lastname]);
                    $flash = ($newType === 'admin' ? 'Admin' : 'Teilnehmer') . ' „' . $firstname . ' ' . $lastname . '" angelegt.';
                }
                break;
            }

            // ---- Enrollments ----
            case 'enrollment_create': {
                $uid2  = (int)($_POST['user_id'] ?? 0);
                $modId = trim((string)($_POST['module_id'] ?? ''));
                $status= $_POST['status'] ?? 'planned';
                $pct   = max(0, min(100, (int)($_POST['progress_percent'] ?? 0)));
                $start = trim((string)($_POST['start_date'] ?? '')) ?: null;
                $end   = trim((string)($_POST['expected_end_date'] ?? '')) ?: null;
                if (!$uid2 || $modId === '') throw new RuntimeException('Teilnehmer und Modul sind Pflicht.');
                $ex = $pdo->prepare('SELECT id FROM enrollments WHERE user_id=? AND module_id=?');
                $ex->execute([$uid2, $modId]);
                if ($ex->fetch()) throw new RuntimeException('Dieser Teilnehmer ist bereits in diesem Modul.');
                $pdo->prepare('INSERT INTO enrollments (user_id, module_id, status, progress_percent, start_date, expected_end_date) VALUES (?,?,?,?,?,?)')
                    ->execute([$uid2, $modId, $status, $pct, $start, $end]);
                $flash = 'Modul zugewiesen.';
                break;
            }
            case 'enrollment_update': {
                $eid   = (int)($_POST['id'] ?? 0);
                $status= $_POST['status'] ?? 'planned';
                $pct   = max(0, min(100, (int)($_POST['progress_percent'] ?? 0)));
                $start = trim((string)($_POST['start_date'] ?? '')) ?: null;
                $end   = trim((string)($_POST['expected_end_date'] ?? '')) ?: null;
                $done  = trim((string)($_POST['completed_date'] ?? '')) ?: null;
                $pdo->prepare('UPDATE enrollments SET status=?, progress_percent=?, start_date=?, expected_end_date=?, completed_date=? WHERE id=?')
                    ->execute([$status, $pct, $start, $end, $done, $eid]);
                $flash = 'Enrollment aktualisiert.';
                break;
            }
            case 'enrollment_delete':
                $pdo->prepare('DELETE FROM enrollments WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
                $flash = 'Enrollment gelöscht.';
                break;

            // ---- Termine ----
            case 'event_create': {
                $uid2  = (int)($_POST['user_id'] ?? 0);
                $modId = trim((string)($_POST['module_id'] ?? '')) ?: null;
                $date  = trim((string)($_POST['event_date'] ?? ''));
                $start = trim((string)($_POST['start_time'] ?? '')) ?: null;
                $end   = trim((string)($_POST['end_time'] ?? '')) ?: null;
                $type  = $_POST['event_type'] ?? 'theory';
                $title = trim((string)($_POST['title'] ?? ''));
                $sub   = trim((string)($_POST['subtitle'] ?? '')) ?: null;
                $loc   = trim((string)($_POST['location'] ?? '')) ?: null;
                if (!$uid2 || $date === '' || $title === '') throw new RuntimeException('Teilnehmer, Datum und Titel sind Pflicht.');
                $pdo->prepare('INSERT INTO events (user_id, module_id, event_date, start_time, end_time, event_type, title, subtitle, location) VALUES (?,?,?,?,?,?,?,?,?)')
                    ->execute([$uid2, $modId, $date, $start, $end, $type, $title, $sub, $loc]);
                $flash = 'Termin „' . $title . '" angelegt.';
                break;
            }
            case 'event_update': {
                $eid   = (int)($_POST['id'] ?? 0);
                $modId = trim((string)($_POST['module_id'] ?? '')) ?: null;
                $date  = trim((string)($_POST['event_date'] ?? ''));
                $start = trim((string)($_POST['start_time'] ?? '')) ?: null;
                $end   = trim((string)($_POST['end_time'] ?? '')) ?: null;
                $type  = $_POST['event_type'] ?? 'theory';
                $title = trim((string)($_POST['title'] ?? ''));
                $sub   = trim((string)($_POST['subtitle'] ?? '')) ?: null;
                $loc   = trim((string)($_POST['location'] ?? '')) ?: null;
                if ($date === '' || $title === '') throw new RuntimeException('Datum und Titel sind Pflicht.');
                $pdo->prepare('UPDATE events SET module_id=?, event_date=?, start_time=?, end_time=?, event_type=?, title=?, subtitle=?, location=? WHERE id=?')
                    ->execute([$modId, $date, $start, $end, $type, $title, $sub, $loc, $eid]);
                $flash = 'Termin aktualisiert.';
                break;
            }
            case 'event_delete':
                $pdo->prepare('DELETE FROM events WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
                $flash = 'Termin gelöscht.';
                break;

            // ---- Materialien ----
            case 'material_upload': {
                $modId = trim((string)($_POST['module_id'] ?? '')) ?: 'M1';
                $title = trim((string)($_POST['title'] ?? ''));
                $desc  = trim((string)($_POST['description'] ?? '')) ?: null;
                $pub   = !empty($_POST['is_public']) ? 1 : 0;
                if ($title === '') throw new RuntimeException('Titel ist Pflicht.');
                $up = admin_handle_upload('file', 'materials', true);
                $pdo->prepare('INSERT INTO materials (module_id, title, description, file_path, file_type, file_size_kb, is_public) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$modId, $title, $desc, $up['path'], $up['ext'], $up['size_kb'], $pub]);
                $flash = 'Material „' . $title . '" hochgeladen.';
                break;
            }
            case 'material_delete': {
                $mid = (int)($_POST['id'] ?? 0);
                $row = $pdo->prepare('SELECT file_path FROM materials WHERE id=?');
                $row->execute([$mid]);
                $r = $row->fetch();
                if ($r && $r['file_path'] && is_file(__DIR__ . '/' . $r['file_path'])) @unlink(__DIR__ . '/' . $r['file_path']);
                $pdo->prepare('DELETE FROM materials WHERE id=?')->execute([$mid]);
                $flash = 'Material gelöscht.';
                break;
            }

            // ---- Zertifikate ----
            case 'cert_issue': {
                $uid2  = (int)($_POST['user_id'] ?? 0);
                $modId = trim((string)($_POST['module_id'] ?? '')) ?: null;
                $title = trim((string)($_POST['title'] ?? ''));
                $norm  = trim((string)($_POST['norm_ref'] ?? '')) ?: null;
                $issued= trim((string)($_POST['issued_date'] ?? '')) ?: date('Y-m-d');
                $valid = trim((string)($_POST['valid_until'] ?? '')) ?: null;
                if (!$uid2 || $title === '') throw new RuntimeException('Teilnehmer und Titel sind Pflicht.');
                $up = admin_handle_upload('file', 'certs', false);
                $pdo->prepare("INSERT INTO certificates (user_id, module_id, cert_type, title, norm_ref, issued_date, valid_until, status, file_path) VALUES (?,?,?,?,?,?,?, 'issued', ?)")
                    ->execute([$uid2, $modId, ($norm ? 'tuv' : 'completion'), $title, $norm, $issued, $valid, $up['path']]);
                $flash = 'Zertifikat „' . $title . '" ausgestellt' . ($up['path'] ? ' (inkl. PDF).' : '.');
                break;
            }
            case 'cert_edit': {
                $cid    = (int)($_POST['id'] ?? 0);
                $title  = trim((string)($_POST['title'] ?? ''));
                $norm   = trim((string)($_POST['norm_ref'] ?? '')) ?: null;
                $issued = trim((string)($_POST['issued_date'] ?? '')) ?: null;
                $valid  = trim((string)($_POST['valid_until'] ?? '')) ?: null;
                $status = $_POST['status'] ?? 'issued';
                if ($title === '') throw new RuntimeException('Titel ist Pflicht.');
                $row = $pdo->prepare('SELECT file_path FROM certificates WHERE id=?');
                $row->execute([$cid]);
                $existing = $row->fetch();
                $newPath = $existing['file_path'] ?? null;
                $up = admin_handle_upload('file', 'certs', false);
                if ($up['path']) {
                    if ($newPath && is_file(__DIR__ . '/' . $newPath)) @unlink(__DIR__ . '/' . $newPath);
                    $newPath = $up['path'];
                }
                $pdo->prepare('UPDATE certificates SET title=?, norm_ref=?, issued_date=?, valid_until=?, status=?, file_path=? WHERE id=?')
                    ->execute([$title, $norm, $issued, $valid, $status, $newPath, $cid]);
                $flash = 'Zertifikat aktualisiert.';
                break;
            }
            case 'cert_delete': {
                $cid = (int)($_POST['id'] ?? 0);
                $row = $pdo->prepare('SELECT file_path FROM certificates WHERE id=?');
                $row->execute([$cid]);
                $r = $row->fetch();
                if ($r && $r['file_path'] && is_file(__DIR__ . '/' . $r['file_path'])) @unlink(__DIR__ . '/' . $r['file_path']);
                $pdo->prepare('DELETE FROM certificates WHERE id=?')->execute([$cid]);
                $flash = 'Zertifikat gelöscht.';
                break;
            }

            // ---- Rechnungen ----
            case 'invoice_create': {
                $cid    = (int)($_POST['company_user_id'] ?? 0);
                $num    = trim((string)($_POST['invoice_number'] ?? ''));
                $desc   = trim((string)($_POST['description'] ?? ''));
                $amount = (float)str_replace(',', '.', (string)($_POST['amount_eur'] ?? '0'));
                $issue  = trim((string)($_POST['issue_date'] ?? '')) ?: date('Y-m-d');
                $due    = trim((string)($_POST['due_date'] ?? '')) ?: null;
                if (!$cid || $num === '' || $desc === '' || $amount <= 0) throw new RuntimeException('Firma, Rechnungs-Nr., Beschreibung und Betrag sind Pflicht.');
                $pdo->prepare("INSERT INTO invoices (company_user_id, invoice_number, description, amount_eur, issue_date, due_date, status) VALUES (?,?,?,?,?,?, 'open')")
                    ->execute([$cid, $num, $desc, $amount, $issue, $due]);
                $flash = 'Rechnung ' . $num . ' angelegt.';
                break;
            }
            case 'invoice_status': {
                $iid       = (int)($_POST['id'] ?? 0);
                $newStatus = $_POST['status'] ?? '';
                $allowed   = ['open','paid','overdue','cancelled'];
                if (!in_array($newStatus, $allowed, true)) throw new RuntimeException('Ungültiger Status.');
                if ($iid <= 0) throw new RuntimeException('Ungültige Rechnung.');
                // Aktuellen Status laden, um doppelte Aktionen zu vermeiden
                $row = $pdo->prepare('SELECT invoice_number, status FROM invoices WHERE id = ?');
                $row->execute([$iid]);
                $cur = $row->fetch();
                if (!$cur) throw new RuntimeException('Rechnung nicht gefunden.');
                if ($cur['status'] === $newStatus) {
                    $flash = 'Status war bereits „' . $newStatus . '".';
                    $flashType = 'ok';
                    break;
                }
                // paid_date setzen/löschen je nach Status-Wechsel
                if ($newStatus === 'paid') {
                    $pdo->prepare("UPDATE invoices SET status='paid', paid_date=CURDATE() WHERE id=?")->execute([$iid]);
                } else {
                    $pdo->prepare('UPDATE invoices SET status=?, paid_date=NULL WHERE id=?')->execute([$newStatus, $iid]);
                }
                $labelMap = ['open'=>'In Bearbeitung','paid'=>'Bezahlt','overdue'=>'Überfällig','cancelled'=>'Storniert'];
                $flash = 'Rechnung ' . $cur['invoice_number'] . ' → ' . $labelMap[$newStatus] . '.';
                break;
            }
            // Backwards-Compat (falls noch alte Formulare existieren):
            case 'invoice_paid':
                $pdo->prepare("UPDATE invoices SET status='paid', paid_date=CURDATE() WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
                $flash = 'Rechnung als bezahlt markiert.';
                break;
            case 'invoice_delete': {
                admin_require_password($pdo, $currentUser);
                $iid = (int)($_POST['id'] ?? 0);
                $row = $pdo->prepare('SELECT invoice_number FROM invoices WHERE id = ?');
                $row->execute([$iid]);
                $r = $row->fetch();
                $pdo->prepare('DELETE FROM invoices WHERE id=?')->execute([$iid]);
                $flash = 'Rechnung ' . ($r['invoice_number'] ?? '#' . $iid) . ' gelöscht.';
                break;
            }

            // ---- Mitarbeiter (Firma) ----
            case 'employee_create': {
                $compId = (int)($_POST['company_user_id'] ?? 0);
                $fn = trim((string)($_POST['firstname'] ?? ''));
                $ln = trim((string)($_POST['lastname'] ?? ''));
                $em = trim((string)($_POST['email'] ?? '')) ?: null;
                $role = trim((string)($_POST['role'] ?? '')) ?: null;
                if (!$compId || $fn === '' || $ln === '') throw new RuntimeException('Firma, Vor- und Nachname sind Pflicht.');
                $pdo->prepare('INSERT INTO employees (company_user_id, firstname, lastname, email, role, is_active) VALUES (?,?,?,?,?,1)')
                    ->execute([$compId, $fn, $ln, $em, $role]);
                $flash = 'Mitarbeiter angelegt.';
                break;
            }
            case 'employee_delete':
                $pdo->prepare('DELETE FROM employees WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
                $flash = 'Mitarbeiter gelöscht.';
                break;

            default:
                throw new RuntimeException('Unbekannte Aktion: ' . $action);
        }
    } catch (Throwable $e) {
        $flash = $e->getMessage();
        $flashType = 'error';
    }

    $_SESSION['admin_flash']      = $flash;
    $_SESSION['admin_flash_type'] = $flashType;
    $back = $_POST['back_to_url'] ?? 'admin.php';
    header('Location: ' . $back);
    exit;
}

// Flash aus Session lesen (nach Redirect)
$flash = ''; $flashType = 'ok';
if (!empty($_SESSION['admin_flash'])) {
    $flash = $_SESSION['admin_flash'];
    $flashType = $_SESSION['admin_flash_type'] ?? 'ok';
    unset($_SESSION['admin_flash'], $_SESSION['admin_flash_type']);
}
