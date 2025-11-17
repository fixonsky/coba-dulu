<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Store Registration - Marketplace</title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">
</head>
<body>
<div class="container mt-5">
    <h2>Lengkapi Informasi Toko Anda</h2>
    <form action="register_store.php" method="POST" enctype="multipart/form-data">
        <!-- Logo Upload -->
        <div class="form-group">
            <label for="storeLogo">Pilih Logo Toko</label>
            <input type="file" class="form-control-file" id="storeLogo" name="store_logo" required>
        </div>

        <!-- Username -->
        <div class="form-group">
            <label for="username">Username *</label>
            <input type="text" class="form-control" id="username" name="username" required>
        </div>

        <!-- Email -->
        <div class="form-group">
            <label for="email">Email *</label>
            <input type="email" class="form-control" id="email" name="email" required>
        </div>

        <!-- Instagram -->
        <div class="form-group">
            <label for="instagram">Instagram *</label>
            <input type="text" class="form-control" id="instagram" name="instagram" required>
        </div>

        <!-- WhatsApp -->
        <div class="form-group">
            <label for="whatsapp">Nomor WhatsApp *</label>
            <input type="text" class="form-control" id="whatsapp" name="whatsapp" required>
        </div>

        <!-- Province -->
        <div class="form-group">
            <label for="province">Provinsi *</label>
            <select class="form-control" id="province" name="province" required>
                <option value="">Pilih Provinsi</option>
                <!-- Add province options here -->
            </select>
        </div>

        <!-- City -->
        <div class="form-group">
            <label for="city">Kota *</label>
            <select class="form-control" id="city" name="city" required>
                <option value="">Pilih Kota</option>
                <!-- Add city options here -->
            </select>
        </div>

        <!-- Rental Method -->
        <div class="form-group">
            <label for="rentalMethod">Cara Sewa *</label>
            <select class="form-control" id="rentalMethod" name="rental_method" required>
                <option value="DM Instagram">DM Instagram</option>
                <option value="Direct">Direct</option>
                <!-- Add more methods here -->
            </select>
        </div>

        <!-- Accept Weekday Rentals -->
        <div class="form-group">
            <label for="weekdayRentals">Sewa Weekday (Senin-Jumat)</label>
            <select class="form-control" id="weekdayRentals" name="weekday_rentals">
                <option value="yes">Ya</option>
                <option value="no">Tidak</option>
            </select>
        </div>

        <!-- Accept Rentals Outside the Island -->
        <div class="form-group">
            <label for="outsideIslandRentals">Sewa Luar Pulau?</label>
            <select class="form-control" id="outsideIslandRentals" name="outside_island_rentals">
                <option value="yes">Ya</option>
                <option value="no">Tidak</option>
            </select>
        </div>

        <!-- Bio -->
        <div class="form-group">
            <label for="bio">Bio</label>
            <textarea class="form-control" id="bio" name="bio" rows="3"></textarea>
        </div>

        <button type="submit" class="btn btn-primary">Submit</button>
    </form>
</div>
</body>
</html>
