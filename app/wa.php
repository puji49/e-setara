<?php
const WA_GRAPH = 'https://graph.facebook.com/v21.0';

function wa_live(): bool { return (bool)(cfg('wa_token') && cfg('wa_phone_id')); }

// Permintaan HTTP sederhana lewat cURL. Mengembalikan [kodeHTTP, isi].
function http_request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 20): array
{
    if (!function_exists('curl_init')) return [0, 'Ekstensi cURL PHP tidak aktif'];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($resp === false) { $resp = curl_error($ch); $code = 0; }
    curl_close($ch);
    return [$code, (string)$resp];
}

function chunk_text(string $text, int $size = 3800): array
{
    $parts = [];
    $rest = $text;
    while (mb_strlen($rest) > $size) {
        $head = mb_substr($rest, 0, $size);
        $cut = mb_strrpos($head, "\n");
        if ($cut === false || $cut < $size / 2) $cut = $size;
        $parts[] = mb_substr($rest, 0, $cut);
        $rest = ltrim(mb_substr($rest, $cut));
    }
    $parts[] = $rest;
    return $parts;
}

function wa_send_text(string $to, string $body): void
{
    foreach (chunk_text($body) as $part) {
        log_msg($to, 'out', $part);
        if (!wa_live()) continue; // mode uji: hanya dicatat
        [$code, $resp] = http_request('POST', WA_GRAPH . '/' . cfg('wa_phone_id') . '/messages',
            ['Authorization: Bearer ' . cfg('wa_token'), 'Content-Type: application/json'],
            json_encode(['messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'text',
                'text' => ['body' => $part, 'preview_url' => false]], JSON_UNESCAPED_UNICODE));
        if ($code < 200 || $code >= 300) error_log("E-SETARA WA send gagal $code: $resp");
    }
}

// Unduh dokumen/foto kiriman warga dan simpan di storage/uploads (ID media Meta cepat kedaluwarsa).
function wa_save_media(string $mediaId, string $mime): ?string
{
    $ext = ['image/jpeg' => '.jpg', 'image/png' => '.png', 'image/webp' => '.webp', 'application/pdf' => '.pdf'];
    if (!wa_live() || !isset($ext[$mime])) return null;
    $auth = ['Authorization: Bearer ' . cfg('wa_token')];
    [$c1, $r1] = http_request('GET', WA_GRAPH . '/' . rawurlencode($mediaId), $auth);
    if ($c1 !== 200) return null;
    $url = json_decode($r1, true)['url'] ?? null;
    if (!$url) return null;
    [$c2, $bin] = http_request('GET', $url, $auth, null, 60);
    if ($c2 !== 200 || strlen($bin) > 10 * 1024 * 1024) return null;
    $name = bin2hex(random_bytes(16)) . $ext[$mime];
    return file_put_contents(UPLOAD_DIR . '/' . $name, $bin) === false ? null : $name;
}

function wa_verify_signature(string $rawBody): bool
{
    $sig = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
    $expected = 'sha256=' . hash_hmac('sha256', $rawBody, (string)cfg('wa_app_secret'));
    return hash_equals($expected, $sig);
}
