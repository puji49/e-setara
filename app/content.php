<?php
// Seluruh teks layanan ada di file ini. Sesuaikan dengan ketentuan resmi Dinas Sosial
// (persyaratan, jam layanan, kontak) sebelum dipakai masyarakat.
$phone   = cfg('org_phone', '(isi nomor di config.php)');
$hours   = cfg('org_hours', 'Senin - Jumat, 08.00 - 16.00 WIB');
$address = cfg('org_address', '(isi alamat kantor di config.php)');

return [
    'orgName' => 'Dinas Sosial Kota Cirebon',
    'welcome' =>
        "*Selamat datang di E-SETARA*\nDinas Sosial Kota Cirebon\n_\"Satu Chat, Semua Layanan Sosial Tersampaikan.\"_\n\n" .
        "Ada yang bisa kami bantu hari ini?\nSilakan pilih layanan dengan mengetik angka yang diinginkan:",
    'mainMenu' => [
        'Informasi Bantuan Sosial',
        'Pengajuan Layanan Sosial',
        'Pengaduan Pelayanan',
        'Informasi DTKS',
        'Rehabilitasi Sosial',
        'Layanan Disabilitas',
        'Layanan Lansia',
        'Layanan Korban Bencana',
        'Cek Status Permohonan',
        'Data & Capaian SPM',
        'Hubungi Petugas',
    ],
    'services' => ['Bantuan Sosial', 'Rehabilitasi Sosial', 'Layanan Lansia', 'Layanan Disabilitas', 'Lainnya'],
    'kecamatan' => ['Harjamukti', 'Kejaksan', 'Kesambi', 'Lemahwungkuk', 'Pekalipan'],
    'statuses' => ['Diterima', 'Verifikasi Berkas', 'Diproses', 'Selesai', 'Ditolak'],
    'complaintStatuses' => ['Baru', 'Ditindaklanjuti', 'Selesai'],
    'office' => ['phone' => $phone, 'hours' => $hours, 'address' => $address],

    'info' => [
        'bansos' =>
            "*Informasi Bantuan Sosial*\n\nDinas Sosial Kota Cirebon memfasilitasi masyarakat kurang mampu untuk mendapatkan program bantuan sosial (misalnya PKH, sembako/BPNT, dan bantuan lain sesuai ketentuan pemerintah).\n\n" .
            "Persyaratan umum:\n• KTP & Kartu Keluarga Kota Cirebon\n• Terdaftar/diusulkan dalam data sosial-ekonomi (DTKS/DTSEN)\n• Surat keterangan dari kelurahan bila diperlukan\n\n" .
            "Untuk mengajukan, pilih menu *2* (Pengajuan Layanan Sosial).",
        'dtks' =>
            "*Informasi DTKS*\n\nDTKS (Data Terpadu Kesejahteraan Sosial, kini terintegrasi dalam DTSEN) adalah basis data keluarga/individu yang menjadi dasar penyaluran bantuan sosial.\n\n" .
            "• Usulan data dimulai dari RT/RW dan kelurahan, lalu diverifikasi Dinas Sosial.\n• Warga dapat mengusulkan diri atau tetangga yang layak melalui kelurahan atau menu *2*.\n• Status kepesertaan tidak dijamin hanya karena sudah mengusulkan; keputusan melalui verifikasi dan penetapan.",
        'rehab' =>
            "*Rehabilitasi Sosial*\n\nLayanan pemulihan bagi penyandang masalah kesejahteraan sosial, antara lain anak terlantar, korban penyalahgunaan NAPZA, gelandangan/pengemis, dan penyandang disabilitas terlantar.\n\n" .
            "Layanan meliputi asesmen, konseling, pendampingan, dan rujukan ke panti/lembaga rehabilitasi.\nUntuk mengajukan, pilih menu *2* lalu pilih *Rehabilitasi Sosial*.",
        'disabilitas' =>
            "*Layanan Disabilitas*\n\nLayanan bagi penyandang disabilitas, antara lain pendataan, asesmen kebutuhan, bantuan alat bantu/asistensi sosial sesuai ketersediaan program, dan rujukan layanan.\n\n" .
            "Untuk mengajukan, pilih menu *2* lalu pilih *Layanan Disabilitas*.",
        'lansia' =>
            "*Layanan Lansia*\n\nLayanan bagi lanjut usia, antara lain pendataan, asistensi sosial lansia terlantar/kurang mampu, pendampingan, dan rujukan ke panti sosial.\n\n" .
            "Untuk mengajukan, pilih menu *2* lalu pilih *Layanan Lansia*.",
        'bencana' =>
            "*Layanan Korban Bencana*\n\nBantuan tanggap darurat bagi warga terdampak bencana (kebakaran, banjir, angin kencang, dll), seperti logistik, layanan dapur umum, dan pendampingan psikososial.\n\n" .
            "Untuk kondisi *darurat*, segera pilih menu *11* (Hubungi Petugas) atau hubungi: $phone.\n" .
            "Untuk melapor/mengajukan bantuan, pilih menu *2* lalu *Lainnya* dan jelaskan kejadiannya.",
    ],

    'contact' => "*Kontak Dinas Sosial Kota Cirebon*\n📞 $phone\n📍 $address\n🕒 $hours",

    'faqSeed' => [
        ['keywords' => 'jam,buka,layanan,kantor,operasional', 'answer' => "Jam layanan Dinas Sosial Kota Cirebon: $hours. E-SETARA di WhatsApp dapat diakses 24 jam; permohonan diproses pada jam kerja."],
        ['keywords' => 'alamat,lokasi,kantor,dimana', 'answer' => "Alamat Dinas Sosial Kota Cirebon: $address."],
        ['keywords' => 'syarat,persyaratan,dokumen,berkas', 'answer' => 'Dokumen yang umumnya diperlukan: foto KTP, Kartu Keluarga, dan dokumen pendukung lain sesuai jenis layanan. Pilih menu 2 untuk mengajukan dan mengunggah dokumen.'],
        ['keywords' => 'berapa lama,estimasi,proses,selesai', 'answer' => 'Lama proses bergantung jenis layanan dan hasil verifikasi. Pantau status dengan menu 9 (Cek Status Permohonan) memakai nomor registrasi Anda.'],
        ['keywords' => 'biaya,bayar,gratis,tarif', 'answer' => 'Layanan pengajuan melalui E-SETARA tidak dipungut biaya. Waspada pihak yang meminta uang atas nama pengurusan bantuan sosial; laporkan lewat menu 3.'],
    ],
];
