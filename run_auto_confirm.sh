#!/bin/bash
# Auto Confirm Cron Job Script
# Script untuk menjalankan auto-konfirmasi penerimaan kostum
# Untuk digunakan di sistem Linux/Unix

echo "=========================================="
echo "AUTO CONFIRM COSTUME RECEIVED SCHEDULER"
echo "=========================================="
echo "Waktu: $(date)"
echo ""

# Path ke PHP dan script (sesuaikan dengan sistem Anda)
PHP_PATH="/usr/bin/php"
SCRIPT_PATH="/var/www/html/TUGAS_AKHIR_KESYA/auto_confirm_received.php"

# Jalankan script PHP
echo "Menjalankan auto-konfirmasi..."
$PHP_PATH $SCRIPT_PATH

echo ""
echo "Script selesai dijalankan."
echo "=========================================="

# Untuk menjalankan setiap 6 jam, tambahkan ini ke crontab:
# 0 */6 * * * /path/to/this/script.sh >> /var/log/auto_confirm.log 2>&1