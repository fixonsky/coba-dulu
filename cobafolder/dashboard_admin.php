<style>
    body {
        font-family: Arial, sans-serif;
    }

    .form-header {
        background-color: #f5f5f5; /* Warna latar belakang yang lebih terang */
        padding: 20px; /* Padding untuk memberi ruang */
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
        font-size: 20px;
        font-weight: bold;
        color: #333; /* Warna teks */
        font-family: monospace;
        padding-bottom: 5px;
        padding-top: -20px;
    }
    .form-section {
        background-color: #fff;
        padding: 20px;
        padding-top: 50px;
        border-radius: 5px;
        box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
        margin-left : -35px;
        margin-top: 0px;  /* Pertahankan margin atas */
        margin-right: 0;
        margin-bottom: -35px;  
    }
    .card {
        margin-bottom: 20px;
        margin-top: 40px;
        
    }
    .card-text {
        color: white;
        font-weight: bold;
        text-align : center;
    }
    .table-container {
        margin-top: 20px;
        margin-bottom: 20px;
        border: 5px solid #ddd;
        border-radius: 4px;
        padding: 15px;
        background-color: #80AF81;
    }

    .table-container2 {
        margin-top: 20px;
        margin-bottom: 20px;
        border: 5px solid #ddd;
        border-radius: 4px;
        padding: 15px;
        background-color: #E9C46A;
    }
    .table-container3 {
        margin-top: 20px;
        margin-bottom: 20px;
        border: 5px solid #ddd;
        border-radius: 4px;
        padding: 15px;
        background-color: #9B7EBD;
    }
    .table-container4 {
        margin-top: 20px;
        margin-bottom: 20px;
        border: 5px solid #ddd;
        border-radius: 4px;
        padding: 15px;
        background-color: #7AB2D3;
    }
    .table-title {
        font-size: 30px;
        font-weight: bold;
        margin-bottom: 10px;
        text-align : center;
        color: black;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 10px;
        
    }
    .body1 {
        background-color : #D6EFD8; 
    }
    .head1 {
        background-color: #9CDBA6;
    }
    table th, table td {
        border: 1px solid black;
        padding: 8px;
        text-align: center;
    }

    .scrollable {
        max-height: 400px;
        overflow-y: auto;
    }
</style>
    
<main class="col-md-20 ml-sm-auto col-lg-30 px-4 content" role="main" style="margin-left : 10px; margin-top: -20px;">
<div class="form-section mt-4">
    <div class="form-header">
        <h2 class="form-title">Dashboard</h2>
    </div>
    <div class="row">
        <!-- Card 1 -->
        <div class="col-md-3">
            <div class="card text-white" style="background-color : #80AF81;">
                <div class="card-body text-center">
                    <i class="fa fa-chart-bar fa-2x mb-3"></i> <!-- Ikon Total Transaksi -->
                    <h5 class="card-title">$244</h5>
                    <p class="card-text">Total Transaksi</p>
                </div>
            </div>
        </div>

        <!-- Card 2 -->
        <div class="col-md-3">
            <div class="card text-white" style="background-color: #E9C46A;">
                <div class="card-body text-center">
                    <i class="fa fa-shopping-cart fa-2x mb-3"></i> <!-- Ikon Peminjaman Aktif -->
                    <h5 class="card-title">$199.4</h5>
                    <p class="card-text">Peminjaman Aktif</p>
                </div>
            </div>
        </div>

        <!-- Card 3 -->
        <div class="col-md-3">
            <div class="card text-white" style="background-color: #9B7EBD;">
                <div class="card-body text-center">
                    <i class="fa fa-wallet fa-2x mb-3"></i> <!-- Ikon Total Penghasilan -->
                    <h5 class="card-title">900</h5>
                    <p class="card-text">Total Penghasilan</p>
                </div>
            </div>
        </div>

        <!-- Card 4 -->
        <div class="col-md-3">
            <div class="card text-white" style="background-color: #7AB2D3;">
                <div class="card-body text-center">
                    <i class="fa fa-boxes fa-2x mb-3"></i> <!-- Ikon Barang Tersedia -->
                    <h5 class="card-title">500</h5>
                    <p class="card-text">Barang Tersedia</p>
                </div>
            </div>
        </div>
    </div>



    <!-- Tabel Total Transaksi -->
    <div class="table-container">
        <div class="table-title">TOTAL TRANSAKSI</div>
        <div class="scrollable">
            <table>
                <thead class="head1">
                    <tr>
                        <th>No</th>
                        <th>Nama Penyewa</th>
                        <th>Kostum</th>
                        <th>Jumlah</th>
                        <th>Harga</th>
                        <th>Tanggal Sewa</th>
                        <th>Lama Sewa</th>
                        <th>Tanggal Kembali</th>
                        <th>Denda</th>
                        <th>Total Harga</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody class="body1">
                    <tr><td>1</td><td>John Doe</td><td>Adat Dayak Perempuan</td><td>1</td><td>300.000</td><td>2024-11-01</td><td>3 hari</td><td>2024-11-04</td><td>-</td><td>300.000</td><td>Selesai</td></tr>
                    <tr><td>2</td><td>Jane Smith</td><td>Samurai Armor</td><td>1</td><td>150.000</td><td>2024-11-03</td><td>2 hari</td><td>2024-11-05</td><td>-</td><td>150.000</td><td>Selesai</td></tr>
                    <tr><td>6</td><td>Ahmad Fauzi</td><td>Baju Adat Betawi</td><td>1</td><td>250.000</td><td>2024-11-10</td><td>3 hari</td><td>2024-11-13</td><td>-</td><td>250.000</td><td>Selesai</td></tr>
                    <tr><td>7</td><td>Siti Nurhaliza</td><td>Kostum Penyihir</td><td>2</td><td>250.000</td><td>2024-11-11</td><td>5 hari</td><td>2024-11-18</td><td>100.000</td><td>350.000</td><td>Selesai</td></tr>
                    <tr><td>8</td><td>Rizky Ramadhan</td><td>Kostum Spiderman</td><td>1</td><td>350.000</td><td>2024-11-12</td><td>2 hari</td><td>2024-11-14</td><td>-</td><td>350.000</td><td>Selesai</td></tr>
                    <tr><td>9</td><td>Mira Anggraini</td><td>Kostum India</td><td>1</td><td>200.000</td><td>2024-11-13</td><td>4 hari</td><td>2024-11-17</td><td>-</td><td>200.000</td><td>Dibatalkan</td></tr>
                    <tr><td>10</td><td>Andi Saputra</td><td>Kostum Astronaut</td><td>1</td><td>450.000</td><td>2024-11-14</td><td>6 hari</td><td>2024-11-21</td><td>50.000</td><td>500.000</td><td>Selesai</td></tr>
                    <tr><td>11</td><td>Desi Purnama</td><td>Kostum Mermaid</td><td>1</td><td>400.000</td><td>2024-11-15</td><td>3 hari</td><td>2024-11-18</td><td>-</td><td>400.000</td><td>Selesai</td></tr>
                    <tr><td>12</td><td>Budi Santoso</td><td>Kostum Robot</td><td>1</td><td>200.000</td><td>2024-11-16</td><td>5 hari</td><td>2024-11-23</td><td>100.000</td><td>300.000</td><td>Selesai</td></tr>
                    <tr><td>8</td><td>Rizky Ramadhan</td><td>Kostum Spiderman</td><td>1</td><td>350.000</td><td>2024-11-12</td><td>2 hari</td><td>2024-11-14</td><td>-</td><td>350.000</td><td>Selesai</td></tr>
                    <tr><td>9</td><td>Mira Anggraini</td><td>Kostum India</td><td>1</td><td>200.000</td><td>2024-11-13</td><td>4 hari</td><td>2024-11-17</td><td>-</td><td>200.000</td><td>Dibatalkan</td></tr>
                    <tr><td>10</td><td>Andi Saputra</td><td>Kostum Astronaut</td><td>1</td><td>450.000</td><td>2024-11-14</td><td>6 hari</td><td>2024-11-21</td><td>50.000</td><td>500.000</td><td>Selesai</td></tr>
                    <tr><td>11</td><td>Desi Purnama</td><td>Kostum Mermaid</td><td>1</td><td>400.000</td><td>2024-11-15</td><td>3 hari</td><td>2024-11-18</td><td>-</td><td>400.000</td><td>Selesai</td></tr>
                    <tr><td>12</td><td>Budi Santoso</td><td>Kostum Robot</td><td>1</td><td>200.000</td><td>2024-11-16</td><td>5 hari</td><td>2024-11-23</td><td>100.000</td><td>300.000</td><td>Selesai</td></tr>
                    <tr><td colspan="9" style="text-align: center; font-weight:bold; background-color: #9CDBA6;">TOTAL TRANSAKSI</td>
                        <td style="font-weight: bold;">2.950.000</td>
                        <td></td>
                    </tr>

                    
                    <!-- Tambahkan data lainnya -->
                </tbody>
            </table>
        </div>
    </div>

    <!-- Tabel Peminjaman Aktif -->
    <div class="table-container2">
        <div class="table-title">Peminjaman Aktif</div>
        <div class="scrollable">
            <table>
                <thead >
                    <tr style="background-color: #DEAA79">
                        <th>No</th>
                        <th>Nama Penyewa</th>
                        <th>Kontak</th>
                        <th>Tanggal Pinjam</th>
                        <th>Durasi</th>
                        <th>Tanggal Kembali</th>
                        <th>Kostum</th>
                        <th>Status</th>
                        <th>Harga</th>
                        <th>Status Pembayaran</th>
                        <th>Denda</th>
                        <th>Catatan Pinjam</th>
                        <th>Aksi</th>
                        </th>
                    </tr>
                </thead>
                <tbody style="background-color: #FFE6A9">
                <tr>
                <td>1</td>
                <td>Budi Santoso</td>
                <td>08123456789</td>
                <td>2024-11-10</td>
                <td>3 hari</td>
                <td>2024-11-13</td>
                <td>Pahlawan Nasional</td>
                <td>Sedang Dipinjam</td>
                <td>300.000</td>
                <td>Lunas</td>
                <td>-</td>
                <td>M / Laki-laki</td>
                <td>-</td>
                </tr>
                <tr>
                    <td>2</td>
                    <td>Siti Nurhaliza</td>
                    <td>08123467890</td>
                    <td>2024-11-12</td>
                    <td>2 hari</td>
                    <td>2024-11-14</td>
                    <td>Adat Bali</td>
                    <td>Sedang Dipinjam</td>
                    <td>200.000</td>
                    <td>Lunas</td>
                    <td>-</td>
                    <td>S / Perempuan</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>3</td>
                    <td>Ahmad Hidayat</td>
                    <td>08134567890</td>
                    <td>2024-11-08</td>
                    <td>5 hari</td>
                    <td>2024-11-13</td>
                    <td>Adat Jawa</td>
                    <td>Terlambat 2 hari</td>
                    <td>500.000</td>
                    <td>Lunas</td>
                    <td>100.000</td>
                    <td>L / Laki-laki</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>4</td>
                    <td>Rina Wulandari</td>
                    <td>08123456788</td>
                    <td>2024-11-15</td>
                    <td>1 hari</td>
                    <td>2024-11-16</td>
                    <td>Naruto</td>
                    <td>Sedang Dipinjam</td>
                    <td>150.000</td>
                    <td>DP</td>
                    <td>-</td>
                    <td>M / Perempuan</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>5</td>
                    <td>Andi Prasetyo</td>
                    <td>08123456890</td>
                    <td>2024-11-09</td>
                    <td>4 hari</td>
                    <td>2024-11-13</td>
                    <td>Iron Man</td>
                    <td>Terlambat 1 hari</td>
                    <td>600.000</td>
                    <td>Lunas</td>
                    <td>50.000</td>
                    <td>XL / Laki-laki</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>6</td>
                    <td>Rudi Hartono</td>
                    <td>08134567888</td>
                    <td>2024-11-11</td>
                    <td>2 hari</td>
                    <td>2024-11-13</td>
                    <td>Spider-Man</td>
                    <td>Sedang Dipinjam</td>
                    <td>250.000</td>
                    <td>DP</td>
                    <td>-</td>
                    <td>L / Laki-laki</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>7</td>
                    <td>Dewi Anggraeni</td>
                    <td>08123456787</td>
                    <td>2024-11-14</td>
                    <td>3 hari</td>
                    <td>2024-11-17</td>
                    <td>Adat Melayu</td>
                    <td>Sedang Dipinjam</td>
                    <td>350.000</td>
                    <td>DP</td>
                    <td>-</td>
                    <td>M / Perempuan</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>8</td>
                    <td>Joko Susanto</td>
                    <td>08123467889</td>
                    <td>2024-11-12</td>
                    <td>1 hari</td>
                    <td>2024-11-13</td>
                    <td>Adat Jawa</td>
                    <td>Terlambat 3 hari</td>
                    <td>200.000</td>
                    <td>Lunas</td>
                    <td> 150.000</td>
                    <td>S / Laki-laki</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>9</td>
                    <td>Lina Mariana</td>
                    <td>08134567877</td>
                    <td>2024-11-07</td>
                    <td>2 hari</td>
                    <td>2024-11-09</td>
                    <td>Sailor Moon</td>
                    <td>Sedang Dipinjam</td>
                    <td>300.000</td>
                    <td>Lunas</td>
                    <td>-</td>
                    <td>M / Perempuan</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>10</td>
                    <td>Putri Amelia</td>
                    <td>08123456786</td>
                    <td>2024-11-05</td>
                    <td>4 hari</td>
                    <td>2024-11-09</td>
                    <td>Inoko</td>
                    <td>Sedang Dipinjam</td>
                    <td>400.000</td>
                    <td>Lunas</td>
                    <td>-</td>
                    <td>M / Perempuan</td>
                    <td>-</td>
                </tr>
                    <!-- Tambahkan data lainnya -->
                </tbody>
            </table>
        </div>
    </div>

    <!-- Tabel Total Penghasilan -->
    <div class="table-container3">
        <div class="table-title">Total Penghasilan</div>
        <div class="scrollable">
            <table>
                <thead>
                    <tr style="background-color: #8967B3;">
                        <th>No</th>
                        <th>Bulan</th>
                        <th>Jumlah Penyewaan</th>
                        <th>Total Penghasilan</th>
                    </tr>
                </thead>
                <tbody style="background-color: #D4BEE4;">
                <tr>
                    <td>1</td>
                    <td>Januari</td>
                    <td>25 penyewaan</td>
                    <td>Rp 7.500.000</td>
                </tr>

                <tr>
                    <td>2</td>
                    <td>Februari</td>
                    <td>20 penyewaan</td>
                    <td>Rp 6.000.000</td>
                </tr>

                <tr>
                    <td>3</td>
                    <td>Maret</td>
                    <td>30 penyewaan</td>
                    <td>Rp 9.000.000</td>
                </tr>
                
                <tr>
                    <td>4</td>
                    <td>April</td>
                    <td>28 penyewaan</td>
                    <td>Rp 8.400.000</td>
                </tr>

                <tr>
                    <td>5</td>
                    <td>Mei</td>
                    <td>32 penyewaan</td>
                    <td>Rp 9.600.000</td>
                </tr>

                <tr>
                    <td>6</td>
                    <td>Juni</td>
                    <td>35 penyewaan</td>
                    <td>Rp 10.500.000</td>
                </tr>

                <tr>
                    <td>7</td>
                    <td>Juli</td>
                    <td>40 penyewaan</td>
                    <td>Rp 12.000.000</td>
                </tr>

                <tr>
                    <td>8</td>
                    <td>Agustus</td>
                    <td>38 penyewaan</td>
                    <td>Rp 11.400.000</td>
                </tr>

                <tr>
                    <td>9</td>
                    <td>September</td>
                    <td>33 penyewaan</td>
                    <td>Rp 9.900.000</td>
                </tr>

                <tr>
                    <td>10</td>
                    <td>Oktober</td>
                    <td>36 penyewaan</td>
                    <td>Rp 10.800.000</td>
                </tr>
                
                <tr>
                    <td>11</td>
                    <td>November</td>
                    <td>42 penyewaan</td>
                    <td>Rp 12.600.000</td>
                </tr>

                <tr>
                    <td>12</td>
                    <td>Desember</td>
                    <td>45 penyewaan</td>
                    <td>Rp 13.500.000</td>
                </tr>

                <tr>
                    <td colspan="3" style="text-align: center; font-weight: bold; background-color: #8967B3;">Total Penghasilan Per-2023</td>
                    <td style="font-weight : bold;">Rp. 121.200.000</td> <!-- Total dari semua total penghasilan bulanan -->
                </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Tabel Barang Tersedia -->
    <div class="table-container4">
        <div class="table-title">Barang Tersedia</div>
        <div class="scrollable">
            <table>
                <thead>
                <tr style="background-color: #608BC1;">
                    <th>No</th>
                    <th>Nama Kostum</th>
                    <th>Kategori Kostum</th>
                    <th>Ukuran</th>
                    <th>Jumlah Stok</th>
                    <th>Kondisi</th>
                    <th>Harga Sewa (per hari)</th>
                    <th>Status Ketersediaan</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody style="background-color: #CBDCEB">
                <tr>
                    <td>1</td>
                    <td>Hanbok Korea</td>
                    <td>Tradisional</td>
                    <td>L</td>
                    <td>5</td>
                    <td>Baik</td>
                    <td>Rp 150.000</td>
                    <td>Tersedia</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>2</td>
                    <td>Iron Man</td>
                    <td>Cosplay</td>
                    <td>M</td>
                    <td>3</td>
                    <td>Baik</td>
                    <td>Rp 250.000</td>
                    <td>Sedang Disewa</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>3</td>
                    <td>Kebaya Modern</td>
                    <td>Tradisional</td>
                    <td>S</td>
                    <td>4</td>
                    <td>Baik</td>
                    <td>Rp 100.000</td>
                    <td>Tersedia</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>4</td>
                    <td>Spider-Man</td>
                    <td>Cosplay</td>
                    <td>XL</td>
                    <td>2</td>
                    <td>Perlu Perbaikan</td>
                    <td>Rp 200.000</td>
                    <td>Tersedia</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>5</td>
                    <td>Cheongsam China</td>
                    <td>Tradisional</td>
                    <td>M</td>
                    <td>6</td>
                    <td>Baik</td>
                    <td>Rp 120.000</td>
                    <td>Sedang Disewa</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>6</td>
                    <td>Vampire Pesta</td>
                    <td>Pesta</td>
                    <td>L</td>
                    <td>8</td>
                    <td>Baik</td>
                    <td>Rp 180.000</td>
                    <td>Tersedia</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>7</td>
                    <td>Kimono Jepang</td>
                    <td>Tradisional</td>
                    <td>L</td>
                    <td>5</td>
                    <td>Baik</td>
                    <td>Rp 160.000</td>
                    <td>Tersedia</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>8</td>
                    <td>Stormtrooper</td>
                    <td>Cosplay</td>
                    <td>XL</td>
                    <td>3</td>
                    <td>Baik</td>
                    <td>Rp 300.000</td>
                    <td>Sedang Disewa</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>9</td>
                    <td>Dress Pesta Malam</td>
                    <td>Pesta</td>
                    <td>M</td>
                    <td>7</td>
                    <td>Baik</td>
                    <td>Rp 200.000</td>
                    <td>Tersedia</td>
                    <td>-</td>
                </tr>
                <tr>
                    <td>10</td>
                    <td>Pakaian Adat Bali</td>
                    <td>Tradisional</td>
                    <td>S</td>
                    <td>5</td>
                    <td>Baik</td>
                    <td>Rp 140.000</td>
                    <td>Sedang Disewa</td>
                    <td>-</td>
                </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>


</main>

