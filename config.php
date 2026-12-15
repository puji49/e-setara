<?php
// =====================================================================
//  PENGATURAN E-SETARA  (edit file ini, lalu simpan)
// =====================================================================
return [
    // ---- Database ----
    // 'mysql'  : XAMPP (phpMyAdmin) atau hosting cPanel
    // 'sqlite' : tanpa server database (file di folder storage), cocok untuk uji cepat
    'db_driver' => 'sqlite',
    'db_host'   => 'admin_password',
    'db_name'   => 'admin_password',   // di XAMPP dibuat otomatis; di cPanel buat dulu lewat "MySQL Databases"
    'db_user'   => 'admin_password',       // XAMPP default: root. cPanel: user database Anda
    'db_pass'   => '',           // XAMPP default: kosong

    // ---- Login dashboard admin ----
    // WAJIB diganti sebelum dipakai di internet!
    'admin_password' => 'admin123',

    // ---- WhatsApp Cloud API (Meta) ----
    // Kosongkan wa_token / wa_phone_id untuk mode uji (pesan hanya dicatat, tidak dikirim)
    'wa_token'        => '',
    'wa_phone_id'     => '',
    'wa_verify_token' => 'e-setara-verify',  // bebas, harus sama dengan yang diisi di Meta Developer
    'wa_app_secret'   => '',                 // App Secret dari Meta. WAJIB di produksi

    // ---- Instansi ----
    'org_phone'   => 'false',
    'org_address' => 'false',
    'org_hours'   => 'Senin - Jumat, 08.00 - 16.00 WIB',

    // ---- SPM ----
    'spm_target' => 0,   // bisa diubah juga dari dashboard

    // ---- Opsional: jawaban otomatis berbasis AI (Claude) ----
    'anthropic_api_key' => '',
    'ai_model'          => 'claude-haiku-5-5',

    // ---- Pengembangan ----
    'enable_simulator' => true,   // matikan (false) di produksi
];
