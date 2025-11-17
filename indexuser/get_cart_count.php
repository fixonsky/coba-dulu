<?php
session_name('penyewa_session');
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once 'cart_functions.php';


echo getCartCount();
?>