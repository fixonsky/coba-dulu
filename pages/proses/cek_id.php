$result = $conn->query("SELECT id FROM akun_toko WHERE id = '$iduser'");
    if ($result->num_rows === 0) {
        die("User ID tidak valid. Silakan login!");
    }
