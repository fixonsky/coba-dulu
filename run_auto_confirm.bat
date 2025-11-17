@echo off
REM Auto Confirm Batch Script
REM Script untuk menjalankan auto-konfirmasi penerimaan kostum

echo ===========================================
echo AUTO CONFIRM COSTUME RECEIVED SCHEDULER
echo ===========================================
echo Waktu: %date% %time%
echo.

REM Ganti path sesuai dengan lokasi PHP dan file Anda
set PHP_PATH="C:\xampp\php\php.exe"
set SCRIPT_PATH="c:\AppServ\www\TUGAS_AKHIR_KESYA\auto_confirm_received.php"

REM Jalankan script PHP
echo Menjalankan auto-konfirmasi...
%PHP_PATH% %SCRIPT_PATH%

echo.
echo Script selesai dijalankan.
echo ===========================================

REM Uncomment baris berikut jika ingin melihat hasil sebelum window tertutup
REM pause