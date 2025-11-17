# Auto Confirm Costume Received - Setup & Usage Guide

## Deskripsi
Sistem ini secara otomatis mengkonfirmasi penerimaan kostum oleh penyewa setelah 2 hari sejak penyedia mengkonfirmasi bahwa pesanan telah diterima penyewa.

## Cara Kerja
1. Penyedia mengklik tombol "pesanan diterima penyewa" di file pesanan
2. Status pesanan berubah menjadi 'pesanan_diterima_penyewa'
3. Sistem mulai menghitung 2 hari dari waktu konfirmasi tersebut
4. Jika setelah 2 hari penyewa belum mengklik "pesanan telah diambil", sistem akan otomatis mengkonfirmasinya
5. Status transaksi_items akan berubah menjadi 'costume_received' dengan flag auto_confirmed = 1

## File yang Dibuat

### 1. auto_confirm_received.php
Script utama yang melakukan auto-konfirmasi. Script ini akan:
- Mencari transaksi yang sudah lewat 2 hari sejak konfirmasi penyedia
- Update status menjadi 'costume_received'
- Membuat notifikasi untuk admin
- Menandai bahwa konfirmasi dilakukan otomatis

### 2. migration_auto_confirm.php
Script untuk mempersiapkan database dengan menambahkan:
- Kolom `auto_confirmed` (TINYINT) pada tabel `transaksi_items`
- Kolom `auto_confirmed_at` (TIMESTAMP) pada tabel `transaksi_items`
- Tabel `notifications_admin` jika belum ada
- Index untuk optimasi query

### 3. run_auto_confirm.bat (Windows)
Batch script untuk menjalankan auto-konfirmasi di Windows

### 4. run_auto_confirm.sh (Linux/Unix)
Shell script untuk menjalankan auto-konfirmasi di Linux/Unix

## Setup Instructions

### Langkah 1: Jalankan Migration Database
```bash
php migration_auto_confirm.php
```

### Langkah 2: Setup Scheduled Task

#### Untuk Windows:
1. Buka Task Scheduler
2. Buat task baru dengan nama "Auto Confirm Costume Received"
3. Set trigger: Daily, repeat every 6 hours
4. Set action: Start program `run_auto_confirm.bat`

#### Untuk Linux/Unix:
1. Edit crontab: `crontab -e`
2. Tambahkan baris:
```bash
0 */6 * * * /path/to/run_auto_confirm.sh >> /var/log/auto_confirm.log 2>&1
```

### Langkah 3: Test Manual
Jalankan script secara manual untuk memastikan berfungsi:
```bash
php auto_confirm_received.php
```

## Monitoring

### Log Output
Script akan menampilkan:
- Jumlah transaksi yang ditemukan
- Detail setiap transaksi yang diproses
- Status berhasil/gagal

### Database Changes
Cek kolom baru di tabel `transaksi_items`:
- `auto_confirmed`: 1 jika dikonfirmasi otomatis
- `auto_confirmed_at`: timestamp konfirmasi otomatis

### Admin Notifications
Setiap auto-konfirmasi akan membuat notifikasi di tabel `notifications_admin` dengan type 'auto_confirmed_received'

## Troubleshooting

### Script Tidak Berjalan
1. Cek path PHP di file batch/shell script
2. Pastikan file executable (chmod +x untuk Linux)
3. Cek koneksi database

### Tidak Ada Transaksi yang Diproses
1. Pastikan ada pesanan dengan status 'pesanan_diterima_penyewa'
2. Cek bahwa sudah lewat 2 hari dari updated_at
3. Pastikan status_item belum 'costume_received'

### Error Database
1. Jalankan migration_auto_confirm.php lagi
2. Cek permission database user
3. Pastikan tabel yang diperlukan ada

## Query untuk Monitoring Manual

### Cek transaksi yang akan auto-konfirmasi:
```sql
SELECT 
    ti.id_transaksi,
    ti.id_item,
    p.status,
    p.updated_at,
    DATEDIFF(NOW(), p.updated_at) as days_passed,
    ti.status_item
FROM transaksi_items ti
INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
INNER JOIN pesanan p ON t.id_transaksi = p.id_transaksi 
    AND ti.id_produk = p.id_produk
WHERE p.status = 'pesanan_diterima_penyewa'
    AND (ti.status_item IS NULL OR ti.status_item != 'costume_received')
    AND DATEDIFF(NOW(), p.updated_at) >= 2;
```

### Cek hasil auto-konfirmasi:
```sql
SELECT 
    id_transaksi,
    id_item,
    status_item,
    auto_confirmed,
    auto_confirmed_at
FROM transaksi_items 
WHERE auto_confirmed = 1
ORDER BY auto_confirmed_at DESC;
```

## Catatan Penting
- Script ini hanya memproses status 'pesanan_diterima_penyewa' yang belum dikonfirmasi penyewa
- Auto-konfirmasi hanya terjadi setelah tepat 2 hari (bukan kurang dari 2 hari)
- Setiap auto-konfirmasi akan tercatat dengan flag auto_confirmed = 1
- Admin akan mendapat notifikasi setiap ada auto-konfirmasi