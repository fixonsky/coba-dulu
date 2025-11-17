<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once 'cart_functions.php';

$cartItems = getCartItems();
$total = 0;

if (empty($cartItems)): ?>
    <p class="stext-107 cl6 p-t-15">Your cart is empty</p>
<?php else: ?>
    <ul class="header-cart-wrapitem w-full">
        <?php foreach ($cartItems as $productId => $item): 
            $subtotal = $item['price'] * $item['quantity'];
            $total += $subtotal;
        ?>
        <li class="header-cart-item flex-w flex-t m-b-12">
            <div class="header-cart-item-img">
                <img src="../bibong/foto_kostum/<?php echo htmlspecialchars($item['image']); ?>" 
                     onerror="this.onerror=null; this.src='images/default-product.jpg';" 
                     alt="IMG">
            </div>

            <div class="header-cart-item-txt p-t-8">
                <a href="product-detail.php?id=<?php echo $productId; ?>" class="header-cart-item-name m-b-18 hov-cl1 trans-04">
                    <?php echo htmlspecialchars($item['name']); ?>
                </a>

                <span class="header-cart-item-info">
                    <?php echo $item['quantity']; ?> x Rp <?php echo number_format($item['price'], 0, ',', '.'); ?>
                </span>
                <a href="product-detail.php?action=remove&id=<?php echo $productId; ?>" class="header-cart-item-remove cl1">
                    Remove
                </a>
            </div>
        </li>
        <?php endforeach; ?>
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