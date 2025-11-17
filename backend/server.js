const express = require('express');
const mongoose = require('mongoose');
const cors = require('cors');
const app = express();
const PORT = 5000;

app.use(express.json());
app.use(cors());

// Koneksi ke MongoDB
mongoose.connect('mongodb://localhost:27017/ecommerce', {
    useNewUrlParser: true,
    useUnifiedTopology: true
});

// Schema User
const UserSchema = new mongoose.Schema({
    username: String,
    balance: { type: Number, default: 10000 }
});
const User = mongoose.model('User', UserSchema);

// Schema Produk
const ProductSchema = new mongoose.Schema({
    name: String,
    price: Number,
    sellerId: mongoose.Schema.Types.ObjectId
});
const Product = mongoose.model('Product', ProductSchema);

// Endpoint untuk mendapatkan daftar produk
app.get('/products', async (req, res) => {
    const products = await Product.find();
    res.json(products);
});

// Endpoint untuk mendapatkan saldo user
app.get('/user/:id', async (req, res) => {
    const user = await User.findById(req.params.id);
    if (user) {
        res.json(user);
    } else {
        res.status(404).json({ message: 'User tidak ditemukan' });
    }
});

// Endpoint untuk melakukan pembelian
app.post('/purchase', async (req, res) => {
    const { buyerId, productId } = req.body;
    const buyer = await User.findById(buyerId);
    const product = await Product.findById(productId);
    const seller = await User.findById(product.sellerId);

    if (!buyer || !product || !seller) {
        return res.status(400).json({ message: 'Data tidak valid' });
    }

    if (buyer.balance < product.price) {
        return res.status(400).json({ message: 'Saldo tidak cukup' });
    }

    buyer.balance -= product.price;
    seller.balance += product.price;
    await buyer.save();
    await seller.save();

    res.json({ message: 'Pembelian berhasil', buyerBalance: buyer.balance, sellerBalance: seller.balance });
});

app.listen(PORT, () => {
    console.log(`Server berjalan di http://localhost:${PORT}`);
});
