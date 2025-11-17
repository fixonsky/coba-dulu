<html>
 <head>
  <title>
   Edit Profile
  </title>
  <link crossorigin="anonymous" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" rel="stylesheet"/>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css" rel="stylesheet"/>
  <style>
   body {
            font-family: Arial, sans-serif;
        }
        .sidebar {
            width: 250px;
            position: fixed;
            height: 100%;
            background-color: #343a40;
            color: white;
            padding-top: 20px;
        }
        .sidebar a {
            padding: 10px 15px;
            text-decoration: none;
            font-size: 18px;
            color: white;
            display: block;
        }
        .sidebar a:hover {
            background-color: #575d63;
        }
        .sidebar .active {
            background-color: #007bff;
        }
        .sidebar .logout {
            color: red;
        }
        .content {
            margin-left: 260px;
            padding: 20px;
        }
        .navbar {
            background-color: #f8f9fa;
            padding: 10px 20px;
        }
        .navbar a {
            color: #000;
            text-decoration: none;
            margin-right: 15px;
        }
        .navbar .profile-pic {
            border-radius: 50%;
            width: 40px;
            height: 40px;
        }
        .form-section {
            background-color: #fff;
            padding: 20px;
            border-radius: 5px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
        }
        .form-section h5 {
            margin-bottom: 50px;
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
  </style>
 </head>
 <body>
  <main>
   <div class="form-section mt-4">
    <h5>
     Lengkapi Informasi Toko Anda
    </h5>
    <div class="row" style="">
     <div class="col-md-4 text-center">
      <img alt="Placeholder Image" class="img-fluid mb-3" height="300" src="https://storage.googleapis.com/a1aa/image/Te2f7hdNQhoywESJ0QXKurFHGnaJKuk9VVxcu4aeVB0HzOknA.jpg" width="300"/>
      <button class="btn btn-primary">
       Pilih Logo
      </button>
     </div>
     <div class="col-md-8">
      <form>
       <div class="row">
        <div class="col-md-6 form-group">
         <label for="username">
          Username *
         </label>
         <div class="input-group">
          <span class="input-group-text">
           @
          </span>
          <input class="form-control" id="username" placeholder="Buat Username" type="text"/>
         </div>
         <small>
          https://ruangcosplay.com/username
         </small>
        </div>
        <div class="col-md-6 form-group">
         <label for="name">
          Nama *
         </label>
         <input class="form-control" id="name" placeholder="phoebe" type="text"/>
        </div>
        <div class="col-md-6 form-group">
         <label for="email">
          Email *
         </label>
         <input class="form-control" id="email" placeholder="leekesyaaaa@gmail.com" type="email"/>
        </div>
        <div class="col-md-6 form-group">
         <label for="whatsapp">
          Nomor WhatsApp
         </label>
         <input class="form-control" id="whatsapp" type="text"/>
        </div>
        <div class="col-md-6 form-group">
         <label for="instagram">
          Instagram *
         </label>
         <div class="input-group">
          <span class="input-group-text">
           @
          </span>
          <input class="form-control" id="instagram" placeholder="Username Instagram" type="text"/>
         </div>
        </div>
        <div class="col-md-6 form-group">
         <label for="cara-sewa">
          Cara Sewa *
         </label>
         <select class="form-control" id="cara-sewa">
          <option>
           DM Instagram
          </option>
         </select>
        </div>
        <div class="col-md-6 form-group">
         <label for="provinsi">
          Provinsi *
         </label>
         <select class="form-control" id="provinsi">
          <option>
           Pilih Provinsi
          </option>
         </select>
        </div>
        <div class="col-md-6 form-group">
         <label for="kota">
          Kota *
         </label>
         <select class="form-control" id="kota">
          <option>
           Pilih Kota
          </option>
         </select>
        </div>
        <div class="col-md-6 form-group">
         <label for="sewa-weekday">
          Sewa Weekday (Senin-Jumat)
         </label>
         <select class="form-control" id="sewa-weekday">
          <option>
           Menerima sewa weekday?
          </option>
         </select>
        </div>
        <div class="col-md-6 form-group">
         <label for="sewa-luar-pulau">
          Sewa Luar Pulau
         </label>
         <select class="form-control" id="sewa-luar-pulau">
          <option>
           Menerima sewa ke luar pulau?
          </option>
         </select>
        </div>
        <div class="col-md-12 form-group">
         <label for="bio">
          Bio
         </label>
         <textarea class="form-control" id="bio" rows="5"></textarea>
        </div>
       </div>
      </form>
     </div>
    </div>
   </div>
  </div>
 </body>
</html>
