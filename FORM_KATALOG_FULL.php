<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);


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

const seriesOptions = {
    "Cosplay": {
        "attack-on-titan": "Attack on Titan",
        "demon-slayer": "Demon Slayer",
        "genshin-impact": "Genshin Impact",
        "naruto": "Naruto"
    },
    "Adat Daerah": {
        "kalimantan-barat": "Kalimantan Barat - Teluk Belanga",
        "sumatera-utara": "Sumatera Utara - Ulos"
    }
};

const karakterOptions = {
    "attack-on-titan": ["Eren Yeager", "Mikasa Ackerman", "Armin Arlert"],
    "demon-slayer": ["Tanjiro Kamado", "Nezuko Kamado", "Zenitsu Agatsuma"],
    "genshin-impact": ["Keqing", "Diluc", "Zhongli"],
    "naruto": ["Naruto Uzumaki", "Sasuke Uchiha", "Sakura Haruno"]
};

function handleKategoriChange() {
    const kategori = document.getElementById('kategori').value;
    const karakter = document.getElementById('karakter');
    const series = document.getElementById('series');

    series.innerHTML = '<option value="" selected>Pilih Series</option>';
    karakter.innerHTML = '<option value="" selected>Pilih Karakter</option>';


    if (kategori === 'Cosplay') {
        karakter.disabled = false; // Aktifkan karakter
        series.disabled = false;   // Aktifkan series
        // Isi dengan pilihan series untuk Cosplay
        for (const [key, value] of Object.entries(seriesOptions["Cosplay"])) {
            const option = new Option(value, key);
            series.add(option);
        }
    } else if (kategori === 'Adat Daerah') {
        karakter.disabled = true;  // Nonaktifkan karakter
        series.disabled = false;   // Aktifkan series
        // Isi dengan pilihan series untuk Adat Daerah
        for (const [key, value] of Object.entries(seriesOptions["Adat Daerah"])) {
            const option = new Option(value, key);
            series.add(option);
        }
    }
}

function handleSeriesChange() {
    const series = document.getElementById('series').value;
    const karakter = document.getElementById('karakter');

    // Kosongkan pilihan karakter
    karakter.innerHTML = '<option value="" selected>Pilih Karakter</option>';

    if (karakterOptions[series]) {
        karakter.disabled = false; // Aktifkan karakter jika ada pilihan
        // Isi dengan karakter yang sesuai dengan series yang dipilih
        karakterOptions[series].forEach(function(character) {
            const option = new Option(character, character.toLowerCase().replace(/\s+/g, '-'));
            karakter.add(option);
        });
    } else {
        karakter.disabled = true; // Nonaktifkan karakter jika series bukan dari Cosplay
    }
}

// Inisialisasi ketika halaman dimuat
document.addEventListener("DOMContentLoaded", function() {
    handleKategoriChange();
});

function updateMuatSampaiOptions(ukuranPilihan) {
const muatSampaiSelect = document.getElementById("muatSampai");
const allOptions = Array.from(muatSampaiSelect.options);

allOptions.forEach(option => {
    if (sizeHierarchy.indexOf(option.value) <= sizeHierarchy.indexOf(ukuranPilihan)) {
        option.disabled = true; // Nonaktifkan jika ukuran lebih kecil atau sama
    } else {
        option.disabled = false; // Aktifkan ukuran yang lebih besar
    }
});
}

// Menangani perubahan ukuran
document.getElementById("ukuran").addEventListener("change", function() {
const ukuranPilihan = this.value; // Ambil ukuran yang dipilih
updateMuatSampaiOptions(ukuranPilihan); // Perbarui opsi Muat Sampai
});

// Inisialisasi ketika halaman dimuat
document.addEventListener("DOMContentLoaded", function() {
handleKategoriChange();
updateMuatSampaiOptions(document.getElementById("ukuran").value); // update pada saat load
});


document.getElementById("hargaSewa").addEventListener("input", function (e) {
    let value = e.target.value;
    // Hapus karakter non-angka
    e.target.value = value.replace(/[^0-9]/g, "");
});

document.getElementById("jumlahHari").addEventListener("input", function (e) {
    let value = e.target.value;
    // Hapus karakter non-angka
    e.target.value = value.replace(/[^0-9]/g, "");
});

document.querySelector("form").addEventListener("submit", function (e) {
    const hargaSewa = document.getElementById("hargaSewa").value;
    const jumlahHari = document.getElementById("jumlahHari").value;

    if (!hargaSewa || isNaN(hargaSewa) || hargaSewa <= 0) {
        alert("Harga Sewa harus diisi dengan angka positif.");.
        e.preventDefault();
    }

    if (!jumlahHari || isNaN(jumlahHari) || jumlahHari <= 0) {
        alert("Jumlah Hari harus diisi dengan angka lebih besar dari nol.");
        e.preventDefault();
    }
});
</script>
       

</body>
</html>