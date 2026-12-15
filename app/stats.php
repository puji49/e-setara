<?php
// Perhitungan statistik SPM. Pengelompokan tanggal dilakukan di PHP agar sama di MySQL & SQLite.

function year_now(): int { return (int)date('Y'); }
function pct($a, $b): float { return $b ? round($a / $b * 100, 1) : 0.0; }

function stat_spm(): array
{
    $total = (int)val('SELECT COUNT(*) FROM requests');
    $done = (int)val("SELECT COUNT(*) FROM requests WHERE status='Selesai'");
    $target = (int)get_setting('spm_target', cfg('spm_target', 0));
    return ['total' => $total, 'done' => $done, 'target' => $target, 'pct' => $target ? pct($done, $target) : null];
}

function stat_group(string $col): array
{
    $rs = rows("SELECT $col AS name, COUNT(*) AS total,
                SUM(CASE WHEN status='Selesai' THEN 1 ELSE 0 END) AS done
                FROM requests GROUP BY $col ORDER BY total DESC");
    return array_map(fn($r) => ['name' => $r['name'], 'total' => (int)$r['total'], 'done' => (int)$r['done']], $rs);
}
function stat_by_service(): array { return stat_group('service'); }
function stat_by_kecamatan(): array { return stat_group('kecamatan'); }
function stat_by_status(): array
{
    return array_map(fn($r) => ['name' => $r['name'], 'total' => (int)$r['total']],
        rows('SELECT status AS name, COUNT(*) AS total FROM requests GROUP BY status'));
}
function stat_complaints(): array
{
    return array_map(fn($r) => ['name' => $r['name'], 'total' => (int)$r['total']],
        rows('SELECT status AS name, COUNT(*) AS total FROM complaints GROUP BY status'));
}

function stat_monthly(?int $year = null): array
{
    $year = $year ?? year_now();
    $out = [];
    for ($i = 1; $i <= 12; $i++) $out[$i] = ['month' => $i, 'total' => 0, 'done' => 0];
    foreach (rows('SELECT created_at, status FROM requests') as $r) {
        $t = (int)((int)$r['created_at'] / 1000);
        if ((int)date('Y', $t) !== $year) continue;
        $m = (int)date('n', $t);
        $out[$m]['total']++;
        if ($r['status'] === 'Selesai') $out[$m]['done']++;
    }
    return array_values($out);
}

function stat_yearly(): array
{
    $by = [];
    foreach (rows('SELECT created_at, status FROM requests') as $r) {
        $y = date('Y', (int)((int)$r['created_at'] / 1000));
        $by[$y] = $by[$y] ?? ['name' => $y, 'total' => 0, 'done' => 0];
        $by[$y]['total']++;
        if ($r['status'] === 'Selesai') $by[$y]['done']++;
    }
    ksort($by);
    return array_values($by);
}

function bar_text($p): string
{
    $n = (int)round(max(0, min(100, $p)) / 10);
    return str_repeat('█', $n) . str_repeat('░', 10 - $n);
}

function spm_text(int $n): string
{
    $year = year_now();
    $mo = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    if ($n === 1) {
        $s = stat_spm();
        return "*Ringkasan Capaian SPM $year*\n\nTotal permohonan masuk: {$s['total']}\nLayanan terselesaikan: {$s['done']}\n" .
            'Target SPM: ' . ($s['target'] ?: 'belum ditetapkan') . "\n" .
            ($s['pct'] !== null ? "Capaian: *{$s['pct']}%* dari target\n" . bar_text($s['pct']) : '');
    }
    if ($n === 2) {
        $rs = stat_by_service();
        if (!$rs) return "*Capaian per Jenis Layanan*\n\nBelum ada data permohonan.";
        return "*Capaian per Jenis Layanan*\n\n" . implode("\n", array_map(
            fn($r) => "• {$r['name']}: {$r['done']}/{$r['total']} selesai (" . pct($r['done'], $r['total']) . '%)', $rs));
    }
    if ($n === 3) {
        $rs = stat_by_kecamatan();
        if (!$rs) return "*Capaian per Kecamatan*\n\nBelum ada data permohonan.";
        return "*Capaian per Kecamatan*\n\n" . implode("\n", array_map(
            fn($r) => "• {$r['name']}: {$r['done']}/{$r['total']} (" . pct($r['done'], $r['total']) . "%)\n  " . bar_text(pct($r['done'], $r['total'])), $rs));
    }
    if ($n === 4) {
        $rs = array_values(array_filter(stat_monthly($year), fn($r) => $r['total'] > 0));
        if (!$rs) return "*Grafik Capaian Bulanan $year*\n\nBelum ada data permohonan.";
        return "*Grafik Capaian Bulanan $year*\n(persentase layanan selesai dari permohonan bulan tsb)\n\n" . implode("\n", array_map(
            fn($r) => $mo[$r['month'] - 1] . ' ' . bar_text(pct($r['done'], $r['total'])) . ' ' . pct($r['done'], $r['total']) . '%', $rs));
    }
    if ($n === 5) {
        $rs = stat_yearly();
        if (!$rs) return "*Rekapitulasi Tahunan*\n\nBelum ada data permohonan.";
        return "*Rekapitulasi Tahunan*\n\n" . implode("\n", array_map(
            fn($r) => "• {$r['name']}: {$r['total']} permohonan, {$r['done']} selesai (" . pct($r['done'], $r['total']) . '%)', $rs));
    }
    return '';
}
