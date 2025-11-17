<?php
session_name('penyewa_session');
session_start();

// Clear success modal sessions
if (isset($_SESSION['show_success_modal'])) {
    unset($_SESSION['show_success_modal']);
}
if (isset($_SESSION['transaction_id'])) {
    unset($_SESSION['transaction_id']);
}
if (isset($_SESSION['total_amount'])) {
    unset($_SESSION['total_amount']);
}

session_write_close();
echo json_encode(['status' => 'success', 'message' => 'Session cleared']);
?>