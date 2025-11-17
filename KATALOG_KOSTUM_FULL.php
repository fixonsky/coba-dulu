<?php 

session_start();
if (session_status() !== PHP_SESSION_ACTIVE) {
    die("Session failed to start.");
}

$conn = new mysqli("localhost", "root", "password123", "daftar_akun");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Pastikan id_user tersedia dalam sesi
if (!isset($_SESSION['id_user'])) {
    die("User ID tidak ditemukan. Harap login terlebih dahulu.");
}

$iduser = $_SESSION['id_user']; // Ambil user_id dari sesi

// Mengambil data berdasarkan user_id
$query = "SELECT * FROM form_katalog WHERE id_user = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $iduser); // Mengikat id_user ke query
$stmt->execute();
$result = $stmt->get_result();

if (!$result) {
    die("Query failed: " . $conn->error);
}
?>

<html>
 <head>
  <title>
   RuangCosplay
  </title>
  <link crossorigin="anonymous" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" rel="stylesheet"/>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet"/>
  <style>
   body {
            font-family: 'Roboto', sans-serif;
            background-color: #f9f9f9;
            color: #333;
        }
        .card {
            border: none;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            border-radius: 8px;
        }

        .card-title {
            font-size: 1.25rem;
            font-weight: bold;
            color: #343a40;
        }
        .sidebar {
            width: 250px;
            height: 100vh;
     
            color: #fff;
            position: fixed;
        }
        .sidebar .nav-link {
            color: #adb5bd;
        }
        .sidebar .nav-link.active {
            color: #fff;
        }
        .sidebar .nav-link:hover {
            color: #fff;
        }
        .sidebar .nav-link i {
            margin-right: 10px;
        }
        .sidebar .nav-link.text-danger {
            color: #dc3545;
        }
        .sidebar .nav-link.text-danger:hover {
            background-color: #dc3545;
            color: #fff;
        }
        .content {
            margin-left: 250px;
            padding: 20px;
        }
        .navbar {
            background-color: #fff;
            border-bottom: 1px solid #dee2e6;
        }
        .navbar .navbar-nav .nav-link {
            color: #495057;
        }
        .navbar .navbar-nav .nav-link:hover {
            color: #007bff;
        }
        .navbar .navbar-nav .nav-link.active {
            color: #007bff;
        }
        .navbar .navbar-nav .nav-link i {
            margin-right: 5px;
        }
        .navbar .navbar-nav .nav-item.dropdown .dropdown-menu {
            right: 0;
            left: auto;
        }
        .footer {
            background-color: #f8f9fa;
            padding: 10px;
            text-align: center;
            border-top: 1px solid #dee2e6;
        }

        
        .img-thumbnail {
            border: 1px solid #ddd; /* Border */
            border-radius: 4px; /* Sudut melingkar */
            padding: 5px; /* Jarak dalam gambar */
            margin: 5px; /* Jarak luar gambar */
            width: 150px; /* Lebar tetap */
            height: 150px; /* Tinggi tetap */
            object-fit: cover; /* Memastikan gambar proporsional */
            color: red;
        }

        .kostum-details small {
            display: block;
            color: #6c757d;
            font-size: 0.875rem;
            line-height: 1.2;
        }
        .kostum-details i {
            margin-right: 6px;
        }
        .styleAja{
            font-family: 'arial', sans-serif;
            font-weight: 400;
        }
      
  </style>
 </head>
 <body>
  
   <div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
     <div>
      <button href="form_katalog2.php" class="btn btn-success me-2 menu-item" data-target="form_katalog2">
       Tambah Kostum
      </button>
      <button class="btn btn-outline-success">
       Set Bundle
      </button>
     </div>
     <div class="d-flex align-items-center">
      <select aria-label="Default select example" class="form-select me-2">
       <option selected="">
        Tanggal Dibuat
       </option>
       <option value="1">
        Option 1
       </option>
       <option value="2">
        Option 2
       </option>
       <option value="3">
        Option 3
       </option>
      </select>
      <div class="input-group">
       <input aria-label="Cari Kostum" class="form-control" placeholder="Cari Kostum" type="text"/>
       <button class="btn btn-outline-secondary" type="button">
        <i class="fas fa-search">
        </i>
       </button>
      </div>
     </div>
    </div>
    <div class="card">
     <div class="card-body">
      <h5 class="card-title">
       Kelola Katalog
      </h5>
      <table class="table table-bordered">
    <thead>
      <tr>
        <th>No</th>
        <th style = "width: 180px;">Foto</th>
        <th>Kostum</th>
        <th>Harga</th>
        <th>Aksi</th>
      </tr>
    </thead>
    <tbody>
    <?php 
    $no = 1;
    while ($row = $result->fetch_assoc()) { ?>
                        <tr>
                            <td> <?php echo $no++; ?></td>
                            <td>
                                <img src="/TUGAS_AKHIR_KESYA/proses/foto_kostum/<?php echo htmlspecialchars($row['foto_kostum']); ?>" 
                                    onerror="this.onerror=null; this.src='default.jpg';" 
                                    alt="Kostum" 
                                    class="img-thumbnail" />
                            </td >
                            <td>
                                <strong ><?php echo $row['judul_post']; ?></strong>
                                <br>
                                <small class="styleAja">
                                    <i class="fas fa-tags"></i> <?php echo $row['kategori']; ?>
                                </small>
                                <br>
                                <small class="styleAja">
                                    <i class="fas fa-vest"></i> <?php echo $row['series']; ?>
                                </small>
                                <br>
                                <small class="styleAja">
                                    <i class="fas fa-user"></i> <?php echo $row['karakter']; ?>
                                </small>
                                <br>
                                <small class="styleAja">
                                    <i class="fas fa-check"></i> <?php echo $row['ukuran']; ?>
                                </small>
                                <br>
                                <small class="styleAja">
                                    <i class="fas fa-venus-mars"></i> <?php echo $row['gender']; ?>
                                </small>
                            </td>
                          <td> Rp <?php echo number_format($row['harga_sewa'], 0, ',', '.'); ?> / 3 hari
                          </td>
                            <td>
                            <a href="" class="btn btn-primary btn-sm" style="font-family:calibri;" 
                            data-target="form_katalog2" data-id="<?php echo $row['id']; ?>">
                                <i class="fas fa-edit"></i> Edit
                            </a>
                                <button class="btn btn-danger btn-sm delete-btn" data-id="<?php echo $row['id']; ?>"><i class="fas fa-trash" >Hapus</i></button>
                            </td>
                        </tr>
                    <?php } ?>
    </tbody>
  </table>
     </div>
    </div>
</div>

<div id="content">
    <!-- Halaman form_katalog.php akan dimuat di sini -->
</div>

<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
<script>

    

document.addEventListener('DOMContentLoaded', function () {
    
    const editButtons = document.querySelectorAll('.btn-primary');

    editButtons.forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.preventDefault(); // Mencegah navigasi default
            const page = this.getAttribute('data-target');
            const id = this.getAttribute('data-id');

            if (page && id) {
                const url = `${page}?id=${id}`;
                
                // Memuat halaman ke dalam kerangka admin
                fetch(url)
                    .then(response => response.text())
                    .then(html => {
                        document.querySelector('#content').innerHTML = html;
                    })
                    .catch(error => {
                        console.error('Error loading page:', error);

                        if (!kostumId) {
                            alert("ID tidak valid.");
                            return;
                        }
                    
                        // alert('Gagal memuat halaman. Silakan coba lagi.');
                    });
            } else {
                alert('Gagal mendapatkan data untuk mengedit.');
            }
        });
    });

    $(document).on('click', '.delete-btn', function () {
        const kostumId = $(this).data('id');
        const confirmation = confirm("Apakah Anda yakin ingin menghapus kostum ini?");

        if (confirmation) {
            $.ajax({
                url: 'proses/hapus_kostum.php',
                type: 'POST',
                data: { id: kostumId },
                success: function (response) {
                    if (response === 'success') {
                        alert('Kostum berhasil dihapus!');
                        location.reload();
                    } else {
                        alert('Terjadi kesalahan. Gagal menghapus kostum.');
                    }
                },
                error: function () {
                    alert('Terjadi kesalahan pada server.');
                }
            });
        }
    });
    
});


</script>
<script crossorigin="anonymous" integrity="sha384-oBqDVmMz4fnFO9gybBogGz1U1s6U2e2z9r+6e5L6bYEGon+7pH2y65Kgf24h+gAN" src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js">

 </body>
</html>