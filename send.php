<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Ongeldige aanvraag.']);
    exit;
}

// Honeypot: dit veld is verborgen voor normale bezoekers maar wordt vaak door spambots ingevuld.
if (!empty($_POST['website'])) {
    echo json_encode(['ok' => true, 'message' => 'Je aanmelding is verzonden!']);
    exit;
}

foreach (['minecraft_name', 'email', 'motivation', 'platform', 'rules_agreement'] as $name) {
    if (isset($_POST[$name]) && !is_string($_POST[$name])) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'message' => 'Vul alle velden correct in.']);
        exit;
    }
}
$minecraft = trim((string)($_POST['minecraft_name'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));
$motivation = trim((string)($_POST['motivation'] ?? ''));
$platform = trim((string)($_POST['platform'] ?? ''));
$rulesAgreement = (string)($_POST['rules_agreement'] ?? '');

$allowedPlatforms = ['Java Edition', 'Bedrock Edition'];
if ($minecraft === '' || $motivation === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email) || !in_array($platform, $allowedPlatforms, true) || $rulesAgreement !== '1') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Vul alle velden correct in.']);
    exit;
}

// Beperk invoerlengtes om misbruik te voorkomen.
if (mb_strlen($minecraft) > 100 || mb_strlen($email) > 254 || mb_strlen($motivation) > 5000) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Een of meer velden zijn te lang.']);
    exit;
}

$to = 'info@bendemen.nl';
$subject = '[!] Aanmelding HVMC';
$body = "[!] Aanmelding HVMC\n\n" .
        "Minecraft Naam: {$minecraft}\n" .
        "Emailadres voor Reactie: {$email}\n" .
        "Platform: {$platform}\n" .
        "Akkoord met Server Regels: Ja\n\n" .
        "Speel Motivatie\n" .
        "{$motivation}\n";

$headers = [
    'From: Hero\'s Vault <automail@hvmc.nl>',
    'Reply-To: ' . $email,
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8'
];

$sent = mail($to, $subject, $body, implode("\r\n", $headers));

if (!$sent) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'De e-mail kon niet worden verzonden. Probeer het later opnieuw.']);
    exit;
}

echo json_encode(['ok' => true, 'message' => 'Je aanmelding is verzonden!']);
