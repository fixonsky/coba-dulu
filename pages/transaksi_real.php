<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Order Table</title>
  <style>
    body {
      font-family: 'Arial', sans-serif;
      background-color: #f8f9fa;
      margin: 0;
      padding: 0;
    }

    .table-container {
      width: 95%;
      margin: 20px auto;
      background-color: white;
      border-radius: 10px;
      box-shadow: 0px 4px 6px rgba(0, 0, 0, 0.1);
      overflow: hidden;
    }

    table {
      width: 100%;
      border-collapse: collapse;
    }

    th, td {
      text-align: left;
      padding: 15px;
      border-bottom: 1px solid #e5e5e5;
    }

    th {
      background-color: #f0f0f0;
      color: #333;
      font-size: 14px;
      text-transform: uppercase;
    }

    td {
      font-size: 14px;
      color: #555;
    }

    .action-button {
      color: #007bff;
      background: none;
      border: none;
      cursor: pointer;
      font-size: 16px;
      padding: 5px;
    }

    .action-button i {
      font-size: 18px; /* Ukuran ikon */
    }

    .chip {
      padding: 5px 10px;
      border-radius: 20px;
      font-size: 12px;
      color: white;
      display: inline-block;
    }

    .chip.paid {
      background-color: #28a745; /* Hijau untuk Paid */
    }

    .chip.pending {
      background-color: #ffc107; /* Kuning untuk Pending */
    }

    .chip.failed {
      background-color: #dc3545; /* Merah untuk Failed */
    }
  </style>
</head>
<body>
  <div class="table-container">
    <table>
      <thead>
        <tr>
          <th>No</th>
          <th>Tanggal</th>
          <th>Nama Penyewa</th>
          <th>Kostum</th>
          <th>Jumlah</th>
          <th>Total</th>
          <th>Bukti</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td>1</td>
          <td>24/11/2024</td>
          <td>John Doe</td>
          <td>Iron Man</td>
          <td>2</td>
          <td>Rp 600,000</td>
          <td><a href="#">Lihat</a></td>
          <td>
            <button class="action-button" title="Detail">
              <i class="fas fa-info-circle"></i>
            </button>
          </td>
        </tr>
        <tr>
          <td>2</td>
          <td>23/11/2024</td>
          <td>Jane Smith</td>
          <td>Elsa</td>
          <td>1</td>
          <td>Rp 300,000</td>
          <td><a href="#">Lihat</a></td>
          <td>
            <button class="action-button" title="Detail">
              <i class="fas fa-info-circle"></i>
            </button>
          </td>
        </tr>
        <tr>
          <td>3</td>
          <td>22/11/2024</td>
          <td>Michael Johnson</td>
          <td>Superman</td>
          <td>3</td>
          <td>Rp 900,000</td>
          <td><a href="#">Lihat</a></td>
          <td>
            <button class="action-button" title="Detail">
              <i class="fas fa-info-circle"></i>
            </button>
          </td>
        </tr>
      </tbody>
    </table>
  </div>

  <!-- Font Awesome -->
  <script src="https://kit.fontawesome.com/a076d05399.js" crossorigin="anonymous"></script>
</body>
</html>
