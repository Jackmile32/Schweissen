<?php
// =====================================================================
// _helpers.php — Gemeinsame Hilfsfunktionen
// =====================================================================
declare(strict_types=1);

/** HTML-Escape kurz */
function e(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** Datum DE-Format (15.05.2026) */
function fmtDate(?string $iso): string {
    if (empty($iso)) return '—';
    try { return (new DateTime($iso))->format('d.m.Y'); }
    catch (Exception $e) { return '—'; }
}

/** Tag-Zahl aus ISO-Datum (z.B. "16") */
function dayNum(?string $iso): string {
    if (empty($iso)) return '—';
    try { return (new DateTime($iso))->format('d'); }
    catch (Exception $e) { return '—'; }
}

/** Monat kurz (DE) z.B. "MAI" */
function monthShortDe(?string $iso): string {
    static $months = [1=>'JAN',2=>'FEB',3=>'MRZ',4=>'APR',5=>'MAI',6=>'JUN',7=>'JUL',8=>'AUG',9=>'SEP',10=>'OKT',11=>'NOV',12=>'DEZ'];
    if (empty($iso)) return '';
    try { $m = (int)(new DateTime($iso))->format('n'); return $months[$m] ?? ''; }
    catch (Exception $e) { return ''; }
}

/** Zeit HH:MM */
function fmtTime(?string $time): string {
    if (empty($time)) return '';
    return substr($time, 0, 5);
}

/** Zeitspanne "08:30 – 12:00" */
function fmtTimeRange(?string $start, ?string $end): string {
    $a = fmtTime($start);
    $b = fmtTime($end);
    if ($a && $b) return $a.' – '.$b;
    return $a ?: '';
}

/** Tage bis Datum (negativ = vergangen) */
function daysUntil(?string $iso): ?int {
    if (empty($iso)) return null;
    try {
        $today = new DateTime('today');
        $target = new DateTime($iso);
        return (int)$today->diff($target)->format('%r%a');
    } catch (Exception $e) { return null; }
}

/** Heute formatiert + Zeit */
function fmtTodayLabel(?string $iso, ?string $time): string {
    if (empty($iso)) return '—';
    $days = daysUntil($iso);
    $timeFmt = fmtTime($time);
    if ($days === 0) {
        return 'Heute' . ($timeFmt ? ' · '.$timeFmt : '');
    } elseif ($days === 1) {
        return 'Morgen' . ($timeFmt ? ' · '.$timeFmt : '');
    } else {
        return fmtDate($iso) . ($timeFmt ? ' · '.$timeFmt : '');
    }
}

/** Euro-Betrag formatieren: 1234.56 → "1.234,56 €" */
function fmtEur(float $amount): string {
    return number_format($amount, 2, ',', '.').' €';
}

/** Datei-Größe in KB lesbar machen */
function fmtFileSize(?int $kb): string {
    if (!$kb) return '';
    if ($kb >= 1024) return number_format($kb/1024, 1, ',', '.') . ' MB';
    return $kb . ' KB';
}

/** Sicheres CSRF-Token erzeugen / prüfen */
function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfCheck(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], (string)$token)) {
        http_response_code(403);
        die('CSRF-Token ungültig. Bitte Seite neu laden.');
    }
}

/** Cert-Status berechnen aus valid_until */
function calcCertStatus(?string $validUntil): string {
    if (empty($validUntil)) return 'valid';
    $days = daysUntil($validUntil);
    if ($days === null) return 'valid';
    if ($days < 0) return 'expired';
    if ($days <= 90) return 'expiring';
    return 'valid';
}

/** Initialen aus Namen */
function initials(string $first, string $last): string {
    return strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1));
}
