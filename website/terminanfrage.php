<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, bool $accepted): void {
    http_response_code($status);
    echo json_encode(['accepted' => $accepted]);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, false);
}
if (!in_array($_SERVER['HTTP_ORIGIN'] ?? '', [
    'https://shiatsu-kellner.at', 'https://www.shiatsu-kellner.at',
], true)) {
    respond(403, false);
}
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 16000) {
    respond(413, false);
}
$data = json_decode((string) file_get_contents('php://input', false, null, 0, 16001), true);
if (!is_array($data) || !empty($data['website']) || ($data['consent'] ?? null) !== true ||
    (!is_bool($data['terms'] ?? null) || !is_bool($data['workshop'] ?? null)) ||
    (!$data['workshop'] && !$data['terms'])) {
    respond(422, false);
}

$limits = [
    'firstName' => 80, 'lastName' => 80, 'email' => 180, 'phone' => 50,
    'service' => 160, 'duration' => 50, 'location' => 90,
    'date' => 10, 'time' => 5, 'message' => 1000,
    'invoiceStreet' => 180, 'invoiceZip' => 12, 'invoiceCity' => 100,
];
$fields = [];
foreach ($limits as $key => $limit) {
    $value = $data[$key] ?? '';
    if (!is_string($value) || strlen($value) > $limit * 4 ||
        preg_match('/[\x00-\x1f\x7f]/', $key === 'message' ? str_replace(["\r", "\n", "\t"], '', $value) : $value)) {
        respond(422, false);
    }
    $fields[$key] = trim($value);
}
$email = $fields['email'];
if ($fields['firstName'] === '' || $fields['lastName'] === '' || $fields['service'] === '' ||
    strlen($email) > 180 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(422, false);
}

// Like the existing visitor counter, keep temporary state outside public access.
$guard = "<?php http_response_code(404); exit; ?>\n";
$statePath = __DIR__ . '/statistik/privat/anfrage-pruefung.php';
umask(0077);
$state = @fopen($statePath, 'c+');
if ($state === false || !flock($state, LOCK_EX)) {
    respond(507, false);
}
$contents = (string) stream_get_contents($state);
$entries = json_decode(substr($contents, strlen($guard)), true);
$now = time();
$entries = array_filter(is_array($entries) ? $entries : [], static function ($time) use ($now) {
    return is_int($time) && $time > $now - 900;
});
$client = hash('sha256', __FILE__ . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
$fingerprint = $client . ':' . hash('sha256', json_encode([$fields, $data['terms'], $data['workshop']]));
if (isset($entries[$fingerprint])) {
    respond(200, true);
}
$recent = count(array_filter(array_keys($entries), static function ($key) use ($client) {
    return strpos((string) $key, $client . ':') === 0;
}));
if ($recent >= 5 || count($entries) >= 60) {
    respond(429, false);
}

$invoice = array_filter([
    $fields['invoiceStreet'],
    trim($fields['invoiceZip'] . ' ' . $fields['invoiceCity']),
]);
$body = implode("\n", [
    'Neue Anfrage über shiatsu-kellner.at', '',
    'Angebot: ' . $fields['service'],
    'Dauer: ' . $fields['duration'],
    'Wunschort: ' . $fields['location'],
    'Wunschdatum: ' . ($fields['date'] ?: 'Nach Vereinbarung'),
    'Wunschzeit: ' . ($fields['time'] ?: 'Nach Vereinbarung'), '',
    'Name: ' . $fields['firstName'] . ' ' . $fields['lastName'],
    'E-Mail: ' . $email,
    'Telefon: ' . ($fields['phone'] ?: 'Nicht angegeben'),
    ...($invoice ? ['', 'Rechnungsanschrift:', ...$invoice] : []),
    ...($data['terms'] && !$data['workshop'] ? ['', 'AGB für den persönlich vereinbarten und bestätigten Einzeltermin einschließlich der 24-Stunden-Absageregelung akzeptiert: https://shiatsu-kellner.at/agb/'] : []),
    '', $fields['message'],
]);
if (!function_exists('mail')) {
    respond(501, false);
}
$accepted = @mail(
    'daniela@shiatsu-kellner.at',
    'Terminanfrage ueber deine Website',
    wordwrap(base64_encode($body), 76, "\r\n", true),
    implode("\r\n", [
        'From: Shiatsu Praxis <daniela@shiatsu-kellner.at>',
        'Reply-To: ' . $email,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ]),
    '-fdaniela@shiatsu-kellner.at'
);
if ($accepted) {
    $entries[$fingerprint] = $now;
}
rewind($state);
ftruncate($state, 0);
fwrite($state, $guard . json_encode($entries));
fflush($state);
fclose($state);
respond($accepted ? 200 : 503, $accepted);
