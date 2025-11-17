document.addEventListener("DOMContentLoaded", function () {
    const menuItems = document.querySelectorAll(".menu-item");
    const mainContent = document.getElementById("main-content");

    // Fungsi untuk memuat halaman
    const loadPage = (page, params = "") => {
        const url = `pages/${page}.php${params ? `?${params}` : ""}`;
        console.log(`Fetching URL: ${url}`); // Debugging
        fetch(url) 
            .then((response) => {
                if (!response.ok) throw new Error("Page not found");
                return response.text();
            })
            .then((html) => {
                mainContent.innerHTML = html;

                const newUrl = `${window.location.origin}${window.location.pathname}?page=${page}${params ? `&${params}` : ""}`;
                window.history.pushState({ page }, "", newUrl);

                const tambahKostumButton = document.querySelector('.btn-success[data-target="form_katalog2"]');
                if (tambahKostumButton) {
                    tambahKostumButton.addEventListener("click", function (event) {
                        event.preventDefault();
                        loadPage("form_katalog2");
                    });
                }

                const editButtons = document.querySelectorAll('.btn-primary[data-target="form_katalog2"]');

                editButtons.forEach(function (button) {
                    button.addEventListener('click', function (event) {
                        event.preventDefault(); // Mencegah navigasi default
                        const id = this.getAttribute('data-id');
                        console.log(`Editing ID: ${id}`);
                        if (id ) {
                            loadPage("form_katalog2", `id=${id}`);
                        } else {
                            alert('Gagal mendapatkan data untuk mengedit.');
                        }
                    });
                });
            })
            .catch((error) => {
                mainContent.innerHTML = `<p>Error loading page: ${error.message}</p>`;
            });
    };

    // Muat halaman default (Dashboard)
    loadPage("profile_admin");

    // Event listener untuk navigasi menu
    menuItems.forEach((item) => {
        item.addEventListener("click", function (event) {
            event.preventDefault();

            // Atur menu aktif
            menuItems.forEach((i) => i.classList.remove("active"));
            this.classList.add("active");

            // Muat halaman sesuai data-target
            const page = this.getAttribute("data-page");
            const id = this.getAttribute("data-id"); // Ambil parameter ID, jika ada
            loadPage(page, id ? `id=${id}` : ""); // Ambil href dari tombol

        });
    });

    // Tangani back/forward button
    window.addEventListener("popstate", function (event) {
        if (event.state && event.state.page) {
            loadPage(event.state.page);
        }
    });

    // Muat halaman awal berdasarkan URL
    const urlParams = new URLSearchParams(window.location.search);
    const initialPage = urlParams.get("page") || "dashboard_admin";
    loadPage(initialPage);


  let existingImages = [];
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
        
        const selectedSeries = document.getElementById('series').value;
        if (selectedSeries) {
            handleSeriesChange();
        }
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
});
