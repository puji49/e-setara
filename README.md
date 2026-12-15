# E-SETARA (versi PHP + MySQL) - Chatbot WhatsApp Dinas Sosial Kota Cirebon

*Elektronik Sistem Terpadu Aspirasi, Pelayanan, dan Respons Sosial*
"Satu Chat, Semua Layanan Sosial Tersampaikan."

Warga chat ke nomor WhatsApp Business Dinsos, bot menjawab otomatis: menu layanan, pengajuan + unggah
dokumen, pengaduan, cek status, data SPM. Petugas memantau dan membalas lewat dashboard web.

Dua bagian sesuai rancangan:
1. **Saluran WhatsApp (Channel)** - hanya siaran info/SPM. Dibuat langsung di aplikasi WhatsApp
   (Pembaruan > Saluran), tidak perlu kode.
2. **WhatsApp Business Bot** - proyek ini.

---------------------------------------------------------------------
## A. Menjalankan di XAMPP (komputer sendiri, untuk uji)

1. Buka XAMPP Control Panel, klik **Start** pada **Apache** dan **MySQL**.
2. Salin folder `e-setara` ke `C:\xampp\htdocs\` (atau subfoldernya, mis. `htdocs\10113041\e-setara`).
3. Buka di browser (sesuaikan dengan lokasi folder Anda):
   `http://localhost/10113041/e-setara/public/`
4. Halaman utama menampilkan **Status server & database: berjalan**. Database `e_setara` dan
   tabelnya dibuat otomatis (XAMPP: user `root`, tanpa password).
5. Klik **Simulator Chat** untuk mencoba bot, atau **Dashboard Admin** (password awal: `admin123`).

Bila status "bermasalah", pesan penyebabnya tampil di bawahnya. Solusi umum:

- **MySQL belum Start** (error "Connection refused"): klik Start pada MySQL di XAMPP.
- **Error 1130 "Host 'localhost' is not allowed to connect"**: MariaDB menolak login user di `config.php`.
  Pilih salah satu:
  1. Cara tercepat tanpa MySQL: di `config.php` ubah `'db_driver' => 'sqlite'`. Data disimpan di folder `storage`.
  2. Buat user khusus: buka `http://localhost/phpmyadmin` > tab **Akun pengguna** > **Tambahkan akun pengguna**
     (nama `esetara`, host `localhost`, buat password, centang *Buat database dengan nama yang sama* dan
     *Berikan semua hak istimewa pada database*), lalu isi `db_user` dan `db_pass` di `config.php`.
     Bila database yang dibuat bernama `esetara`, ubah juga `db_name`.
  3. Coba `'db_host' => '127.0.0.1'` di `config.php`.
- **Error "Access denied for user"**: `db_user` / `db_pass` di `config.php` tidak cocok dengan MySQL Anda.

---------------------------------------------------------------------
## B. Memasang di hosting (cPanel) agar WhatsApp sungguhan bisa masuk

WhatsApp mengirim pesan ke server lewat internet, jadi `localhost` TIDAK bisa dipakai untuk bot sungguhan.
Butuh hosting PHP 8+ dengan HTTPS (SSL aktif).

1. cPanel > **MySQL Databases**: buat database + user, beri semua hak akses. Catat nama database, user, password.
2. Unggah folder `e-setara` (File Manager / FTP). Idealnya `public` menjadi folder yang diakses web.
3. Edit `config.php`: isi `db_host` (biasanya `localhost`), `db_name`, `db_user`, `db_pass`; ganti `admin_password`;
   isi `org_phone`, `org_address`; set `enable_simulator` ke `false`.
4. Buka `https://domain-anda/.../public/` dan pastikan status "berjalan".

### Menghubungkan ke Meta WhatsApp Cloud API
1. https://developers.facebook.com > buat App tipe *Business* > tambah produk **WhatsApp**.
2. Daftarkan nomor WhatsApp Business Dinsos (tidak boleh sedang dipakai di aplikasi WhatsApp biasa).
3. Isi di `config.php`: `wa_phone_id` (Phone number ID), `wa_token` (permanent token dari System User),
   `wa_app_secret` (App Secret, WAJIB di produksi), `wa_verify_token` (bebas).
4. Meta > WhatsApp > Configuration > Webhook:
   Callback URL = `https://domain-anda/.../public/webhook.php`
   Verify token = sama dengan `wa_verify_token`, lalu subscribe field **messages**.

Catatan: bot membalas dalam jendela 24 jam sejak warga mengirim pesan (aturan WhatsApp). Pembaruan status dari
dashboard di luar 24 jam memerlukan *message template* yang disetujui Meta.

---------------------------------------------------------------------
## Fitur
- Menu 1-11: Info Bansos, Pengajuan Layanan (form data + unggah KTP/KK), Pengaduan, DTKS, Rehabilitasi,
  Disabilitas, Lansia, Korban Bencana, Cek Status, Data & Capaian SPM (5 submenu), Hubungi Petugas.
- Pertanyaan bebas dijawab dari FAQ (kata kunci) dan, bila `anthropic_api_key` diisi, oleh AI berbasis
  basis pengetahuan di `app/content.php` + FAQ.
- Dashboard: ringkasan SPM (target, capaian, per bulan/layanan/kecamatan), kelola permohonan & pengaduan
  (ubah status -> warga otomatis dikabari), balas chat sebagai petugas, kelola FAQ, atur target SPM.

## Yang WAJIB Anda sesuaikan
- Teks layanan/persyaratan di `app/content.php` (saat ini contoh umum) sesuai ketentuan resmi Dinsos.
- Daftar kecamatan dan jenis layanan di `app/content.php`.
- Data warga (NIK, alamat, dokumen) bersifat pribadi: ganti password admin, pakai HTTPS, jangan bagikan
  folder `storage/`, dan backup database secara rutin.

## Struktur
```
config.php            semua pengaturan (database, password, WhatsApp)
public/               satu-satunya folder yang diakses lewat web
  index.html  admin.html  simulator.html  api.php  webhook.php
app/                  logika bot (bootstrap, bot, stats, wa, ai, content)   [dilindungi .htaccess]
storage/              unggahan dokumen, kunci rahasia, log                  [dilindungi .htaccess]
```
Folder `app` dan `storage` dilindungi `.htaccess` (Apache). Jika server Anda bukan Apache (mis. Nginx),
pastikan keduanya tidak bisa diakses dari web.
