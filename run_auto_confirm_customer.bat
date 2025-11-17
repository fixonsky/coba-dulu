@echo off
REM filepath: c:\AppServ\www\TUGAS_AKHIR_KESYA\run_auto_confirm_customer.bat
echo Auto Confirm Customer - Starting...
cd /d "c:\AppServ\www\TUGAS_AKHIR_KESYA"
php auto_confirm_customer_received.php
echo Auto Confirm Customer - Completed.
pause