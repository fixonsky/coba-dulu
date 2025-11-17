<?php

include 'proses/proses_profile_admin.php';

?>

<title>
    Edit Profile
</title>
<style>
    .form-header {
        background-color: #f5f5f5; /* Warna latar belakang yang lebih terang */
        padding: 5px; /* Padding untuk memberi ruang */
        padding-bottom: 5px;
        border-radius: 5px 5px 0 0; /* Sudut melengkung hanya di bagian atas */
        margin-bottom: 0px; /* Menghapus celah antara header dan form section */
        margin-right: -20px;
        margin-left: -20px;
        margin-top: -50px;
        z-index: 1000;
        border: 1px solid #ddd;

    }
    .form-title {
        margin: 0; /* Hilangkan margin default */
        font-size: 18px;
        font-weight: bold;
        color: #333; /* Warna teks */
        font-family: monospace;
        padding-bottom: -10px;
        padding : 5px;
        padding-left: 20px;
    }
    .form-section {
        background-color: #fff;
        padding: 20px;
        border-radius: 5px;
        box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
        margin-bottom: -30px;
    }
    .form-section h5 {
        margin-bottom: 20px;
    }
    .form-section .form-group {
        margin-bottom: 15px;
    }
    .form-section .form-control {
        border-radius: 5px;
    }
    .form-section .btn-primary {
        background-color: #6c757d;
        border: none;
    }
    .form-section .btn-primary:hover {
        background-color: #5a6268;
    }
    .form-section .btn-success {
        background-color: #28a745;
        border: none;
        margin: 20px 20px;
    }
    .form-section .btn-success:hover {
        background-color: #218838;
    }
    .form-section .row {
        margin-bottom: 20px;
    }
    .text-form{
        margin-bottom: 20px;
        font-weight: bold;
    }
   /* Sembunyikan input file agar tidak terlihat */
    .profil-toko {
        display: none;
    }

    #photo-preview{
        width: 300px; /* Lebar yang diinginkan */
        height: 300px; /* Tinggi yang sama untuk membuatnya persegi */
        object-fit: cover; /* Potong gambar jika ukurannya tidak sesuai */
    }

</style>
</head>
<body>
    <main style="margin-top: 50px; margin-bottom: 30px;">
        <div class="form-section mt-4">
            <div class="form-header" style="margin-bottom: 40px;">
                <h2 class="form-title"> Lengkapi Informasi Toko Anda</h2>
            </div>
            <form method="POST" action="proses/proses_profile_admin.php" enctype="multipart/form-data" id="profile-form">
                <div class="row">
                    <div class="col-md-4 text-center">
                        <label for="foto-profil" class="text-form">Foto Profil / Logo Toko</label>
                        <img id="photo-preview" 
                        src="<?= isset($data_toko['profile_photo']) ? $data_toko['profile_photo'] . '?' . time() : 'icon.jpg' ?>" 
                             width="300" alt="Foto Profil Toko" />
                        <br />
                        <label class="btn btn-primary mt-7" style="margin-top: 20px;">
                            Pilih Foto
                            <input type="file" id="profile_photo" name="profile_photo" accept="image/*" style="display: none;" onchange="previewImage(event)">
                        </label>
                    </div>
                <div class="col-md-8">
                    <div class="row">
                        <div class="col-md-6 form-group" style="margin-bottom: 40px;">
                            <label for="username" class="text-form">Username Toko</label>
                            <div class="input-group">
                                <span class="input-group-text">@</span>
                                <input class="form-control" id="username" name="username" placeholder="Buat Username" type="text" 
                                           value="<?= htmlspecialchars($data_toko['username'] ?? '') ?>" required> 

                            </div>
                        </div>
                        <!-- Nama -->
                        <div class="col-md-6 form-group">
                            <label for="name" class="text-form">Nama Toko</label>
                            <input class="form-control" id="name" name="name" placeholder="Nama Toko" type="text" 
                                value="<?= htmlspecialchars($data_toko['name'] ?? '') ?>" required>
                        </div>

                        <!-- Media Sosial -->
                        <div class="col-md-6 form-group">
                            <label class="text-form">Media Sosial</label>
                            <div class="input-group mb-2">
                                <span class="input-group-text">Instagram</span>
                                <input class="form-control" id="medsos_instagram" name="medsos_instagram" placeholder="Username Instagram" 
                                    type="text" value="<?= htmlspecialchars($data_toko['medsos_instagram'] ?? '') ?>">
                            </div>
                            <div class="input-group mb-2">
                                <span class="input-group-text">Facebook</span>
                                <input class="form-control" id="medsos_facebook" name="medsos_facebook" placeholder="Username Facebook" 
                                    type="text" value="<?= htmlspecialchars($data_toko['medsos_facebook'] ?? '') ?>" >
                            </div>
                        </div>

                        <!-- Foto Toko -->
                        <div class="col-md-6 form-group">
                            <label for="foto_toko" class="text-form">Foto Toko / Tempat Rental *</label>
                            <div class="input-group">
                                <input class="form-control" id="foto_toko" name="foto_toko" type="file" accept="image/*" required />
                            </div>
                        </div>

                        <!-- Alamat Toko -->
                        <div class="col-md-12 form-group">
                            <label for="alamat" class="text-form" style="margin-top: 20px;">Alamat Toko / Tempat Rental *</label>
                            <textarea class="form-control" id="alamat" name="alamat" rows="4" placeholder="Masukkan alamat toko/tempat rental Anda dengan lengkap" required><?= htmlspecialchars($data_toko['alamat'] ?? '') ?></textarea>
                        </div>

                        <!-- Deskripsi -->
                        <div class="col-md-12 form-group">
                            <label for="deskripsi" class="text-form">Deskripsi Toko</label>
                            <textarea class="form-control" id="deskripsi" name="deskripsi" rows="4" placeholder="Masukkan deskripsi tentang layanan dan produk Anda" required><?= htmlspecialchars($data_toko['deskripsi'] ?? '') ?></textarea>
                        </div>

                        <div class="text-end mt-4">
                            <button class="btn btn-success" style="margin-left: 20px;" name="submit_profile" type="submit">Simpan profil</button>

                        </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </main>

<script>
  
  function previewImage(event, imgId) {
            var reader = new FileReader();
            reader.onload = function(){
                var output = document.getElementById(imgId);
                output.src = reader.result;
                output.style.display = 'block';
            };
            reader.readAsDataURL(event.target.files[0]);
        }

        document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('profile-form'); // Ambil formulir
    
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault(); // Mencegah form refresh halaman

            const formData = new FormData(form);

            fetch('pages/profile_admin.php', {
                method: 'POST',
                body: formData,
            })
            .then(response => response.json()) // Parse respons JSON
            .then(data => {
                if (data.success) {
                    // Update tampilan dengan data terbaru
                    document.getElementById('username').value = data.username;
                    document.getElementById('name').value = data.name;
                    document.getElementsByName('medsos_instagram')[0].value = data.medsos_instagram;
                    document.getElementsByName('medsos_facebook')[0].value = data.medsos_facebook;
                    document.getElementById('foto_toko').value = data.foto_toko;
                    document.getElementById('alamat').value = data.alamat;
                    document.getElementById('deskripsi').value = data.deskripsi;
                    document.getElementById('photo-preview').src = data.profile_photo; // Update foto

                    alert('Profil berhasil diperbarui!');
                    // window.location.href = '/TUGAS_AKHIR_KESYA/index_admin.php?page=profile_admin';
                } else {
                    alert(data.error || 'Terjadi kesalahan!');
                }
            })
        .catch(error => {
            console.error('Error:', error);
            alert('Gagal memperbarui profil.');
        });
    });
} else {
    console.error('form not found');
}
});
    
</script>
</body>
