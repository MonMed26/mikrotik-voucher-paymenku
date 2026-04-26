# Voucher WiFi MikroTik + paymenku.com

Sistem penjualan voucher WiFi MikroTik secara online, dengan payment gateway
[paymenku.com](https://paymenku.com). Setelah pelanggan bayar, voucher otomatis
di-generate di MikroTik Hotspot dan ditampilkan ke pelanggan.

- **Backend**: PHP 8.0+ native (tanpa framework), MySQL/MariaDB (PDO)
- **MikroTik**: [BenMenking/routeros-api](https://github.com/BenMenking/routeros-api) (RouterOS API via TCP)
- **Payment Gateway**: paymenku.com REST API v1
- **Frontend**: Tailwind CDN
- **Target hosting**: aaPanel Apache (juga jalan di Nginx, cPanel, VPS biasa)

---

## Fitur

- Landing page paket voucher (admin-managed).
- Checkout: pilih channel pembayaran (QRIS / VA / E-Wallet / Retail) — list otomatis di-load dari paymenku.
- Redirect ke halaman pembayaran paymenku.
- Webhook handler dengan **re-verify status** ke paymenku (defensive).
- Auto push voucher ke MikroTik (`/ip/hotspot/user/add` dengan `name`, `password`, `profile`, `comment=vc-<kode>`).
- Halaman status: pelanggan lihat kode voucher.
- **Admin panel**: dashboard, CRUD paket, daftar transaksi, retry push voucher, pengaturan format voucher.

## Aturan voucher

- Profile MikroTik (`/ip hotspot user-profile`) yang menentukan **durasi, kuota, rate-limit**. Aplikasi ini **tidak** mengirim `limit-uptime` — durasi ikut profile.
- Comment selalu berformat `vc-<kode>` (prefix `vc-` wajib).
- Format kode (charset, mode, length) bisa di-set di **Admin → Pengaturan Voucher**:
  - Charset: huruf kecil / huruf besar / mixed / huruf+angka (3 varian) / angka saja.
  - Mode: `username = password` atau `username & password berbeda`.
  - Length: 4–32, default **8**.

---

## Struktur

```
mikrotik-voucher-paymenku/
├── public/                # web root (point Apache/aaPanel ke folder ini)
│   ├── index.php          # landing
│   ├── checkout.php
│   ├── pay.php            # bikin trx ke paymenku & redirect ke pay_url
│   ├── status.php         # pelanggan kembali kesini setelah bayar
│   ├── webhook.php        # callback paymenku
│   ├── admin/             # login, dashboard, packages, transactions, settings
│   ├── _layout.php
│   └── .htaccess
├── src/                   # App\Config, Database, Paymenku, Mikrotik, Voucher, Settings, Auth, Helpers
├── lib/routeros_api.class.php
├── migrations/
│   ├── 001_create_tables.sql
│   └── 002_seed.sql
├── .env.example
└── README.md
```

---

## Setup di aaPanel + Apache

### 1. Buat database

Lewat phpMyAdmin (aaPanel → Database) atau CLI:

```sql
CREATE DATABASE mikrotik_voucher CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 2. Upload kode

Clone atau upload repo ini ke direktori website kamu di aaPanel,
contoh: `/www/wwwroot/wifi.example.com/`.

### 3. Set web root ke `/public`

Di aaPanel → Website → (domain kamu) → **Site directory** → set
**Run Directory** ke `/public`. Ini paling clean (folder `src/`, `lib/`,
`migrations/`, dan `.env` aman dari akses publik).

> Alternatif: jika tidak bisa ganti Run Directory, gunakan file
> `.htaccess` di root yang sudah saya sediakan (dia akan rewrite
> request ke `/public/`). Tapi disarankan tetap pakai Run Directory.

### 4. Set `.env`

```bash
cp .env.example .env
nano .env
```

Isi sesuai environment kamu:

```ini
APP_URL=https://wifi.example.com

DB_HOST=127.0.0.1
DB_NAME=mikrotik_voucher
DB_USER=root
DB_PASS=

PAYMENKU_API_KEY=sk_live_xxxxxxx
PAYMENKU_BASE_URL=https://paymenku.com/api/v1
PAYMENKU_CALLBACK_SECRET=

MIKROTIK_HOST=192.168.88.1
MIKROTIK_PORT=8728
MIKROTIK_USER=devin-voucher
MIKROTIK_PASS=secret
MIKROTIK_SSL=false
```

### 5. Migrasi & seed database

```bash
mysql -u root -p mikrotik_voucher < migrations/001_create_tables.sql
mysql -u root -p mikrotik_voucher < migrations/002_seed.sql
```

Atau import via phpMyAdmin.

### 6. Login admin pertama kali

- URL: `https://wifi.example.com/admin/login.php`
- Username: `admin`
- Password: `admin123`
- **Wajib ganti password setelah login pertama** (lihat seksi "Ganti password admin" di bawah).

### 7. Daftarkan webhook URL di paymenku.com

Di dashboard paymenku, set **Callback / Webhook URL** ke:

```
https://wifi.example.com/webhook.php
```

paymenku akan POST ke URL ini setiap kali status pembayaran berubah.
Aplikasi akan **re-verify** status via API `GET /check-status/{ref}` sebelum
push voucher (jadi aman walaupun tidak ada signature).

### 8. Setup MikroTik

1. Pastikan API service aktif:
   ```
   /ip service enable api
   /ip service set api port=8728
   ```
2. Buat user khusus untuk aplikasi (lebih aman daripada pakai `admin`):
   ```
   /user group add name=voucher-api policy=read,write,api,!ftp,!winbox,!password,!sniff,!sensitive,!romon
   /user add name=devin-voucher password=secret group=voucher-api
   ```
3. Buat user-profile sesuai paket di `/admin/packages.php`. Nama profile
   harus **persis sama** dengan field `mikrotik_profile`. Durasi/quota/rate
   diset di profile (bukan di aplikasi).
   ```
   /ip hotspot user-profile add name=2rb-6jam rate-limit=2M/2M shared-users=1 \
       on-login=":do { /ip hotspot user set [find name=\$user] limit-uptime=6h } on-error={}"
   ```
   *(Gunakan `limit-uptime` yang sesuai. Banyak admin pakai script `on-login`
   atau langsung set per profile via shared-users + idle/keepalive.)*

### 9. Test transaksi

Buka `https://wifi.example.com/`, pilih paket termurah, lakukan pembayaran
real (atau gunakan akun sandbox paymenku jika tersedia). Setelah bayar,
voucher otomatis muncul di status page dan ter-create di MikroTik.

---

## Ganti password admin

Belum ada UI untuk ganti password (out of scope MVP). Generate hash baru lewat CLI lalu update DB:

```bash
php -r 'echo password_hash("PASSWORD_BARU_KAMU", PASSWORD_BCRYPT) . "\n";'
```

```sql
UPDATE admins SET password_hash = '<hash baru>' WHERE username = 'admin';
```

---

## Endpoint paymenku yang digunakan

- `GET  /payment-channels` — list channel & fee
- `POST /transaction/create` — buat transaksi baru
- `GET  /check-status/{order_id}` — re-verify status (dipakai webhook & status page)

Webhook payload paymenku (event `payment.status_updated`) berisi
`reference_id`, `trx_id`, `status`, `amount`, dll. Aplikasi tidak
mempercayai payload mentah — selalu re-fetch status via `/check-status`
sebelum mark transaksi sebagai paid & generate voucher.

---

## Roadmap (out of scope MVP)

- Kirim voucher via WhatsApp / Email otomatis
- Multiple voucher per transaksi (bulk)
- Reseller / dashboard agen
- Print-friendly voucher template
- Cron untuk hapus user expired di MikroTik
- Multi-router

---

## Lisensi

MIT — lihat file LICENSE (jika ada).

`lib/routeros_api.class.php` ditulis oleh Denis Basta dkk., distribusi sesuai
lisensi asli ([BenMenking/routeros-api](https://github.com/BenMenking/routeros-api)).
