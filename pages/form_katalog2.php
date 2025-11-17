<?php

session_start();

include 'koneksi.php';
include 'session_id.php';
include 'proses/proses_form_katalog.php';

?>

<html>
  <head>
    <style>
      .container {
        max-width: 1200px;
        margin-top: 20px;
        background-color: #ffffff;
        padding: 70px;
        border-radius: 8px;
        box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
       }
    }
    .form-label {
        font-weight: bold;
    }
    .form-control, .form-select {
        margin-bottom: 20px;
    }
    .btn-primary, .btn-secondary {
        margin-top: 20px;
    }
    .form-check-label {
        margin-right: 20px;
    }
    .form-check-input {
        margin-right: 5px;
    }
    .text-form{
        margin-bottom: 5px;
        font-weight: bold; 
        text-align: center;
        justify-content: center;
        align-items: center;
        font-size: 20px;
    }
    .text-form-2{
        margin-bottom: 10px;
        
        text-align: center;
        justify-content: center;
        align-items: center;
        font-size: 15px;
    }

    .input-group-text{
      margin-bottom: 20px;
    }
    .image-placeholder {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      text-align: center; /* Pastikan teksnya rata tengah */
    }
    .image-placeholder img {
      width: 150px;
      height: 150px;
      border-radius: 50%;
      object-fit: cover;
      border: 1px solid #ddd;
      margin-bottom: 10px;
    }
    #photo-preview-container {
      display: flex;
      flex-wrap: nowrap;
      gap: 20px;
      justify-content: center;
      overflow-x: auto;
    }
    #photo-preview-container img {
      width: 150px;
      height: 150px;
      border-radius: 8px;
      object-fit: cover;
      border: 1px solid #ddd;
    }
    .btn-tambah-foto {
        margin-top: 10px;
        display: none; /* Sembunyikan tombol ini secara default */
        
        margin-right: 100px;
    }
    .btn-outline-primary {
        margin-top: 10px;
        margin-left : 105px;
    }
    .btn-outline-secondary {
        margin-top: 10px;
        margin-left : 105px;
    }
    .photo-costume {
      margin-left: 320px;
      margin-bottom: 30px;
    } 

    .remove-button {
        position: absolute;
        top: 0;
        right: 0;
        background: red;
        color: white;
        border: none;
        border-radius: 50%;
        width: 20px;
        height: 20px;
        cursor: pointer;
    }
    </style>

</head>
<body>
<div class="container">
   <form action="/TUGAS_AKHIR_KESYA/proses/proses_form_katalog.php" method="POST" enctype="multipart/form-data">
    <div class="row">
        <div class="col-md-4 photo-costume">
        <input type="hidden" name="id" value="<?php echo isset($_GET['id']) ? $_GET['id'] : ''; ?>">
            
        <div class="image-placeholder" id="imagePlaceholder">
                <label for="input-foto" class="text-form">Masukkan Foto Kostum Anda</label>
                <label for="teks" class="text-form-2">(Max 5 foto)</label>
                    <img id="default-photo" src="<?php echo htmlspecialchars($data['foto_kostum'] ?? 'default.jpg'); ?>" alt="Default Profile">
                    <div id="photo-preview-container"></div>
                    <button type="button" class="btn btn-outline-primary btn-tambah-foto" onclick="addMorePhotos()">+ Tambah Foto</button> <!-- Tombol tambah foto -->
              </div>
            <label class="btn btn-outline-secondary" id="choosePhotoButton">
                Pilih Foto
                <input type="file" id="input-foto" name="input_foto[]" accept="image/*" style="display: none;" multiple onchange="previewImages(event)">
            </label>
            <p class="error-message" id="errorMessage"></p>
        </div>
    </div>
    <div class="row">
     <div class="col-md-6">
        <div class="mb-3">
          <label class="form-label" for="judulPost"> Judul Post </label>
          <input class="form-control" name="judulPost" id="judulPost" type="text" 
          value="<?php echo htmlspecialchars($data['judul_post'] ?? ''); ?>" placeholder="Rental Cosplay Keqing Opulent Genshin Impact" required />
        </div>
     </div>
     <div class="col-md-6">
      <div class="mb-3">
       <label class="form-label" for="kategori"> Kategori </label>
       <select class="form-select" name="kategori" id="kategori" required onchange="handleKategoriChange()">
        <option value="Cosplay" <?php echo ($data['kategori'] ?? '') === 'Cosplay' ? 'selected' : ''; ?>> Cosplay</option>
        <option value="Adat Daerah" <?php echo ($data['kategori'] ?? '') === 'Adat Daerah' ? 'selected' : ''; ?>> Adat Daerah</option>
       </select>
      </div>
     </div>
    </div>
    <div class="row">
     <div class="col-md-6">
      <div class="mb-3">
       <label class="form-label" for="series"> Series </label>
       <select class="form-select" name="series" id="series" required onchange="handleSeriesChange()">
                <option value="" <?php echo empty($data['series']) ? 'selected' : ''; ?>>Pilih Series</option>
       </select>
      </div>
     </div>
     <div class="col-md-6">
      <div class="mb-3">
       <label class="form-label" for="karakter"> Karakter </label>
       <select class="form-select" name="karakter" id="karakter" required>
        <option value="" <?php echo empty($data['karakter']) ? 'selected' : ''; ?>> Pilih Karakter </option>
       </select>
      </div>
     </div>
    </div>
    <div class="row">
     <div class="col-md-6">
      <div class="mb-3">
       <label class="form-label" for="ukuran"> Ukuran </label>
       <select class="form-select" name="ukuran" id="ukuran" required onchange="updateMuatSampaiOptions(this.value)">
        <option value="S" <?php echo ($data['ukuran'] ?? '') === 'S' ? 'selected' : ''; ?>> S </option>
        <option value="M" <?php echo ($data['ukuran'] ?? '') === 'M' ? 'selected' : ''; ?>> M </option>
        <option value="L" <?php echo ($data['ukuran'] ?? '') === 'L' ? 'selected' : ''; ?>> L </option>
        <option value="XL" <?php echo ($data['ukuran'] ?? '') === 'XL' ? 'selected' : ''; ?>> XL </option>
        <option value="XXL" <?php echo ($data['ukuran'] ?? '') === 'XXL' ? 'selected' : ''; ?>> XXL </option>
        <option value="XXXL" <?php echo ($data['ukuran'] ?? '') === 'XXXL' ? 'selected' : ''; ?>> XXXL </option>
       </select>
      </div>
     </div>
     <div class="col-md-6">
      <div class="mb-3">
       <label class="form-label" for="muatSampai"> Muat Sampai </label>
       <select class="form-select" name="muatSampai" id="muatSampai" required>
        <option value="S" <?php echo ($data['muat_sampai'] ?? '') === 'S' ? 'selected' : ''; ?>> S </option>
        <option value="M" <?php echo ($data['muat_sampai'] ?? '') === 'M' ? 'selected' : ''; ?>> M </option>
        <option value="L" <?php echo ($data['muat_sampai'] ?? '') === 'L' ? 'selected' : ''; ?>> L </option>
        <option value="XL" <?php echo ($data['muat_sampai'] ?? '') === 'XL' ? 'selected' : ''; ?>> XL </option>
        <option value="XXL" <?php echo ($data['muat_sampai'] ?? '') === 'XXL' ? 'selected' : ''; ?>> XXL </option>
        <option value="XXXL" <?php echo ($data['muat_sampai'] ?? '') === 'XXXL' ? 'selected' : ''; ?>> XXXL </option>
       </select>
      </div>
     </div>
    </div>
    <div class="row">
     <div class="col-md-6">
      <div class="mb-3">
       <label class="form-label" for="gender"> Gender </label>
       <select class="form-select" name="gender" id="gender" required>
        <option value="Laki-laki" <?php echo ($data['gender'] ?? '') === 'Laki-laki' ? 'selected' : ''; ?>> Laki-laki </option>
        <option value="Perempuan" <?php echo ($data['gender'] ?? '') === 'Perempuan' ? 'selected' : ''; ?>> Perempuan </option>
       </select>
      </div>
     </div>
     <div class="col-md-6">
      <div class="mb-3">
       <label class="form-label" for="hargaSewa"> Harga Sewa </label>
       <div class="input-group">
        <input class="form-control" name="hargaSewa" id="hargaSewa" placeholder="Tanpa titik" type="number" 
        value="<?php echo htmlspecialchars($data['harga_sewa'] ?? ''); ?>" min="0" required />
        <span class="input-group-text">
         /
        </span>
        <input class="form-control" name="jumlahHari" id="jumlahHari" type="number"
        value="<?php echo htmlspecialchars($data['jumlah_hari'] ?? ''); ?>"  placeholder="3" min="1" required />
        <span class="input-group-text"> hari </span>
       </div>
      </div>
     </div>
    </div>
    <div class="row">
     <div class="col-md-6">
      <div class="mb-3">
       <label class="form-label" for="deskripsi"> Deskripsi </label>
       <textarea class="form-control" name="deskripsi" id="deskripsi" rows="5" required><?php echo htmlspecialchars($data['deskripsi'] ?? ''); ?></textarea>
      </div>
     </div>
     <div class="col-md-6">
      <div class="mb-3">
       <label class="form-label" for="kebijakan"> Kebijakan Penyewaan </label>
       <textarea class="form-control" name="kebijakan" id="kebijakan" rows="5" required><?php echo htmlspecialchars($data['kebijakan_penyewaan'] ?? ''); ?></textarea>
      </div>
     </div>
    </div>
    <div class="row">
     <div class="col-md-12">
      <div class="mb-3">
       <label class="form-label"> Berikan keterangan kelengkapan kostum </label>
       <div>
        <div class="form-check form-check-inline">
         <input class="form-check-input" id="aktif" name="keterangan" type="radio" value="aktif" required 
         <?php echo (isset($data['keterangan']) && $data['keterangan'] === 'aktif') ? 'checked' : ''; ?> />
         <label class="form-check-label" for="aktif"> Aktif </label>
        </div>
        <div class="form-check form-check-inline">
         <input class="form-check-input" id="nonAktif" name="keterangan" type="radio" value="nonAktif" required
         <?php echo (isset($data['keterangan']) && $data['keterangan'] === 'nonAktif') ? 'checked' : ''; ?>  />
         <label class="form-check-label" for="nonAktif">Non Aktif (Draft) </label>
        </div>
       </div>
      </div>
     </div>
    </div>
    <div class="d-flex justify-content-between">
    <?php
           $url = isset($_SERVER['HTTP_REFERER']) ? htmlspecialchars($_SERVER['HTTP_REFERER']) : '#';
           ?>
           <a class="btn btn-secondary" href="<?=$url?>">Kembali</a>
     <button class="btn btn-primary" type="submit" name="submit">Simpan </button>
    </div>
   </form>
</div>

<script src="TUGAS_AKHIR_KESYA/javascript/index_form_katalog2.js"></script>
       

</body>
</html>