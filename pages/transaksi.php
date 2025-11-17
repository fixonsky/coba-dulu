<style>
  .table {
    width: 100%;
    margin-bottom: 1rem;
    color: #212529;
    border: 1px solid #dee2e6;
    text-align: left;
  }

  .table th,
  .table td {
    padding: 0.75rem;
    vertical-align: top;
    border-top: 1px solid #dee2e6;
  }

  .table tbody tr:hover {
    background-color: #f8f9fa;
  }

  .foto-thumbnail {
    width: 50px;
    height: 50px;
    object-fit: cover;
    border-radius: 8px;
    border: 1px solid #ddd;
  }

  .btn-sm {
    font-size: 0.875rem;
    padding: 0.25rem 0.5rem;
  }

  .badge {
    padding: 0.4em 0.7em;
    font-size: 0.9rem;
    border-radius: 0.25rem;
  }

  .badge.bg-success {
    background-color: #28a745;
    color: #fff;
  }
</style>


<div class="container mt-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <button class="btn btn-success me-2" data-target="form_katalog.php">
      Tambah Kostum
    </button>
    <button class="btn btn-outline-primary">
      Set Bundle
    </button>
    <div>
      <select class="form-select d-inline-block w-auto me-2">
        <option>Tanggal Dibuat</option>
      </select>
      <input type="text" class="form-control d-inline-block w-auto" placeholder="Cari Kostum" />
    </div>
  </div>

  <table class="table table-bordered">
    <thead>
      <tr>
        <th>#</th>
        <th>Foto</th>
        <th>Kostum</th>
        <th>Harga</th>
        <th>Status</th>
        <th>Aksi</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td>1</td>
        <td>
          <img src="https://example.com/kostum1.jpg" alt="Kostum 1" class="foto-thumbnail" />
        </td>
        <td>
          <strong>Draft - kostum adat dayak</strong>
          <br />
          <small>
            <i class="fas fa-map-marker-alt"></i> Padang, Sumatera Barat
            <br />
            <i class="fas fa-tags"></i> No Brand (Taobao)
            <br />
            <i class="fas fa-folder"></i> Attack on Titan
            <br />
            <i class="fas fa-user"></i> Leona Arlet
            <br />
            <i class="fas fa-ruler-combined"></i> M - XL | <i class="fas fa-venus"></i> Wanita
          </small>
        </td>
        <td>Rp 300.000 / 3 hari</td>
        <td>
          <span class="badge bg-success">Ready</span>
        </td>
        <td>
          <button class="btn btn-primary btn-sm">Edit</button>
          <button class="btn btn-danger btn-sm">Hapus</button>
        </td>
      </tr>
      <tr>
        <td>2</td>
        <td>
          <img src="https://example.com/kostum2.jpg" alt="Kostum 2" class="foto-thumbnail" />
        </td>
        <td>
          <strong>Draft - kostum baymax</strong>
          <br />
          <small>
            <i class="fas fa-map-marker-alt"></i> Manado, Sulawesi Utara
            <br />
            <i class="fas fa-tags"></i> No Brand (Taobao)
            <br />
            <i class="fas fa-folder"></i> Blue Lock
            <br />
            <i class="fas fa-user"></i> Mikage Reo
            <br />
            <i class="fas fa-ruler-combined"></i> S - L | <i class="fas fa-mars"></i> Pria
          </small>
        </td>
        <td>Rp 300.000 / 3 hari</td>
        <td>
          <span class="badge bg-success">Ready</span>
        </td>
        <td>
          <button class="btn btn-primary btn-sm">Edit</button>
          <button class="btn btn-danger btn-sm">Hapus</button>
        </td>
      </tr>
    </tbody>
  </table>
</div>
