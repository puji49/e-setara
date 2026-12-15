<?php
// Mesin percakapan (menu & formulir) E-SETARA.
const MAX_DOCS = 5;

function footer_text(): string { return "\n\nKetik *0* untuk kembali ke menu."; }

function menu_text(): string
{
    $c = content();
    $items = [];
    foreach ($c['mainMenu'] as $i => $m) $items[] = ($i + 1) . '. ' . $m;
    return $c['welcome'] . "\n\n" . implode("\n", $items) .
        "\n\nKetik angka pilihan Anda. Ketik *0* kapan saja untuk kembali ke menu.";
}

function get_session(string $phone): array
{
    $r = row('SELECT * FROM sessions WHERE phone=?', [$phone]);
    return $r ? ['state' => $r['state'], 'data' => json_decode((string)$r['data'], true) ?: []]
              : ['state' => 'MENU', 'data' => []];
}
function save_session(string $phone, array $s): void
{
    q('REPLACE INTO sessions(phone, state, data, updated_at) VALUES(?,?,?,?)',
        [$phone, $s['state'], json_encode($s['data'], JSON_UNESCAPED_UNICODE), now_ms()]);
}

function next_no(string $prefix, string $table, string $col): string
{
    $ymd = date('ymd');
    $max = val("SELECT MAX($col) FROM $table WHERE $col LIKE ?", ["$prefix-$ymd-%"]);
    $n = $max ? ((int)substr((string)$max, -4)) + 1 : 1;
    return sprintf('%s-%s-%04d', $prefix, $ymd, $n);
}

function mask_nik(?string $nik): string
{
    return $nik ? substr($nik, 0, 4) . '********' . substr($nik, -4) : '-';
}
function kec_list(): string
{
    $o = [];
    foreach (content()['kecamatan'] as $i => $k) $o[] = ($i + 1) . '. ' . $k;
    return implode("\n", $o);
}
function id_date(int $ms): string
{
    $b = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $t = (int)($ms / 1000);
    return date('j', $t) . ' ' . $b[(int)date('n', $t) - 1] . ' ' . date('Y', $t);
}
function pick_kecamatan(string $v): string
{
    return ctype_digit($v) ? (content()['kecamatan'][(int)$v - 1] ?? '') : '';
}

// ---- Definisi langkah formulir ----
function request_steps(): array
{
    $n = count(content()['kecamatan']);
    return [
        ['key' => 'name', 'q' => '1/6 Nama lengkap (sesuai KTP):', 'check' => fn($v) => mb_strlen($v) >= 3 ? null : 'Nama minimal 3 karakter.'],
        ['key' => 'nik', 'q' => '2/6 NIK (16 digit):', 'norm' => fn($v, $p) => preg_replace('/\D/', '', $v),
            'check' => fn($v) => preg_match('/^\d{16}$/', $v) ? null : 'NIK harus 16 digit angka.'],
        ['key' => 'address', 'q' => '3/6 Alamat lengkap (jalan, RT/RW, kelurahan):', 'check' => fn($v) => mb_strlen($v) >= 8 ? null : 'Alamat terlalu singkat.'],
        ['key' => 'kecamatan', 'q' => fn() => "4/6 Pilih kecamatan (ketik angka):\n" . kec_list(),
            'norm' => fn($v, $p) => pick_kecamatan($v), 'check' => fn($v) => $v !== '' ? null : "Pilih angka 1-$n."],
        ['key' => 'hp', 'q' => '5/6 No. HP aktif (ketik *1* untuk memakai nomor WhatsApp ini):',
            'norm' => fn($v, $p) => $v === '1' ? $p : preg_replace('/[^\d+]/', '', $v),
            'check' => fn($v) => preg_match('/^\+?\d{9,15}$/', $v) ? null : 'Nomor HP tidak valid.'],
        ['key' => 'detail', 'q' => '6/6 Jelaskan singkat bantuan/layanan yang diajukan:', 'check' => fn($v) => mb_strlen($v) >= 5 ? null : 'Mohon jelaskan lebih rinci.'],
    ];
}
function complaint_steps(): array
{
    $n = count(content()['kecamatan']);
    return [
        ['key' => 'name', 'q' => '1/3 Nama Anda (ketik *-* jika ingin anonim):', 'check' => fn($v) => mb_strlen($v) >= 1 ? null : 'Isi nama atau ketik -.'],
        ['key' => 'kecamatan', 'q' => fn() => "2/3 Lokasi kejadian, pilih kecamatan (ketik angka):\n" . kec_list(),
            'norm' => fn($v, $p) => pick_kecamatan($v), 'check' => fn($v) => $v !== '' ? null : "Pilih angka 1-$n."],
        ['key' => 'text', 'q' => '3/3 Tuliskan isi pengaduan Anda selengkap mungkin:', 'check' => fn($v) => mb_strlen($v) >= 10 ? null : 'Mohon jelaskan lebih rinci (min. 10 karakter).'],
    ];
}
function ask_step(array $step): string
{
    return $step['q'] instanceof Closure ? ($step['q'])() : $step['q'];
}
function start_flow(array &$s, string $flow, array $steps): string
{
    $s['state'] = 'FORM';
    $s['data']['flow'] = $flow;
    $s['data']['step'] = 0;
    $s['data']['form'] = $s['data']['form'] ?? [];
    return ask_step($steps[0]);
}

function summary_text(array $f): string
{
    return "*Ringkasan Pengajuan*\n\nLayanan: {$f['service']}\nNama: {$f['name']}\nNIK: " . mask_nik($f['nik'] ?? null) .
        "\nAlamat: {$f['address']}\nKecamatan: {$f['kecamatan']}\nNo. HP: {$f['hp']}\nKeperluan: {$f['detail']}\n" .
        'Dokumen: ' . count($f['docs'] ?? []) . " berkas\n\nKetik *1* untuk KIRIM atau *2* untuk BATAL.";
}

function create_request(string $phone, array $f): string
{
    for ($i = 0; $i < 5; $i++) {
        $reg = next_no('REG', 'requests', 'reg_no');
        $t = now_ms();
        try {
            q('INSERT INTO requests(reg_no,phone,service,name,nik,address,kecamatan,hp,detail,status,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',
                [$reg, $phone, $f['service'], $f['name'], $f['nik'], $f['address'], $f['kecamatan'], $f['hp'], $f['detail'], 'Diterima', $t, $t]);
            break;
        } catch (PDOException $e) {
            if ((string)$e->getCode() !== '23000' || $i === 4) throw $e;
        }
    }
    foreach ($f['docs'] ?? [] as $d) {
        q('INSERT INTO documents(reg_no,file,mime,filename,created_at) VALUES(?,?,?,?,?)',
            [$reg, $d['file'] ?? null, $d['mime'] ?? null, $d['filename'] ?? null, $t]);
    }
    return $reg;
}
function create_complaint(string $phone, array $f): string
{
    for ($i = 0; $i < 5; $i++) {
        $no = next_no('ADU', 'complaints', 'ticket_no');
        $t = now_ms();
        try {
            q('INSERT INTO complaints(ticket_no,phone,name,kecamatan,text,status,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?)',
                [$no, $phone, $f['name'], $f['kecamatan'], $f['text'], 'Baru', $t, $t]);
            return $no;
        } catch (PDOException $e) {
            if ((string)$e->getCode() !== '23000' || $i === 4) throw $e;
        }
    }
    return $no;
}

function free_text(string $text): array
{
    $low = mb_strtolower($text);
    if (preg_match('/(cek|lacak|status)/u', $low)) return ['go' => 'STATUS_ASK'];
    if (preg_match('/(adu|lapor|komplain|keluh)/u', $low)) return ['go' => 'COMPLAINT'];
    if (preg_match('/(petugas|admin|operator|manusia)/u', $low)) return ['go' => 'HUMAN'];
    $faq = match_faq($text);
    if ($faq) return ['text' => $faq . "\n\nKetik *0* untuk menu utama."];
    $ai = answer_with_ai($text);
    if ($ai) return ['text' => $ai . "\n\n_Jawaban otomatis. Untuk bantuan lebih lanjut ketik *11* (Hubungi Petugas) atau *0* untuk menu._"];
    return ['text' => "Maaf, kami belum menemukan jawaban untuk pertanyaan tersebut. Silakan pilih menu di bawah, atau ketik *11* untuk berbicara dengan petugas.\n\n" . menu_text()];
}

// Titik masuk: menerima 1 pesan warga, mengembalikan array balasan.
function bot_handle(string $phone, array $msg): array
{
    $c = content();
    $s = get_session($phone);
    $type = $msg['type'] ?? 'text';
    $text = trim((string)($msg['text'] ?? ''));
    $low = mb_strtolower($text);
    $out = [];
    $finish = function () use (&$s, &$out, $phone) { save_session($phone, $s); return $out; };

    // Perintah global
    if ($type === 'text' && in_array($low, ['0', 'menu', 'batal'], true)) {
        $s['state'] = 'MENU';
        $s['data'] = [];
        $out[] = menu_text();
        return $finish();
    }
    if ($s['state'] === 'HUMAN') return $finish(); // petugas membalas lewat dashboard

    switch ($s['state']) {
        case 'SVC_SELECT':
            $n = ctype_digit($low) ? (int)$low : 0;
            if ($n < 1 || $n > count($c['services'])) {
                $out[] = 'Pilihan tidak valid. Ketik angka 1-' . count($c['services']) . ' atau *0* untuk menu.';
                break;
            }
            $svc = $c['services'][$n - 1];
            $s['data'] = ['form' => ['service' => $svc]];
            $out[] = "Anda memilih: *$svc*\n\nSilakan lengkapi data berikut, satu per satu. Data Anda hanya dipakai untuk memproses layanan.\n\n" .
                start_flow($s, 'request', request_steps());
            break;

        case 'FORM':
            $steps = ($s['data']['flow'] ?? '') === 'request' ? request_steps() : complaint_steps();
            $step = $steps[$s['data']['step']] ?? null;
            if (!$step) { $s['state'] = 'MENU'; $s['data'] = []; $out[] = menu_text(); break; }
            if ($type !== 'text') { $out[] = 'Mohon jawab dengan teks.'; break; }
            $val = isset($step['norm']) ? ($step['norm'])($text, $phone) : $text;
            $err = ($step['check'])($val);
            if ($err) { $out[] = $err; break; }
            $s['data']['form'][$step['key']] = $val;
            $s['data']['step']++;
            if ($s['data']['step'] < count($steps)) {
                $out[] = ask_step($steps[$s['data']['step']]);
            } elseif ($s['data']['flow'] === 'request') {
                $s['data']['form']['docs'] = [];
                $s['state'] = 'DOCS';
                $out[] = 'Kirim foto/PDF dokumen pendukung (KTP, KK, dll) satu per satu, maksimal ' . MAX_DOCS . " berkas.\nKetik *SELESAI* bila sudah, atau *LEWATI* bila tidak ada.";
            } else {
                $no = create_complaint($phone, $s['data']['form']);
                $out[] = "✅ *Pengaduan diterima*\nNomor tiket: *$no*\n\nPengaduan Anda akan ditindaklanjuti petugas. Simpan nomor tiket dan cek perkembangannya lewat menu *9*." . footer_text();
                $s['state'] = 'MENU';
                $s['data'] = [];
            }
            break;

        case 'DOCS':
            if ($type === 'image' || $type === 'document') {
                $s['data']['form']['docs'][] = [
                    'file' => $msg['file'] ?? null,
                    'mime' => $msg['mime'] ?? null,
                    'filename' => $msg['filename'] ?? ($type === 'image' ? 'foto' : 'dokumen'),
                ];
                $cnt = count($s['data']['form']['docs']);
                if ($cnt >= MAX_DOCS) {
                    $s['state'] = 'CONFIRM';
                    $out[] = "Dokumen ke-$cnt diterima (batas maksimal).";
                    $out[] = summary_text($s['data']['form']);
                } else {
                    $out[] = "Dokumen ke-$cnt diterima. Kirim lagi atau ketik *SELESAI*.";
                }
            } elseif (in_array($low, ['selesai', 'lewati', 'ok', 'sudah'], true)) {
                $s['state'] = 'CONFIRM';
                $out[] = summary_text($s['data']['form']);
            } else {
                $out[] = 'Kirim foto/PDF dokumen, atau ketik *SELESAI* / *LEWATI*.';
            }
            break;

        case 'CONFIRM':
            if ($low === '1') {
                $f = $s['data']['form'];
                $reg = create_request($phone, $f);
                $out[] = "✅ *Pengajuan berhasil diterima*\n\nNo. Registrasi: *$reg*\nJenis Layanan: {$f['service']}\nStatus: Diterima\n\nSimpan nomor registrasi ini. Cek perkembangan lewat menu *9* (Cek Status Permohonan)." . footer_text();
                $s['state'] = 'MENU';
                $s['data'] = [];
            } elseif ($low === '2') {
                $out[] = 'Pengajuan dibatalkan.' . footer_text();
                $s['state'] = 'MENU';
                $s['data'] = [];
            } else {
                $out[] = 'Ketik *1* untuk KIRIM atau *2* untuk BATAL.';
            }
            break;

        case 'STATUS_ASK':
            $no = strtoupper(preg_replace('/\s/', '', $text));
            $r = row('SELECT * FROM requests WHERE reg_no=?', [$no]);
            $cp = $r ? null : row('SELECT * FROM complaints WHERE ticket_no=?', [$no]);
            if ($r) {
                $out[] = "*Status Permohonan*\n\nNo. Registrasi: {$r['reg_no']}\nJenis Layanan: {$r['service']}\nTanggal Pengajuan: " . id_date((int)$r['created_at']) .
                    "\nStatus: *{$r['status']}*\n" . ($r['note'] ? "Keterangan: {$r['note']}\n" : '') . footer_text();
                $s['state'] = 'MENU';
                $s['data'] = [];
            } elseif ($cp) {
                $out[] = "*Status Pengaduan*\n\nNomor Tiket: {$cp['ticket_no']}\nTanggal: " . id_date((int)$cp['created_at']) .
                    "\nStatus: *{$cp['status']}*\n" . ($cp['note'] ? "Keterangan: {$cp['note']}\n" : '') . footer_text();
                $s['state'] = 'MENU';
                $s['data'] = [];
            } else {
                $out[] = 'Nomor tidak ditemukan. Periksa kembali (contoh: REG-261215-0001 atau ADU-261215-0001), atau ketik *0* untuk menu.';
            }
            break;

        case 'SPM_MENU':
            $n = ctype_digit($low) ? (int)$low : 0;
            $out[] = ($n >= 1 && $n <= 5)
                ? spm_text($n) . "\n\nKetik angka 1-5 untuk data lain, atau *0* untuk menu."
                : 'Pilihan tidak valid. Ketik angka 1-5 atau *0* untuk menu.';
            break;

        default: // MENU
            if ($type !== 'text') { $out[] = 'Maaf, di menu ini kami hanya menerima teks. Ketik *0* untuk menu utama.'; break; }
            if (mb_strlen($low) < 30 && preg_match('/^(hai|halo|hi|hello|p|assalamualaikum|selamat (pagi|siang|sore|malam))\b/u', $low)) {
                $out[] = menu_text();
                break;
            }
            $n = preg_match('/^\d{1,2}$/', $low) ? (int)$low : 0;
            $go = null;
            $info = $c['info'];
            if ($n === 1) $out[] = $info['bansos'] . footer_text();
            elseif ($n === 2) $go = 'SVC_SELECT';
            elseif ($n === 3) $go = 'COMPLAINT';
            elseif ($n === 4) $out[] = $info['dtks'] . footer_text();
            elseif ($n === 5) $out[] = $info['rehab'] . footer_text();
            elseif ($n === 6) $out[] = $info['disabilitas'] . footer_text();
            elseif ($n === 7) $out[] = $info['lansia'] . footer_text();
            elseif ($n === 8) $out[] = $info['bencana'] . footer_text();
            elseif ($n === 9) $go = 'STATUS_ASK';
            elseif ($n === 10) $go = 'SPM_MENU';
            elseif ($n === 11) $go = 'HUMAN';
            else {
                $r = free_text($text);
                if (isset($r['go'])) $go = $r['go']; else $out[] = $r['text'];
            }
            if ($go === 'SVC_SELECT') {
                $s['state'] = 'SVC_SELECT';
                $opts = [];
                foreach ($c['services'] as $i => $x) $opts[] = ($i + 1) . '. ' . $x;
                $out[] = "*Pengajuan Layanan Sosial*\nSilakan pilih jenis layanan:\n\n" . implode("\n", $opts) . "\n\nKetik angka pilihan, atau *0* untuk menu.";
            } elseif ($go === 'COMPLAINT') {
                $s['data'] = ['form' => []];
                $out[] = "*Pengaduan Pelayanan*\nKami siap menerima pengaduan Anda.\n\n" . start_flow($s, 'complaint', complaint_steps());
            } elseif ($go === 'STATUS_ASK') {
                $s['state'] = 'STATUS_ASK';
                $out[] = 'Ketik *nomor registrasi/tiket* Anda (contoh: REG-261215-0001).';
            } elseif ($go === 'SPM_MENU') {
                $s['state'] = 'SPM_MENU';
                $out[] = "*Data & Capaian SPM Bidang Sosial*\nPilih data yang ingin ditampilkan:\n\n1. Ringkasan Capaian SPM\n2. Capaian per Jenis Layanan\n3. Capaian per Kecamatan\n4. Grafik Capaian Bulanan\n5. Rekapitulasi Tahunan\n\nKetik angka 1-5, atau *0* untuk menu.";
            } elseif ($go === 'HUMAN') {
                $s['state'] = 'HUMAN';
                $out[] = 'Anda terhubung ke *petugas Dinas Sosial*. Tulis pesan Anda; petugas akan membalas pada jam kerja (' . $c['office']['hours'] . ").\n\nKetik *0* kapan saja untuk kembali ke bot.";
            }
    }
    return $finish();
}

// Proses 1 pesan masuk: simpan media, catat, jalankan bot, kirim balasan lewat $send(phone, text).
function process_incoming(string $phone, array $msg, callable $send): array
{
    return with_phone_lock($phone, function () use ($phone, $msg, $send) {
        if (in_array($msg['type'], ['image', 'document'], true) && !empty($msg['mediaId'])) {
            $msg['file'] = wa_save_media((string)$msg['mediaId'], (string)($msg['mime'] ?? ''));
        }
        $label = ($msg['type'] ?? 'text') === 'text' ? (string)($msg['text'] ?? '')
            : '[' . $msg['type'] . (!empty($msg['filename']) ? ': ' . $msg['filename'] : '') . ']';
        log_msg($phone, 'in', $label);
        $replies = bot_handle($phone, $msg);
        foreach ($replies as $r) $send($phone, $r);
        return $replies;
    });
}
