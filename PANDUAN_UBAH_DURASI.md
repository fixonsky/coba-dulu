# Panduan Mengubah Durasi Auto-Konfirmasi

## Cara Mudah Mengubah Durasi (Recommended)

### 1. Edit File Konfigurasi
Buka file `auto_confirm_config.php` dan ubah baris berikut:

```php
define('AUTO_CONFIRM_DURATION', 5);        // Angka durasi
define('AUTO_CONFIRM_UNIT', 'MINUTE');     // Satuan waktu
```

### 2. Contoh Pengaturan Berbagai Durasi

#### 5 Menit (untuk testing)
```php
define('AUTO_CONFIRM_DURATION', 5);
define('AUTO_CONFIRM_UNIT', 'MINUTE');
```

#### 1 Jam
```php
define('AUTO_CONFIRM_DURATION', 1);
define('AUTO_CONFIRM_UNIT', 'HOUR');
```

#### 3 Jam
```php
define('AUTO_CONFIRM_DURATION', 3);
define('AUTO_CONFIRM_UNIT', 'HOUR');
```

#### 1 Hari
```php
define('AUTO_CONFIRM_DURATION', 1);
define('AUTO_CONFIRM_UNIT', 'DAY');
```

#### 2 Hari (setting original)
```php
define('AUTO_CONFIRM_DURATION', 2);
define('AUTO_CONFIRM_UNIT', 'DAY');
```

#### 7 Hari (1 minggu)
```php
define('AUTO_CONFIRM_DURATION', 7);
define('AUTO_CONFIRM_UNIT', 'DAY');
```

### 3. Testing Setelah Perubahan

#### Jalankan Test
```bash
php test_auto_confirm_v2.php
```

#### Jalankan Auto-Konfirmasi (versi config)
```bash
php auto_confirm_received_v2.php
```

## File yang Menggunakan Sistem Konfigurasi

1. **`auto_confirm_config.php`** - File konfigurasi utama
2. **`auto_confirm_received_v2.php`** - Script auto-konfirmasi dengan config
3. **`test_auto_confirm_v2.php`** - Script test dengan config

## File Manual (Edit Langsung)

Jika ingin menggunakan file original tanpa sistem config, Anda perlu edit manual di:

### File `auto_confirm_received.php`
Ubah pada 3 tempat:

#### 1. Query WHERE condition (line ~44)
```php
// Dari:
AND TIMESTAMPDIFF(MINUTE, p.updated_at, NOW()) >= 5

// Untuk 1 jam ubah jadi:
AND TIMESTAMPDIFF(HOUR, p.updated_at, NOW()) >= 1

// Untuk 3 hari ubah jadi:
AND TIMESTAMPDIFF(DAY, p.updated_at, NOW()) >= 3
```

#### 2. Query SELECT field (line ~38)
```php
// Dari:
TIMESTAMPDIFF(MINUTE, p.updated_at, NOW()) as minutes_passed

// Untuk jam:
TIMESTAMPDIFF(HOUR, p.updated_at, NOW()) as hours_passed

// Untuk hari:
TIMESTAMPDIFF(DAY, p.updated_at, NOW()) as days_passed
```

#### 3. Pesan notifikasi (line ~98)
```php
// Dari:
"karena sudah lewat 5 menit sejak penyedia konfirmasi."

// Untuk 1 jam:
"karena sudah lewat 1 jam sejak penyedia konfirmasi."

// Untuk 3 hari:
"karena sudah lewat 3 hari sejak penyedia konfirmasi."
```

### File `test_auto_confirm.php`
Ubah di 2 tempat:

#### 1. Status query analysis (line ~58)
```php
// Update semua kondisi waktu sesuai durasi yang diinginkan
COUNT(CASE WHEN TIMESTAMPDIFF(HOUR, updated_at, NOW()) >= 1 THEN 1 END) as over_1_hour,
```

#### 2. Simulation query (line ~118)
```php
// Update kondisi WHERE
AND TIMESTAMPDIFF(HOUR, p.updated_at, NOW()) >= 1
```

## Fungsi MySQL TIMESTAMPDIFF

Syntax: `TIMESTAMPDIFF(unit, datetime_expr1, datetime_expr2)`

### Unit yang tersedia:
- `SECOND` - detik
- `MINUTE` - menit  
- `HOUR` - jam
- `DAY` - hari
- `WEEK` - minggu
- `MONTH` - bulan
- `YEAR` - tahun

### Contoh:
```sql
-- Cek selisih menit
TIMESTAMPDIFF(MINUTE, '2025-01-01 10:00:00', NOW())

-- Cek selisih jam  
TIMESTAMPDIFF(HOUR, updated_at, NOW()) >= 2

-- Cek selisih hari
TIMESTAMPDIFF(DAY, created_at, NOW()) >= 7
```

## Rekomendasi

1. **Untuk Testing**: Gunakan 5 menit atau 1 jam
2. **Untuk Production**: Gunakan 1-3 hari
3. **Gunakan sistem config** (file v2) untuk kemudahan maintenance
4. **Testing setelah perubahan** dengan `test_auto_confirm_v2.php`

## Troubleshooting

### Jika auto-konfirmasi tidak bekerja:
1. Cek apakah ada pesanan dengan status 'pesanan_diterima_penyewa'
2. Pastikan sudah lewat durasi yang ditentukan
3. Pastikan kolom database sudah ada (jalankan migration)
4. Cek log error di file `auto_confirm.log`

### Query untuk cek manual:
```sql
SELECT 
    p.id_pesanan,
    p.updated_at,
    TIMESTAMPDIFF(MINUTE, p.updated_at, NOW()) as minutes_passed,
    ti.status_item
FROM pesanan p
INNER JOIN transaksi_items ti ON p.id_transaksi = ti.id_transaksi 
    AND p.id_produk = ti.id_produk
WHERE p.status = 'pesanan_diterima_penyewa'
    AND (ti.status_item IS NULL OR ti.status_item != 'costume_received')
ORDER BY p.updated_at DESC;
```