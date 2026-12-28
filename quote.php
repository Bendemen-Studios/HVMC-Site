<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, bool $ok, string $message): void {
    http_response_code($status);
    echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}
function field(string $name): string {
    $value = $_POST[$name] ?? '';
    if (!is_string($value)) {
        respond(422, false, 'Vul alle velden correct in.');
    }
    return trim($value);
}
function rangeInt(string $name, int $min, int $max): int {
    $number = filter_var(field($name), FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    if ($number === false) {
        respond(422, false, 'Vul geldige aantallen in.');
    }
    return $number;
}
function pcRateCents(int $count): int {
    if ($count <= 10) return 200;
    if ($count <= 50) return 150;
    if ($count <= 100) return 100;
    if ($count <= 250) return 50;
    return 25;
}
function euros(int $cents): string {
    return '€ ' . number_format($cents / 100, 2, ',', '.');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, false, 'Ongeldige aanvraag.');
}
if (field('website') !== '') {
    respond(200, true, 'Je offerteaanvraag is ontvangen.');
}
$organization = field('organization');
$contact = field('contact');
$email = field('email');
$phone = field('phone');
$type = field('license_type');
$notes = field('notes');

if ($organization === '' || $contact === '' || strlen($organization) > 640 ||
    strlen($contact) > 480 || strlen($email) > 254 || strlen($phone) > 160 ||
    strlen($notes) > 8000 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    preg_match('/[\r\n]/', $email) || !in_array($type, ['fixed', 'unlimited'], true)) {
    respond(422, false, 'Vul alle velden correct in.');
}
$accounts = rangeInt('account_count', 0, 1000);
$pcs = $type === 'fixed' ? rangeInt('pc_count', 1, 1000000) : null;
$monthly = $pcs === null ? 'Op aanvraag' : euros($pcs * pcRateCents($pcs)) . ' per maand';
$accountTotal = euros($accounts * 2000) . ' eenmalig';

// Short session-based rate limit, in addition to the honeypot.
if (!session_start(['cookie_httponly' => true, 'cookie_secure' => true, 'cookie_samesite' => 'Lax', 'use_strict_mode' => true])) {
    respond(503, false, 'Verzenden tijdelijk niet beschikbaar.');
}
if (time() - (int)($_SESSION['hvmc_quote_last_sent'] ?? 0) < 30) {
    session_write_close();
    respond(429, false, 'Wacht 30 seconden voordat je opnieuw een offerte aanvraagt.');
}
$_SESSION['hvmc_quote_last_sent'] = time();
session_write_close();

$body = implode("\n", [
    'Nieuwe offerteaanvraag HVMC School Launcher', '',
    'Organisatie: ' . $organization,
    'Contactpersoon: ' . $contact,
    'E-mailadres: ' . $email,
    'Telefoon: ' . ($phone !== '' ? $phone : 'Niet opgegeven'),
    'PC-licenties: ' . ($pcs === null ? 'Onbeperkt (op aanvraag)' : (string)$pcs),
    'Indicatie licentiekosten: ' . $monthly,
    'Minecraft-accounts: ' . $accounts,
    'Aanschafkosten accounts: ' . $accountTotal,
    '', 'Opmerkingen:', $notes !== '' ? $notes : 'Geen'
]);
$headers = [
    "From: Hero's Vault <automail@hvmc.nl>",
    'Reply-To: ' . $email,
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8'
];
$sent = mail('info@bendemen.nl', '[HVMC] Nieuwe offerteaanvraag School Launcher', $body, implode("\r\n", $headers));
if (!$sent) {
    respond(500, false, 'De offerteaanvraag kon niet worden verzonden. Probeer het later opnieuw.');
}
respond(200, true, 'Bedankt! Je offerteaanvraag is verzonden.');
