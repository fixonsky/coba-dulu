<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lengkapi Data Akun</title>
</head>
<body>
    <h2>Lengkapi Data Akun Anda</h2>
    <form action="proses_data.php" method="POST">
        <label for="nama">Nama Lengkap:</label>
        <input type="text" name="nama" id="nama" required><br>

        <label for="alamat">Alamat:</label>
        <input type="text" name="alamat" id="alamat" required><br>

        <label for="no_telepon">No Telepon:</label>
        <input type="text" name="no_telepon" id="no_telepon" required><br>

        <button type="submit">Simpan Data</button>
    </form>
</body>
</html>
