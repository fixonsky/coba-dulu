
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































