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

    fetch('proses/proses_profile_admin.php', {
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
            document.getElementById('photo-preview').src = data.photo-preview; // Update foto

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
