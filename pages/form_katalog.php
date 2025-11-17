<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = 'localhost';
$user = 'root';
$pass = 'password123';
$dbname = 'daftar_akun';

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}

session_start();

$iduser = $_SESSION['id_user']; 

if (!isset($_SESSION['id_user'])) {
    header("Location: login.php?error=sesi_berakhir");
    exit();
}

$data = [];


if (isset($_GET['id'])) {
    $id = $_GET['id'];
    echo "<script>console.log('ID received: $id');</script>";
    if (is_numeric($id)) {
        // ID valid, lanjutkan proses
        // Misalnya, ambil data dari database
        $query = "SELECT * FROM form_katalog WHERE id = ? AND id_user = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $id, $_SESSION['id_user']);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $data = $result->fetch_assoc();
            echo "<input type='file' name='input_foto[]' value='{$data['foto_kostum']}'>";
            echo "<input type='text' name='judulPost' value='{$data['judul_post']}'>";
            
            echo "<select name='kategori'>";
            echo "<option value='Cosplay' " . ($data['kategori'] === 'Cosplay' ? 'selected' : '') . ">Cosplay</option>";
            echo "<option value='Adat Daerah' " . ($data['kategori'] === 'Adat Daerah' ? 'selected' : '') . ">Adat Daerah</option>";
            echo "</select>";

            echo "<select name='series'>";
            echo "<option value='' " . (empty($data['series']) ? 'selected' : '') . ">Pilih Series</option>";
            // Tambahkan opsi lainnya berdasarkan data yang ada
            echo "</select>";

            echo "<select name='karakter'>";
            echo "<option value='' " . (empty($data['karakter']) ? 'selected' : '') . ">Pilih Karakter</option>";
            // Tambahkan opsi lainnya berdasarkan data yang ada
            echo "</select>";

            echo "<select name='ukuran'>";
            echo "<option value='S' " . ($data['ukuran'] === 'S' ? 'selected' : '') . ">S</option>";
            echo "<option value='M' " . ($data['ukuran'] === 'M' ? 'selected' : '') . ">M</option>";
            echo "<option value='L' " . ($data['ukuran'] === 'L' ? 'selected' : '') . ">L</option>";
            echo "<option value='XL' " . ($data['ukuran'] === 'XL' ? 'selected' : '') . ">XL</option>";
            echo "<option value='XXL' " . ($data['ukuran'] === 'XXL' ? 'selected' : '') . ">XXL</option>";
            echo "<option value='XXXL' " . ($data['ukuran'] === 'XXXL' ? 'selected' : '') . ">XXXL</option>";
            echo "</select>";

            echo "<select name='muatSampai'>";
            echo "<option value='S' " . ($data['muat_sampai'] === 'S' ? 'selected' : '') . ">S</option>";
            echo "<option value='M' " . ($data['muat_sampai'] === 'M' ? 'selected' : '') . ">M</option>";
            echo "<option value='L' " . ($data['muat_sampai'] === 'L' ? 'selected' : '') . ">L</option>";
            echo "<option value='XL' " . ($data['muat_sampai'] === 'XL' ? 'selected' : '') . ">XL</option>";
            echo "<option value='XXL' " . ($data['muat_sampai'] === 'XXL' ? 'selected' : '') . ">XXL</option>";
            echo "<option value='XXXL' " . ($data['muat_sampai'] === 'XXXL' ? 'selected' : '') . ">XXXL</option>";
            echo "</select>";

            echo "<select name='gender'>";
            echo "<option value='Laki-laki' " . ($data['gender'] === 'Laki-laki' ? 'selected' : '') . ">Laki-laki</option>";
            echo "<option value='Perempuan' " . ($data['gender'] === 'Perempuan' ? 'selected' : '') . ">Perempuan</option>";
            echo "</select>";

            echo "<input type='number' name='hargaSewa' value='{$data['harga_sewa']}' min='0'>";
    
            echo "<input type='number' name='jumlahHari' value='{$data['jumlah_hari']}' min='1'>";
          
            echo "<textarea name='deskripsi'>{$data['deskripsi']}</textarea>";

            echo "<textarea name='kebijakan'>{$data['kebijakan_penyewaan']}</textarea>";

            echo "<div class='form-check form-check-inline'>";
            echo "<input class='form-check-input' id='aktif' name='keterangan' type='radio' value='aktif' required " . 
                ((isset($data['keterangan']) && $data['keterangan'] === 'aktif') ? 'checked' : '') . ">";
            echo "<label class='form-check-label' for='aktif'>Aktif</label>";
            echo "</div>";

            echo "<div class='form-check form-check-inline'>";
            echo "<input class='form-check-input' id='nonAktif' name='keterangan' type='radio' value='nonAktif' required " . 
                ((isset($data['keterangan']) && $data['keterangan'] === 'nonAktif') ? 'checked' : '') . ">";
            echo "<label class='form-check-label' for='nonAktif'>Non Aktif (Draft)</label>";
            echo "</div>";
            // Tampilkan form dengan data
        } else {
            echo "Data tidak ditemukan.";
        }
    } else {
        echo "ID tidak valid.";
    }
} else {
    echo "Parameter ID tidak ada.";
}

$data = array_merge([
    'judul_post' => '',
    'kategori' => '',
    'series' => '',
    'karakter' => '',
    'ukuran' => '',
    'muat_sampai' => '',
    'gender' => '',
    'harga_sewa' => '',
    'jumlah_hari' => '',
    'kebijakan_penyewaan' => '',
    'deskripsi' => '',
    'keterangan' => '',
    'foto_kostum' => '',
], $data);

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Ambil data dari form
    $judulPost = $_POST['judulPost'];
    $kategori = $_POST['kategori'];
    $series = $_POST['series'];
    $karakter = $_POST['karakter'];
    $ukuran = $_POST['ukuran'];
    $muatSampai = $_POST['muatSampai'];
    $gender = $_POST['gender'];
    $hargaSewa = $_POST['hargaSewa'];
    $jumlahHari = $_POST['jumlahHari'];
    $kebijakan = $_POST['kebijakan'];
    $deskripsi = $_POST['deskripsi'];
    $keterangan = $_POST['keterangan'];
  
    // Proses upload foto
    $fotoKostum = '';
    if (!empty($_FILES['input_foto']['name'][0])) {
        $fotoArray = [];
        foreach ($_FILES['input_foto']['tmp_name'] as $key => $tmp_name) {
            $filename = time() . "_" . basename($_FILES['input_foto']['name'][$key]);
            $filename = str_replace(' ', '_', $filename); // Mengganti spasi dengan _
            $targetPath = "foto_kostum/" . $filename;
            if (move_uploaded_file($tmp_name, $targetPath)) {
                $fotoArray[] = $filename;
            }
        }
        $fotoKostum = implode(',', $fotoArray);
    }
  
    $id = isset($_POST['id']) ? intval($_POST['id']) : null;
    // Proses simpan data
  if ($id > 0) { // Jika ID ada, berarti kita ingin memperbarui data
      $query = "UPDATE form_katalog SET judul_post = ?, kategori = ?, series = ?, karakter = ?, ukuran = ?, muat_sampai = ?, gender = ?, harga_sewa = ?, jumlah_hari = ?, kebijakan_penyewaan = ?, deskripsi = ?, keterangan = ?, foto_kostum = ? WHERE id = ? AND id_user = ?";
      $stmt = $conn->prepare($query);
      $stmt->bind_param("sssssssssssssii", $judulPost, $kategori, $series, $karakter, $ukuran, $muatSampai, $gender, $hargaSewa, $jumlahHari, $kebijakan, $deskripsi, $keterangan, $fotoKostum, $id, $iduser);
      if ($stmt->execute()) {
          header("Location: /TUGAS_AKHIR_KESYA/index_admin.php?status=updated");
          exit();
      } else {
          echo "Error: " . $stmt->error;
      }
  } else { 
    $query = "INSERT INTO form_katalog (id_user, judul_post, kategori, series, karakter, ukuran, muat_sampai, gender, harga_sewa, jumlah_hari, kebijakan_penyewaan, deskripsi, keterangan, foto_kostum) 
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
      $stmt = $conn->prepare($query);
    $stmt->bind_param("isssssssssssss", $iduser, $judulPost, $kategori, $series, $karakter, $ukuran, $muatSampai, $gender, $hargaSewa, $jumlahHari, $kebijakan, $deskripsi, $keterangan, $fotoKostum);
  }
    if ($stmt->execute()) {
      header("Location: /TUGAS_AKHIR_KESYA/index_admin.php?status=success");
      exit();
    } else {
        echo "Error: " . $stmt->error; // Mencetak error pada stmt
    }
  
    $conn->close();
  }
?>
<html>
  <head>
    <style>
      /* anggap saja ini style nya  */
    </style>

</head>
<body>
<div class="container">
   <form action="/TUGAS_AKHIR_KESYA/proses/proses_form_katalog.php" method="POST" enctype="multipart/form-data">
    <div class="row">
        <div class="col-md-4 photo-costume">
      
            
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

<script>


let existingImages = [];

const sizeHierarchy = ["S", "M", "L", "XL", "XXL", "XXXL"]; // Urutan ukuran

const requiredFields = [
    "judulPost",
    "kategori",
    "series",
    "karakter",
    "ukuran",
    "muatSampai",
    "gender",
    "hargaSewa",
    "jumlahHari",
    "deskripsi",
    "kebijakan",
    "keterangan"
];

document.querySelector("form").addEventListener("submit", function (e) {
    let allFilled = true;

    // Cek setiap field jika sudah terisi
    requiredFields.forEach(field => {
        let element = document.querySelector(`[name="${field}"]`);
        if (element) {
            if (element.tagName === "SELECT" && element.value === "") {
                allFilled = false;
            }
            if (element.tagName === "TEXTAREA" && element.value.trim() === "") {
                allFilled = false;
            }
            if (element.type === "radio" && !document.querySelector(`input[name="${field}"]:checked`)) {
                allFilled = false;
            }
            if (element.tagName === "INPUT" && element.type !== "radio" && element.value.trim() === "") {
                allFilled = false;
            }
        }
    });

        // Jika ada field yang tidak terisi
        if (!allFilled) {
            alert("Ada field yang tidak terisi. Harap isi semua field yang diperlukan.");
            e.preventDefault(); // Hentikan pengiriman form
            return; // Keluar dari fungsi
        }
    
});

 

function previewImages(event) {
const files = event.target.files; // Ambil file yang dipilih
const photoPreviewContainer = document.getElementById('photo-preview-container'); // Container preview
const defaultPhoto = document.getElementById('default-photo'); // Gambar default
const errorMessage = document.getElementById('errorMessage'); // Pesan error
const tambahFotoButton = document.querySelector('.btn-tambah-foto');
const choosePhotoButton = document.getElementById('choosePhotoButton');


// Kosongkan container sebelum menambahkan gambar baru

errorMessage.textContent = '';

// Validasi batas maksimal 5 file
if (existingImages.length + files.length > 5) {
  errorMessage.textContent = 'Anda hanya dapat mengunggah maksimal 5 foto.';
  event.target.value = ''; // Reset input file
  return;
}

if (files.length > 0) {
// Sembunyikan foto default
defaultPhoto.style.display = 'none';
choosePhotoButton.style.display = 'none';
tambahFotoButton.style.display = 'block';

// Loop melalui file gambar
Array.from(files).forEach((file) => {
  if (file.type.startsWith('image/')) { // Validasi file adalah gambar
    const reader = new FileReader();

    reader.onload = function(e) {
      // Buat elemen img untuk setiap gambar
      const imgElement = document.createElement('img');
      imgElement.src = e.target.result;
      const removeButton = document.createElement('button');
      removeButton.innerHTML = '✖'; // Simbol X
      removeButton.className = 'remove-button';
      removeButton.onclick = function() {
          deleteImage(imgElement, removeButton);
      };

      const container = document.createElement('div');
      container.style.position = 'relative';
      container.appendChild(imgElement);
      container.appendChild(removeButton);
      photoPreviewContainer.appendChild(container);

      existingImages.push(e.target.result);
    };

    reader.onerror = function() {
      console.error("Gagal membaca file!");
    };

    reader.readAsDataURL(file); // Membaca file sebagai URL data
  }
});
} 
if (existingImages.length >= 5) {
  tambahFotoButton.style.display = 'none'; // Sembunyikan tombol tambah jika sudah mencapai 5
}
}

function addMorePhotos() {
document.getElementById('input-foto').click(); // Memanggil dialog pemilihan file
}

function deleteImage(imgElement, removeButton) {
const photoPreviewContainer = document.getElementById('photo-preview-container');
// Menghapus elemen gambar dan tombol hapus dari DOM
photoPreviewContainer.removeChild(imgElement.parentElement);
existingImages = existingImages.filter(image => image !== imgElement.src); // Menghapus dari array yang tersimpan

// Periksa jika sudah tidak ada gambar
if (existingImages.length === 0) {
    document.getElementById('default-photo').style.display = 'block'; // Tampilkan gambar default
    document.getElementById('choosePhotoButton').style.display = 'block'; // Tampilkan tombol pilih foto
    document.querySelector('.btn-tambah-foto').style.display = 'none'; // Sembunyikan tombol tambah foto
}
}
// anggap saja ini fungsi yang lain
    </script>
       </body>
       </html>



































       