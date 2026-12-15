<?php
// Webhook WhatsApp Cloud API. Daftarkan URL file ini di Meta Developer > WhatsApp > Configuration.
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/wa.php';
require __DIR__ . '/../app/ai.php';
require __DIR__ . '/../app/stats.php';
require __DIR__ . '/../app/bot.php';

header('Content-Type: text/plain; charset=utf-8');

// --- Verifikasi webhook (GET). PHP mengubah titik pada nama parameter menjadi garis bawah.
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $mode = $_GET['hub_mode'] ?? $_GET['hub.mode'] ?? '';
    $tok = $_GET['hub_verify_token'] ?? $_GET['hub.verify_token'] ?? '';
    $challenge = $_GET['hub_challenge'] ?? $_GET['hub.challenge'] ?? '';
    if ($mode === 'subscribe' && hash_equals((string)cfg('wa_verify_token', 'e-setara-verify'), (string)$tok)) {
        echo $challenge;
    } else {
        http_response_code(403);
        echo 'Forbidden';
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }

$raw = file_get_contents('php://input') ?: '';
if (cfg('wa_app_secret') && !wa_verify_signature($raw)) {
    http_response_code(401);
    echo 'Invalid signature';
    exit;
}

// Balas 200 secepatnya agar Meta tidak mengirim ulang, lalu lanjut memproses.
ignore_user_abort(true);
set_time_limit(120);
ob_start();
echo 'ok';
header('Connection: close');
header('Content-Length: ' . ob_get_length());
ob_end_flush();
@flush();
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();

function normalize_wa_message(array $m): array
{
    switch ($m['type'] ?? '') {
        case 'text':
            return ['type' => 'text', 'text' => (string)($m['text']['body'] ?? '')];
        case 'image':
            return ['type' => 'image', 'mediaId' => $m['image']['id'] ?? '', 'mime' => $m['image']['mime_type'] ?? '', 'text' => $m['image']['caption'] ?? ''];
        case 'document':
            return ['type' => 'document', 'mediaId' => $m['document']['id'] ?? '', 'mime' => $m['document']['mime_type'] ?? '',
                'filename' => $m['document']['filename'] ?? null, 'text' => $m['document']['caption'] ?? ''];
        case 'interactive':
            $i = $m['interactive'] ?? [];
            return ['type' => 'text', 'text' => (string)($i['button_reply']['id'] ?? $i['list_reply']['id'] ?? '')];
        default:
            return ['type' => (string)($m['type'] ?? 'unknown'), 'text' => ''];
    }
}

try {
    $body = json_decode($raw, true) ?: [];
    foreach ($body['entry'] ?? [] as $entry) {
        foreach ($entry['changes'] ?? [] as $ch) {
            foreach ($ch['value']['messages'] ?? [] as $m) {
                $mid = (string)($m['id'] ?? '');
                $from = preg_replace('/\D/', '', (string)($m['from'] ?? ''));
                if ($mid === '' || $from === '') continue;
                try { // lewati pesan duplikat (Meta kadang mengirim ulang)
                    q('INSERT INTO seen_messages(id, seen_at) VALUES(?,?)', [$mid, now_ms()]);
                } catch (PDOException $e) {
                    if ((string)$e->getCode() === '23000') continue;
                    throw $e;
                }
                process_incoming($from, normalize_wa_message($m), 'wa_send_text');
            }
        }
    }
} catch (Throwable $e) {
    error_log('E-SETARA webhook error: ' . $e->getMessage());
}
