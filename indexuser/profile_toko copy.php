<?php
// Tambahkan di awal file untuk memastikan error ditampilkan
session_name('penyewa_session');
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Pastikan koneksi database sudah ada
require_once 'koneksi.php'; // Sesuaikan dengan file config Anda

// Ambil username dari parameter URL
$username_toko = isset($_GET['username']) ? $_GET['username'] : '';

if (empty($username_toko)) {
    die("Username toko tidak valid");
}

// Query untuk mendapatkan data toko
$query_toko = "SELECT * FROM data_toko WHERE username = ?";
$stmt_toko = $conn->prepare($query_toko);
if (!$stmt_toko) {
    die("Error prepare statement toko: " . $conn->error);
}
$stmt_toko->bind_param("s", $username_toko);
$stmt_toko->execute();
$result_toko = $stmt_toko->get_result();
$toko = $result_toko->fetch_assoc();

if (!$toko) {
    die("Toko tidak ditemukan");
}

// PAGINATION SETUP
$items_per_page = 12; // Jumlah item per halaman
$current_page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1; // Halaman saat ini

// Query untuk mendapatkan total produk toko (hanya yang published)
$query_total = "SELECT COUNT(*) as total FROM form_katalog 
                WHERE id_user = (SELECT id_user FROM data_toko WHERE username = ?)
                AND status = 'published'";
$stmt_total = $conn->prepare($query_total);
if (!$stmt_total) {
    die("Error prepare statement total: " . $conn->error);
}
$stmt_total->bind_param("s", $username_toko);
$stmt_total->execute();
$result_total = $stmt_total->get_result();
$total_data = $result_total->fetch_assoc()['total'];
$total_pages = ceil($total_data / $items_per_page); // Total halaman

// Adjust current page if it exceeds total pages
if ($current_page > $total_pages && $total_pages > 0) {
    $current_page = $total_pages;
}

$offset = ($current_page - 1) * $items_per_page; // Offset untuk query

// Query untuk mendapatkan produk toko ini dengan pagination (hanya yang published)
$query_produk = "SELECT f.*, p.published_at 
                 FROM form_katalog f
                 JOIN published_kostum p ON f.id = p.id_kostum  
                 WHERE f.id_user = (SELECT id_user FROM data_toko WHERE username = ?) 
                 AND f.status = 'published'
                 ORDER BY p.published_at DESC
                 LIMIT ? OFFSET ?";
$stmt_produk = $conn->prepare($query_produk);
if (!$stmt_produk) {
    die("Error prepare statement produk: " . $conn->error);
}
$stmt_produk->bind_param("sii", $username_toko, $items_per_page, $offset);
$stmt_produk->execute();
$produk_toko = $stmt_produk->get_result();

function getCartCount() {
    // Implementasi fungsi ini
    return isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0;
}

function getCartItems() {
    // Implementasi fungsi ini
    return $_SESSION['cart'] ?? [];
}

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <title>Profile toko</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Semua link CSS sama dengan index.php -->
    <!--===============================================================================================-->    
    <link rel="icon" type="image/png" href="images/icons/favicon.png"/>
    <!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/bootstrap/css/bootstrap.min.css">
    <!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="fonts/font-awesome-4.7.0/css/font-awesome.min.css">
    <!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="fonts/iconic/css/material-design-iconic-font.min.css">
    <!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="fonts/linearicons-v1.0.0/icon-font.min.css">
    <!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/animate/animate.css">
    <!--===============================================================================================-->    
    <link rel="stylesheet" type="text/css" href="vendor/css-hamburgers/hamburgers.min.css">
    <!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/animsition/css/animsition.min.css">
    <!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/select2/select2.min.css">
    <!--===============================================================================================-->    
    <link rel="stylesheet" type="text/css" href="vendor/daterangepicker/daterangepicker.css">
    <!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/slick/slick.css">
    <!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/MagnificPopup/magnific-popup.css">
    <!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/perfect-scrollbar/perfect-scrollbar.css">
    <!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="css/util.css">
    <link rel="stylesheet" type="text/css" href="css/main.css">
    <!--===============================================================================================-->
    <style>
      /* Tambahan style untuk halaman profil toko */
      .shop-profile {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 15px rgba(0,0,0,0.05);
            padding: 30px;
            margin-bottom: 30px;
        }
        
        .shop-header {
            display: flex;
            align-items: center;
            margin-bottom: 25px;
            position : relative;
        }
    
        .shop-header-right {
            position : absolute;
            text-align: center;
            padding-left: 960px;
            padding-top : 20px;
        }

        @media (max-width: 768px) {
            .shop-header {
                flex-direction: column;
                align-items: center;
            }
            
            .shop-header-right {
                position: static;
                margin-top: 20px;
            }
            
            .shop-info {
                margin-right: 0;
                text-align: center;
            }
        }

        .shop-toko-photo {
            width: 150px;
            height: 150px;
            object-fit: cover;
            border-radius: 8px;
            border: 3px solid #f3f3f3;
        }

        .shop-toko-label {
            font-size: 14px;
            color: #666;
            margin-top: 5px;
            font-weight: 500;
        }

        .shop-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 20px;
            border: 3px solid #f3f3f3;
        }
        
        .shop-info {
            flex: 1;
            margin-right : 170px; 
        }
        
        .shop-name {
            font-size: 24px;
            font-weight: 600;
            margin-bottom: 5px;
            color: #333;
        }
        
        .shop-location {
            display: flex;
            align-items: center;
            color: #666;
            margin-bottom: 10px;
            font-size: 14px;
        }
        
        .shop-stats {
            display: flex;
            gap: 20px;
        }
        
        .stat-item {
            text-align: center;
        }
        
        .stat-value {
            font-weight: 600;
            font-size: 18px;
            color: #333;
        }
        
        .stat-label {
            font-size: 12px;
            color: #888;
        }
        
        .shop-description {
            margin: 20px 0;
            line-height: 1.6;
            color: #555;
        }
        
        .shop-contact {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 6px;
            margin-top: 20px;
        }
        
        .contact-btn {
            display: inline-block;
            background: #6c7ae0;
            color: white;
            padding: 10px 20px;
            border-radius: 4px;
            text-decoration: none;
            font-weight: 500;
            margin-top: 10px;
            transition: all 0.3s;
        }
        
        .contact-btn:hover {
            background: #5a67c9;
        }
        
        .products-header {
            font-size: 20px;
            font-weight: 500;
            margin: 30px 0 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom : 50px;
        }
        
        .product-card {
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
            transition: transform 0.3s;
            display: block; /* Tambahkan ini untuk memastikan anchor tag berperilaku seperti block */
            text-decoration: none; /* Hilangkan underline dari link */
            color: inherit; /* Warisi warna teks dari parent */
        }

        .product-card:hover {
            transform: translateY(-5px);
            text-decoration: none; /* Pastikan tidak ada underline saat hover */
        }
        
        .product-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
        }
        
        .product-info {
            padding: 15px;
        }
        
        .product-title {
            font-weight: 600;
            margin-bottom: 8px;
            color: #333;
        }
        
        .product-price {
            color: #6c7ae0;
            font-weight: 600;
            margin-bottom: 8px;
        }
        
        .product-details {
            font-size: 13px;
            color: #666;
            margin-bottom: 5px;
        }
        
        .product-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            margin-top: 10px;
        }
        
        .tag {
            background: #f3f3f3;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 12px;
            color: #555;
        }

                /* Pagination Styles */
        .flex-c-m {
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .flex-w {
            flex-wrap: wrap;
        }

        .p-b-45 {
            padding-bottom: 45px;
        }

        .stext-101 {
            font-size: 10px;
            line-height: 1.5;
            font-weight: 400;
        }

        .cl5 {
            color: #333;
        }

        .size-103 {
            min-width: 40px;
            height: 40px;
        }

        .bor1 {
            border: 1px solid #e6e6e6;
        }

        .hov-btn1:hover {
            background-color: #717fe0 !important;
            color: white !important;
        }

        .p-lr-15 {
            padding-left: 15px;
            padding-right: 15px;
        }

        .trans-04 {
            transition: all 0.4s;
        }

        .bg2 {
            background-color: white;
        }

        .bg1 {
            background-color: #717fe0;
            color: white !important;
        }

        .active-pagination {
            background-color: #717fe0 !important;
            color: white !important;
        }

        .m-r-5 {
            margin-right: 5px;
        }

        .m-l-5 {
            margin-left: 5px;
        }

        .product-meta {
            font-size: 12px;
            color: #888;
            margin-bottom: 8px;
        }

        .product-date {
            display: block;
            font-style: italic;
        }

    .contact-buttons {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 10px;
    }

    .contact-btn {
        display: inline-flex;
        align-items: center;
        background: #6c7ae0;
        color: white;
        padding: 10px 20px;
        border-radius: 4px;
        text-decoration: none;
        font-weight: 500;
        transition: all 0.3s;
        border: none;
        cursor: pointer;
    }

    .contact-btn:hover {
        background: #5a67c9;
        text-decoration: none;
        color: white;
        transform: translateY(-2px);
    }

    .contact-btn-instagram {
        background: #E4405F;
    }

    .contact-btn-instagram:hover {
        background: #D32D4F;
    }

    .contact-btn i {
        margin-right: 8px;
        font-size: 16px;
    }
        
    </style>
</head>
<body class="animsition">
    
    <!-- Header - Sama persis dengan index.php -->
    <header class="header-v4">
        <!-- Header desktop -->
        <div class="container-menu-desktop">
            <div class="wrap-menu-desktop how-shadow1">
                <nav class="limiter-menu-desktop container">
                    
                    <!-- Logo desktop -->        
                    <a href="#" class="logo">
                        <img src="images/icons/logo-01.png" alt="IMG-LOGO">
                    </a>

                    <!-- Menu desktop -->
                    <div class="menu-desktop">
                        <ul class="main-menu">
                            <li>
                                <a href="index.php">Home</a>   

                            <li>
                                <a href="transaksi.php">Transaksi</a>
                            </li>

                            <li>
                                <a href="shopping-cart.php">Keranjang</a>
                            </li>
                        </ul>
                    </div>    

                    <!-- Icon header -->
                    <div class="wrap-icon-header flex-w flex-r-m">
                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 js-show-modal-search">
                            <i class="zmdi zmdi-search"></i>
                        </div>

                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 icon-header-noti js-show-cart" data-notify="<?php echo getCartCount(); ?>">
                            <i class="zmdi zmdi-shopping-cart"></i>
                        </div>

                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11" style="position: relative;">
                            <a href="#" class="icon-header-noti js-show-profile-dropdown">
                                <i class="zmdi zmdi-account" style="font-size: 22px;"></i>
                            </a>
                            
                            <!-- Dropdown Profile -->
                            <div class="profile-dropdown dis-none" 
                                style="display: none; position: absolute; right: 0; top: 100%; min-width: 160px; background: white; border: 1px solid #e6e6e6; box-shadow: 0 2px 10px rgba(0,0,0,0.1); z-index: 1000; margin-top: 5px; padding: 15px 20px 8px 20px;">
                                <div class="p-b-8">
                                    <a href="profile.php" class="flex-c-m stext-101 cl6 hov-cl1 trans-04 p-tb-4">
                                        <i class="zmdi zmdi-account m-r-8"></i> Kelola Profil
                                    </a>
                                </div>
                                <div class="p-t-8 p-b-8 bor12">
                                    <a href="logout.php" class="flex-c-m stext-101 cl6 hov-cl1 trans-04 p-tb-4">
                                        <i class="zmdi zmdi-power m-r-8"></i> Logout
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </nav>
            </div>    
        </div>

        <!-- Header Mobile - Sama persis dengan index.php -->
        <div class="wrap-header-mobile">
            <!-- Logo moblie -->        
            <div class="logo-mobile">
                <a href="index.html"><img src="images/icons/logo-01.png" alt="IMG-LOGO"></a>
            </div>

            <!-- Icon header -->
            <div class="wrap-icon-header flex-w flex-r-m m-r-15">
                <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 js-show-modal-search">
                    <i class="zmdi zmdi-search"></i>
                </div>

                <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti js-show-cart" data-notify="2">
                    <i class="zmdi zmdi-shopping-cart"></i>
                </div>

                <a href="#" class="dis-block icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti" data-notify="0">
                    <i class="zmdi zmdi-favorite-outline"></i>
                </a>
            </div>

            <!-- Button show menu -->
            <div class="btn-show-menu-mobile hamburger hamburger--squeeze">
                <span class="hamburger-box">
                    <span class="hamburger-inner"></span>
                </span>
            </div>
        </div>

        <!-- Menu Mobile - Sama persis dengan index.php -->
        <div class="menu-mobile">
            <ul class="topbar-mobile">
                <li>
                    <div class="left-top-bar">
                        Free shipping for standard order over $100
                    </div>
                </li>

                <li>
                    <div class="right-top-bar flex-w h-full">
                        <a href="#" class="flex-c-m p-lr-10 trans-04">
                            Help & FAQs
                        </a>

                        <a href="#" class="flex-c-m p-lr-10 trans-04">
                            My Account
                        </a>

                        <a href="#" class="flex-c-m p-lr-10 trans-04">
                            EN
                        </a>

                        <a href="#" class="flex-c-m p-lr-10 trans-04">
                            USD
                        </a>
                    </div>
                </li>
            </ul>

            <ul class="main-menu-m">
                <li>
                    <a href="index.html">Home</a>
                    <ul class="sub-menu-m">
                        <li><a href="index.html">Homepage 1</a></li>
                        <li><a href="home-02.html">Homepage 2</a></li>
                        <li><a href="home-03.html">Homepage 3</a></li>
                    </ul>
                    <span class="arrow-main-menu-m">
                        <i class="fa fa-angle-right" aria-hidden="true"></i>
                    </span>
                </li>

                <li>
                    <a href="product.html">Shop</a>
                </li>

                <li>
                    <a href="shoping-cart.php" class="label1 rs1" data-label1="hot">Features</a>
                </li>

                <li>
                    <a href="blog.html">Blog</a>
                </li>

                <li>
                    <a href="about.html">About</a>
                </li>

                <li>
                    <a href="contact.html">Contact</a>
                </li>
            </ul>
        </div>

        <!-- Modal Search -->
        <div class="modal-search-header flex-c-m trans-04 js-hide-modal-search">
            <div class="container-search-header">
                <button class="flex-c-m btn-hide-modal-search trans-04 js-hide-modal-search">
                    <img src="images/icons/icon-close2.png" alt="CLOSE">
                </button>

                <form class="wrap-search-header flex-w p-l-15">
                    <button class="flex-c-m trans-04">
                        <i class="zmdi zmdi-search"></i>
                    </button>
                    <input class="plh3" type="text" name="search" placeholder="Search...">
                </form>
            </div>
        </div>
    </header>

    <!-- Cart - Sama persis dengan index.php -->
    <div class="wrap-header-cart js-panel-cart">
        <div class="s-full js-hide-cart"></div>

        <div class="header-cart flex-col-l p-l-65 p-r-25">
            <div class="header-cart-title flex-w flex-sb-m p-b-8">
                <span class="mtext-103 cl2">
                    Your Cart (<?php echo getCartCount(); ?>)
                </span>
                <div class="fs-35 lh-10 cl2 p-lr-5 pointer hov-cl1 trans-04 js-hide-cart">
                    <i class="zmdi zmdi-close"></i>
                </div>
            </div>
            
            <div class="header-cart-content flex-w js-pscroll">
                <?php if (empty(getCartItems())): ?>
                    <p class="stext-107 cl6 p-t-15">Your cart is empty</p>
                <?php else: ?>
                    <ul class="header-cart-wrapitem w-full">
                        <?php 
                        $total = 0;
                        foreach (getCartItems() as $productId => $quantity): 
                            // Get product details from database
                            $query = "SELECT id, judul_post, harga_sewa, SUBSTRING_INDEX(foto_kostum, ',', 1) AS foto_kostum 
                                    FROM form_katalog WHERE id = ?";
                            $stmt = $conn->prepare($query);
                            $stmt->bind_param("i", $productId);
                            $stmt->execute();
                            $result = $stmt->get_result();
                            $product = $result->fetch_assoc();
                            
                            if ($product) {
                                $subtotal = $product['harga_sewa'] * $quantity;
                                $total += $subtotal;
                        ?>
                        <li class="header-cart-item flex-w flex-t m-b-12">
                            <div class="header-cart-item-img">
                                <img src="../bibong/foto_kostum/<?php echo htmlspecialchars($product['foto_kostum']); ?>" 
                                    onerror="this.onerror=null; this.src='images/default-product.jpg';" 
                                    alt="IMG">
                            </div>

                            <div class="header-cart-item-txt p-t-8">
                                <a href="product-detail.php?id=<?php echo $product['id']; ?>" class="header-cart-item-name m-b-18 hov-cl1 trans-04">
                                    <?php echo htmlspecialchars($product['judul_post']); ?>
                                </a>

                                <span class="header-cart-item-info">
                                    <?php echo $quantity; ?> x Rp <?php echo number_format($product['harga_sewa'], 0, ',', '.'); ?>
                                </span>
                                <a href="?action=remove&id=<?php echo $product['id']; ?>" class="header-cart-item-remove cl1">
                                    Remove
                                </a>
                            </div>
                        </li>
                        <?php } endforeach; ?>
                    </ul>
                    
                    <div class="w-full">
                        <div class="header-cart-total w-full p-tb-40">
                            Total: Rp <?php echo number_format($total, 0, ',', '.'); ?>
                        </div>

                        <div class="header-cart-buttons flex-w w-full">
                            <a href="shoping-cart.php" class="flex-c-m stext-101 cl0 size-107 bg3 bor2 hov-btn3 p-lr-15 trans-04 m-r-8 m-b-10">
                                View Cart
                            </a>
                            <a href="checkout.php" class="flex-c-m stext-101 cl0 size-107 bg3 bor2 hov-btn3 p-lr-15 trans-04 m-b-10">
                                Check Out
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Bagian Konten Utama Profil Toko -->
    <div class="container mt-4 mb-5">
        <div class="row">
            <div class="col-lg-12">
               <!-- Profil Toko -->
                <div class="shop-profile">
                    <div class="shop-header">
                        <img src="<?php 
                        // Periksa apakah foto profil ada
                        $profilePhotoPath = !empty($toko['profile_photo']) ? $toko['profile_photo'] : '../bibong/images/default-shop.jpg';
                        
                        // Jika path foto tidak mengandung folder, tambahkan folder foto_profil
                        if (!empty($toko['profile_photo'])) {
                            if (strpos($toko['profile_photo'], 'foto_profil/') === false && 
                                strpos($toko['profile_photo'], 'bibong/') === false) {
                                $profilePhotoPath = '../bibong/foto_profil/' . $toko['profile_photo'];
                            } elseif (strpos($toko['profile_photo'], 'foto_profil/') !== false) {
                                $profilePhotoPath = '../bibong/' . $toko['profile_photo'];
                            }
                        }
                        
                        echo htmlspecialchars($profilePhotoPath); 
                        ?>" 
                        alt="Avatar Toko" class="shop-avatar"
                        onerror="this.onerror=null; this.src='../bibong/images/default-shop.jpg';">
                            <div class="shop-info">
                                <h1 class="shop-name">
                                    <?php echo htmlspecialchars($toko['name']); ?>
                                    <span style="font-size: 18px; color: #666;">(@<?php echo htmlspecialchars($toko['username']); ?>)</span>
                                </h1>
                                <div class="shop-location">
                                    <i class="zmdi zmdi-pin"></i> 
                                    <?php echo !empty($toko['alamat']) ? htmlspecialchars($toko['alamat']) : 'Alamat belum diisi'; ?>
                                </div>
                                <div class="shop-stats">
                                    <div class="stat-item">
                                        <div class="stat-value"><?php echo $total_data; ?></div>
                                        <div class="stat-label">Kostum</div>
                                    </div>
                                </div>
                            </div>

                            <!-- Tambahkan bagian ini untuk foto toko -->
                            <div class="shop-header-right">
                                <div class="shop-toko-label">Foto Toko</div>
                                <?php
                                // Handle foto toko
                                $fotoTokoPath = !empty($toko['foto_toko']) ? $toko['foto_toko'] : '../bibong/images/default-store.jpg';
                                
                                if (!empty($toko['foto_toko'])) {
                                    if (strpos($toko['foto_toko'], 'foto_profil/') === false && 
                                        strpos($toko['foto_toko'], 'bibong/') === false) {
                                        $fotoTokoPath = '../bibong/foto_profil/' . $toko['foto_toko'];
                                    } elseif (strpos($toko['foto_toko'], 'foto_profil/') !== false) {
                                        $fotoTokoPath = '../bibong/' . $toko['foto_toko'];
                                    }
                                }
                                ?>
                                <img src="<?php echo htmlspecialchars($fotoTokoPath); ?>" 
                                    alt="Foto Toko" class="shop-toko-photo"
                                    onerror="this.onerror=null; this.src='../bibong/images/default-store.jpg';">
                            </div>
                        </div>
                    
                    <div class="shop-description">
                        <p><?php echo !empty($toko['deskripsi']) ? nl2br(htmlspecialchars($toko['deskripsi'])) : 'Deskripsi toko belum diisi'; ?></p>
                    </div>
                    
                    <div class="shop-contact">
                        <h4>Hubungi Kami:</h4>
                        <?php if (!empty($toko['medsos_instagram']) || !empty($toko['medsos_facebook'])): ?>
                            <p>
                                <?php if (!empty($toko['medsos_instagram'])): ?>
                                    Instagram: <?php echo htmlspecialchars($toko['medsos_instagram']); ?><br>
                                <?php endif; ?>
                                <?php if (!empty($toko['medsos_facebook'])): ?>
                                    Facebook: <?php echo htmlspecialchars($toko['medsos_facebook']); ?>
                                <?php endif; ?>
                            </p>
                        <?php endif; ?>
                        
                        <div class="contact-buttons">
                            <!-- WhatsApp -->
                            <?php if (!empty($toko['medsos_whatsapp'])): ?>
                                <?php
                                // Format nomor WhatsApp untuk link
                                $whatsapp_number = preg_replace('/[^0-9]/', '', $toko['medsos_whatsapp']);
                                // Jika diawali dengan 0, ganti dengan 62
                                if (substr($whatsapp_number, 0, 1) === '0') {
                                    $whatsapp_number = '62' . substr($whatsapp_number, 1);
                                }
                                ?>
                                <a href="https://wa.me/<?php echo htmlspecialchars($whatsapp_number); ?>" class="contact-btn" target="_blank">
                                    <i class="zmdi zmdi-whatsapp"></i> WhatsApp
                                </a>
                            <?php endif; ?>
                            
                            <!-- Instagram -->
                            <?php if (!empty($toko['medsos_instagram'])): ?>
                                <a href="<?php echo htmlspecialchars($toko['medsos_instagram']); ?>" class="contact-btn contact-btn-instagram" target="_blank">
                                    <i class="zmdi zmdi-instagram"></i> Instagram
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Daftar Produk -->
                <h2 class="products-header">
                    Kostum Tersedia (<?php echo $total_data; ?>) 
                    <?php if ($total_data > 0): ?>
                        - Menampilkan <?php 
                            $start_item = ($current_page - 1) * $items_per_page + 1;
                            $end_item = min($current_page * $items_per_page, $total_data);
                            echo $start_item.'-'.$end_item; 
                        ?> dari <?php echo $total_data; ?>
                    <?php endif; ?>
                </h2>

                <div class="product-grid">
                    <?php if ($produk_toko->num_rows > 0): ?>
                        <?php while ($produk = $produk_toko->fetch_assoc()): 
                            $foto_utama = !empty($produk['foto_kostum']) ? 
                                '../bibong/foto_kostum/' . explode(',', $produk['foto_kostum'])[0] : 
                                'images/default-product.jpg';
                        ?>
                            <a href="product-detail.php?id=<?php echo $produk['id']; ?>" class="product-card">
                                <img src="<?php echo $foto_utama; ?>" 
                                    alt="<?php echo htmlspecialchars($produk['judul_post']); ?>" class="product-image"
                                    onerror="this.onerror=null; this.src='images/default-product.jpg';">
                                <div class="product-info">
                                    <h3 class="product-title"><?php echo htmlspecialchars($produk['judul_post']); ?></h3>
                                    <div class="product-meta">
                                        <span class="product-date">Dipublikasikan: <?php echo date('d M Y', strtotime($produk['published_at'])); ?></span>
                                    </div>
                                    <div class="product-price">
                                        Rp <?php echo number_format($produk['harga_sewa'], 0, ',', '.'); ?> / <?php echo $produk['jumlah_hari']; ?> hari
                                    </div>
                                    <div class="product-details">Ukuran: <?php echo htmlspecialchars($produk['ukuran']); ?></div>
                                    <?php if (!empty($produk['series'])): ?>
                                        <div class="product-details">Series: <?php echo htmlspecialchars($produk['series']); ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($produk['karakter'])): ?>
                                        <div class="product-tags">
                                            <span class="tag"><?php echo htmlspecialchars($produk['karakter']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </a>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p class="stext-107 cl6">Toko ini belum memiliki produk yang dipublikasikan</p>
                    <?php endif; ?>
                </div>
                
                <!-- Pagination Controls -->
                <?php if ($total_pages > 1): ?>
                <div class="flex-c-m flex-w p-b-45">
                    <?php if ($current_page > 1): ?>
                        <a href="profile_toko.php?username=<?php echo $username_toko; ?>&page=<?php echo $current_page - 1; ?>" 
                        class="flex-c-m stext-101 cl5 size-103 bg2 bor1 hov-btn1 p-lr-15 trans-04">
                            Previous
                        </a>
                    <?php endif; ?>
                    
                    <?php 
                    // Show page numbers
                    $start_page = max(1, $current_page - 2);
                    $end_page = min($total_pages, $current_page + 2);
                    
                    if ($start_page > 1) {
                        echo '<a href="profile_toko.php?username='.$username_toko.'&page=1" class="flex-c-m stext-101 cl5 size-103 bg2 bor1 hov-btn1 p-lr-15 trans-04">1</a>';
                        if ($start_page > 2) {
                            echo '<span class="flex-c-m stext-101 cl5 size-103 p-lr-15">...</span>';
                        }
                    }
                    
                    for ($i = $start_page; $i <= $end_page; $i++) {
                        if ($i == $current_page) {
                            echo '<a href="profile_toko.php?username='.$username_toko.'&page='.$i.'" class="flex-c-m stext-101 cl5 size-103 bg1 bor1 hov-btn1 p-lr-15 trans-04 active-pagination">'.$i.'</a>';
                        } else {
                            echo '<a href="profile_toko.php?username='.$username_toko.'&page='.$i.'" class="flex-c-m stext-101 cl5 size-103 bg2 bor1 hov-btn1 p-lr-15 trans-04">'.$i.'</a>';
                        }
                    }
                    
                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) {
                            echo '<span class="flex-c-m stext-101 cl5 size-103 p-lr-15">...</span>';
                        }
                        echo '<a href="profile_toko.php?username='.$username_toko.'&page='.$total_pages.'" class="flex-c-m stext-101 cl5 size-103 bg2 bor1 hov-btn1 p-lr-15 trans-04">'.$total_pages.'</a>';
                    }
                    ?>
                    
                    <?php if ($current_page < $total_pages): ?>
                        <a href="profile_toko.php?username=<?php echo $username_toko; ?>&page=<?php echo $current_page + 1; ?>" 
                        class="flex-c-m stext-101 cl5 size-103 bg2 bor1 hov-btn1 p-lr-15 trans-04">
                            Next
                        </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

     <!-- Footer - Sama persis dengan index.php -->
     <footer class="bg3 p-t-75 p-b-32">
        <div class="container">
            <div class="row">
                <div class="col-sm-6 col-lg-3 p-b-50">
                    <h4 class="stext-301 cl0 p-b-30">
                        Categories
                    </h4>

                    <ul>
                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Women
                            </a>
                        </li>

                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Men
                            </a>
                        </li>

                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Shoes
                            </a>
                        </li>

                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Watches
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="col-sm-6 col-lg-3 p-b-50">
                    <h4 class="stext-301 cl0 p-b-30">
                        Help
                    </h4>

                    <ul>
                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Track Order
                            </a>
                        </li>

                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Returns 
                            </a>
                        </li>

                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Shipping
                            </a>
                        </li>

                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                FAQs
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="col-sm-6 col-lg-3 p-b-50">
                    <h4 class="stext-301 cl0 p-b-30">
                        GET IN TOUCH
                    </h4>

                    <p class="stext-107 cl7 size-201">
                        Any questions? Let us know in store at 8th floor, 379 Hudson St, New York, NY 10018 or call us on (+1) 96 716 6879
                    </p>

                    <div class="p-t-27">
                        <a href="#" class="fs-18 cl7 hov-cl1 trans-04 m-r-16">
                            <i class="fa fa-facebook"></i>
                        </a>

                        <a href="#" class="fs-18 cl7 hov-cl1 trans-04 m-r-16">
                            <i class="fa fa-instagram"></i>
                        </a>

                        <a href="#" class="fs-18 cl7 hov-cl1 trans-04 m-r-16">
                            <i class="fa fa-pinterest-p"></i>
                        </a>
                    </div>
                </div>

                <div class="col-sm-6 col-lg-3 p-b-50">
                    <h4 class="stext-301 cl0 p-b-30">
                        Newsletter
                    </h4>

                    <form>
                        <div class="wrap-input1 w-full p-b-4">
                            <input class="input1 bg-none plh1 stext-107 cl7" type="text" name="email" placeholder="email@example.com">
                            <div class="focus-input1 trans-04"></div>
                        </div>

                        <div class="p-t-18">
                            <button class="flex-c-m stext-101 cl0 size-103 bg1 bor1 hov-btn2 p-lr-15 trans-04">
                                Subscribe
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="p-t-40">
                <div class="flex-c-m flex-w p-b-18">
                    <a href="#" class="m-all-1">
                        <img src="images/icons/icon-pay-01.png" alt="ICON-PAY">
                    </a>

                    <a href="#" class="m-all-1">
                        <img src="images/icons/icon-pay-02.png" alt="ICON-PAY">
                    </a>

                    <a href="#" class="m-all-1">
                        <img src="images/icons/icon-pay-03.png" alt="ICON-PAY">
                    </a>

                    <a href="#" class="m-all-1">
                        <img src="images/icons/icon-pay-04.png" alt="ICON-PAY">
                    </a>

                    <a href="#" class="m-all-1">
                        <img src="images/icons/icon-pay-05.png" alt="ICON-PAY">
                    </a>
                </div>

                <p class="stext-107 cl6 txt-center">
                    <!-- Link back to Colorlib can't be removed. Template is licensed under CC BY 3.0. -->
Copyright &copy;<script>document.write(new Date().getFullYear());</script> All rights reserved |Made with <i class="fa fa-heart-o" aria-hidden="true"></i> by <a href="https://colorlib.com" target="_blank">Colorlib</a> &amp; distributed by <a href="https://themewagon.com" target="_blank">ThemeWagon</a>
<!-- Link back to Colorlib can't be removed. Template is licensed under CC BY 3.0. -->

                </p>
            </div>
        </div>
    </footer>

    <!-- Back to top -->
    <div class="btn-back-to-top" id="myBtn">
        <span class="symbol-btn-back-to-top">
            <i class="zmdi zmdi-chevron-up"></i>
        </span>
    </div>

     <!-- Semua script JS sama dengan index.php -->
    <!--===============================================================================================-->    
    <script src="vendor/jquery/jquery-3.2.1.min.js"></script>
    <!--===============================================================================================-->
    <script src="vendor/animsition/js/animsition.min.js"></script>
    <!--===============================================================================================-->
    <script src="vendor/bootstrap/js/popper.js"></script>
    <script src="vendor/bootstrap/js/bootstrap.min.js"></script>
    <!--===============================================================================================-->
    <script src="vendor/select2/select2.min.js"></script>
    <script>
        $(".js-select2").each(function(){
            $(this).select2({
                minimumResultsForSearch: 20,
                dropdownParent: $(this).next('.dropDownSelect2')
            });
        })
    </script>
    <!--===============================================================================================-->
    <script src="vendor/daterangepicker/moment.min.js"></script>
    <script src="vendor/daterangepicker/daterangepicker.js"></script>
    <!--===============================================================================================-->
    <script src="vendor/slick/slick.min.js"></script>
    <script src="js/slick-custom.js"></script>
    <!--===============================================================================================-->
    <script src="vendor/parallax100/parallax100.js"></script>
    <script>
        $('.parallax100').parallax100();
    </script>
    <!--===============================================================================================-->
    <script src="vendor/MagnificPopup/jquery.magnific-popup.min.js"></script>
    <script>
        $('.gallery-lb').each(function() { // the containers for all your galleries
            $(this).magnificPopup({
                delegate: 'a', // the selector for gallery item
                type: 'image',
                gallery: {
                    enabled:true
                },
                mainClass: 'mfp-fade'
            });
        });
    </script>
    <!--===============================================================================================-->
    <script src="vendor/isotope/isotope.pkgd.min.js"></script>
    <!--===============================================================================================-->
    <script src="vendor/sweetalert/sweetalert.min.js"></script>
    <script>
        $('.js-addwish-b2, .js-addwish-detail').on('click', function(e){
            e.preventDefault();
        });

        $('.js-addwish-b2').each(function(){
            var nameProduct = $(this).parent().parent().find('.js-name-b2').html();
            $(this).on('click', function(){
                swal(nameProduct, "is added to wishlist !", "success");

                $(this).addClass('js-addedwish-b2');
                $(this).off('click');
            });
        });

        $('.js-addwish-detail').each(function(){
            var nameProduct = $(this).parent().parent().parent().find('.js-name-detail').html();

            $(this).on('click', function(){
                swal(nameProduct, "is added to wishlist !", "success");

                $(this).addClass('js-addedwish-detail');
                $(this).off('click');
            });
        });

        /*---------------------------------------------*/

        $('.js-addcart-detail').each(function(){
            var nameProduct = $(this).parent().parent().parent().parent().find('.js-name-detail').html();
            $(this).on('click', function(){
                swal(nameProduct, "is added to cart !", "success");
            });
        });
    
    </script>
    <!--===============================================================================================-->
    <script src="vendor/perfect-scrollbar/perfect-scrollbar.min.js"></script>
    <!--===============================================================================================-->
    <script>
    // Handle cart actions
    $(document).ready(function(){
        // Update cart counter when page loads
        $('.icon-header-noti.js-show-cart').attr('data-notify', <?php echo getCartCount(); ?>);
        
        // Handle remove item from cart
        $('.header-cart-item-remove').on('click', function(e){
            e.preventDefault();
            window.location.href = $(this).attr('href');
        });
        
        // Handle clear cart
        $('.clear-cart-btn').on('click', function(e){
            e.preventDefault();
            window.location.href = '?action=clear';
        });
    });
    </script>

    <script>
    // Profile dropdown toggle - versi yang benar
    $(document).on('click', '.js-show-profile-dropdown', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        // Method khusus untuk template ini
        if ($('.profile-dropdown').hasClass('dis-none')) {
            $('.profile-dropdown').removeClass('dis-none');
            $('.profile-dropdown').css('display', 'block');
        } else {
            $('.profile-dropdown').addClass('dis-none');
            $('.profile-dropdown').css('display', 'none');
        }
        
        // Tutup dropdown cart jika terbuka
        $('.js-show-cart').removeClass('show-header-cart');
        $('.header-cart').removeClass('show-header-cart');
    });

    // Tutup dropdown saat klik di luar
    $(document).click(function(e) {
        if (!$(e.target).closest('.profile-dropdown').length && 
            !$(e.target).hasClass('js-show-profile-dropdown')) {
            $('.profile-dropdown').addClass('dis-none');
            $('.profile-dropdown').css('display', 'none');
        }
    });

    // Prevent dropdown close saat klik di dalamnya
    $(document).on('click', '.profile-dropdown', function(e) {
        e.stopPropagation();
    });
    </script>

<script>
    // Profile photo preview
    $(document).ready(function() {
        // Handle profile photo selection and preview
        $('#profile-photo-input').change(function() {
            if (this.files && this.files[0]) {
                var reader = new FileReader();
                
                reader.onload = function(e) {
                    $('#profile-photo-preview').attr('src', e.target.result);
                }
                
                reader.readAsDataURL(this.files[0]);
            }
        });
        
        // Toggle edit mode for profile fields
        $('.toggle-edit').click(function(e) {
            e.preventDefault();
            var row = $(this).closest('tr');
            row.find('.view-mode').toggle();
            row.find('.edit-form').toggle();
            
            // Focus on the first input in the form
            row.find('.edit-form input, .edit-form select').first().focus();
        });
        
        // Close all edit forms when clicking outside
        $(document).click(function(e) {
            if (!$(e.target).hasClass('toggle-edit') && !$(e.target).closest('.edit-form').length) {
                $('.view-mode').show();
                $('.edit-form').hide();
            }
        });
        
        // Prevent closing when clicking inside edit form
        $('.edit-form').click(function(e) {
            e.stopPropagation();
        });
    });
    </script>

    <script src="js/main.js"></script>
</body> 
</html>

<?php
$stmt_toko->close();
$stmt_produk->close();
$stmt_total->close();
$conn->close();
?>