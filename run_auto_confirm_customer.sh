#!/bin/bash
# filepath: c:\AppServ\www\TUGAS_AKHIR_KESYA\run_auto_confirm_customer.sh
echo "Auto Confirm Customer - Starting..."
cd "$(dirname "$0")"
php auto_confirm_customer_received.php
echo "Auto Confirm Customer - Completed."