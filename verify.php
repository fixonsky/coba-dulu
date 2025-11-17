<!DOCTYPE html>
<html>
<head>
    <title>RuangCosplay - Dashboard</title>
    <link crossorigin="anonymous" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet" />
    <style>
        body {
            font-family: Arial, sans-serif;
        }
        .sidebar {
            width: 250px;
            position: fixed;
            height: 100%;
            background-color: #343a40;
            color: white;
            padding-top: 20px;
        }
        .sidebar a {
            padding: 10px 15px;
            text-decoration: none;
            font-size: 18px;
            color: white;
            display: block;
        }
        .sidebar a:hover {
            background-color: #575d63;
        }
        .sidebar .active {
            background-color: #007bff;
        }
        .sidebar .logout {
            color: red;
        }
        .content {
            margin-left: 260px;
            padding: 20px;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="text-center mb-4">
            <img alt="Logo" class="img-fluid" height="100" src="https://storage.googleapis.com/a1aa/image/RnnjuGgXlv7tDtvilUbQTFhj0Xo5oUow2OLHO9JeBjpysD5JA.jpg" width="100" />
            <h4>RuangCosplay</h4>
        </div>
        <a href="#" class="menu-item" data-target="dashboard">
            <i class="fas fa-th-large"></i> Dashboard
        </a>
        <a href="#" class="menu-item" data-target="profile">
            <i class="fas fa-user"></i> Profil
        </a>
        <a href="#" class="menu-item" data-target="home">
            <i class="fas fa-home"></i> Home
        </a>
        <a href="#" class="menu-item" data-target="catalog">
            <i class="fas fa-book"></i> Katalog
        </a>
        <a href="#" class="menu-item" data-target="bundle">
            <i class="fas fa-box"></i> Set Bundle
        </a>
        <a href="#" class="menu-item" data-target="password">
            <i class="fas fa-key"></i> Ganti Password
        </a>
        <a href="#" class="menu-item">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
        <a href="#" class="menu-item logout" data-target="delete-account">
            <i class="fas fa-trash-alt"></i> Hapus Akun
        </a>
    </div>

    <!-- Content -->
    <div class="content" id="content">
        <!-- Default Content -->
        <h2>Selamat Datang di Dashboard RuangCosplay!</h2>
        <p>Pilih menu di sidebar untuk mulai mengelola toko Anda.</p>
    </div>

    <script>
        // Menangkap elemen menu dan konten
        const menuItems = document.querySelectorAll(".menu-item");
        const content = document.getElementById("content");

        // Konten dinamis untuk setiap menu
        const pages = {
            dashboard: "<h2>Dashboard</h2><p>Ini adalah halaman Dashboard.</p>",
            profile: `
                <h2>Profil</h2>
                <p>Ini adalah halaman Profil Anda.</p>
            `,
            home: "<h2>Home</h2><p>Ini adalah halaman Home.</p>",
            catalog: "<h2>Katalog</h2><p>Ini adalah halaman Katalog.</p>",
            bundle: "<h2>Set Bundle</h2><p>Ini adalah halaman Set Bundle.</p>",
            password: "<h2>Ganti Password</h2><p>Ini adalah halaman Ganti Password.</p>",
            "delete-account": "<h2>Hapus Akun</h2><p>Anda bisa menghapus akun dari sini.</p>",
        };

        // Menambahkan event listener pada setiap menu
        menuItems.forEach(item => {
            item.addEventListener("click", event => {
                event.preventDefault();

                // Hapus kelas "active" dari semua menu
                menuItems.forEach(menu => menu.classList.remove("active"));
                // Tambahkan kelas "active" ke menu yang diklik
                item.classList.add("active");

                // Ganti konten berdasarkan target
                const target = item.getAttribute("data-target");
                if (pages[target]) {
                    content.innerHTML = pages[target];
                }
            });
        });
    </script>
</body>
</html>
