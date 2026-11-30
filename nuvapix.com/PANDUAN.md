# Pasang Billplz di Nuvapix

## Fail
| Fail | Letak di | Fungsi |
|---|---|---|
| `api/billplz-config.php` | `api/` | Kunci Billplz, DB, harga (RAHSIA) |
| `api/billplz-lib.php` | `api/` | Fungsi bersama + semak X-Signature |
| `api/checkout.php` | `api/` | Buat bil, hantar pengguna ke Billplz |
| `api/billplz-callback.php` | `api/` | Billplz maklumkan bayaran berjaya → naikkan plan |
| `api/billplz-return.php` | `api/` | Pengguna balik ke laman selepas bayar |
| `billplz-checkout.js` | sebelah `index.html` | Sambung butang Basic/Pro |
| `billplz-setup.sql` | (jalankan sekali) | Jadual `billplz_payments` + lajur plan |

## Langkah
1. **Database** – buka phpMyAdmin di NetKL, jalankan `billplz-setup.sql`.
   Langkau `ALTER TABLE` kalau jadual pengguna dah ada lajur plan.
2. **Config** – buka `api/billplz-config.php`:
   - `db`: salin tetapan yang sama dari `api/auth.php`.
   - `users_table`, `col_*`, `session_user_key`: padankan dengan nama jadual/lajur dan
     kunci `$_SESSION` yang `auth.php` guna selepas login.
   - `api_key` & `x_signature`: tampal **sendiri** dari Billplz →
     Settings → Keys & Integration (Billplz Secret Key, dan "Save & Copy XSignature Key").
     XSignature Payment Completion dah aktif.
3. **index.html** – tambah selepas `app.js`:
   `<script src="billplz-checkout.js"></script>`
4. **Had penggunaan** – `api/usage.php` mesti kira plan:
   pengguna dengan `plan = 'basic'` dan `plan_expires > NOW()` dapat 500 gambar/bulan;
   `plan = 'pro'` dan belum tamat = tanpa had; selain itu = 3 gambar percuma.
5. **Uji** – cuba bayar Basic RM9.90 sendiri. Semak:
   - Anda dibawa ke Billplz, kemudian balik dengan mesej "Bayaran berjaya".
   - Dalam phpMyAdmin, `billplz_payments.status = 'paid'` dan plan pengguna berubah.

## Nota
- Billplz tak tolak duit automatik setiap bulan. Plan aktif 30 hari (bulanan) atau
  365 hari (Pro tahunan). Bayar lagi sebelum tamat = tempoh disambung.
- Caj transaksi Billplz ditolak dari baki kredit akaun (sekarang RM0). Tambah kredit
  atau biar auto reload potong dari kutipan.
- Nak uji tanpa duit sebenar: buat akaun di billplz-sandbox.com, set `'sandbox' => true`
  dan guna kunci + Collection ID sandbox.
