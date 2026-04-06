<?php
require_once 'config/db.php';
require_once 'includes/auth.php';

// Ensure uploads directory exists
$upload_dir = __DIR__ . '/uploads/';
if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

// ==========================================
// FORM ACTION HANDLERS (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['form_action'])) {
    $action = $_POST['form_action'];

    // ADD PRODUCT (Seller)
    if ($action === 'add_product' && getUserRole() === 'seller') {
        $filename = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $filename = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $filename);
        }
        
        $stmt = $pdo->prepare("INSERT INTO products (seller_id, title, description, price, category, image) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$_SESSION['user_id'], $_POST['title'], $_POST['description'], $_POST['price'], $_POST['category'], $filename]);
        setFlash('success', 'Product added successfully.');
        redirect('?page=seller_dash');
    }

    // ADD TO CART (Customer)
    if ($action === 'add_to_cart') {
        if (!isLoggedIn()) redirect('?page=login');
        if (getUserRole() !== 'customer') { setFlash('error', 'Only customers can buy products.'); redirect('?page=home'); }

        $stmt = $pdo->prepare("SELECT id FROM cart WHERE user_id = ? AND product_id = ?");
        $stmt->execute([$_SESSION['user_id'], $_POST['product_id']]);
        $item = $stmt->fetch();

        if ($item) {
            $pdo->prepare("UPDATE cart SET quantity = quantity + 1 WHERE id = ?")->execute([$item['id']]);
        } else {
            $pdo->prepare("INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, 1)")->execute([$_SESSION['user_id'], $_POST['product_id']]);
        }
        setFlash('success', 'Item added to cart.');
        redirect('?page=cart');
    }

    // CHECKOUT (Customer)
    if ($action === 'checkout' && getUserRole() === 'customer') {
        $stmt = $pdo->prepare("SELECT c.quantity, p.price, p.id as product_id, p.seller_id FROM cart c JOIN products p ON c.product_id = p.id WHERE c.user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $cart_items = $stmt->fetchAll();

        if (count($cart_items) > 0) {
            $total = array_reduce($cart_items, fn($sum, $item) => $sum + ($item['price'] * $item['quantity']), 0);
            
            // Create Order
            $pdo->prepare("INSERT INTO orders (user_id, total_price) VALUES (?, ?)")->execute([$_SESSION['user_id'], $total]);
            $order_id = $pdo->lastInsertId();

            // Create Order Items for Sellers
            $stmt_item = $pdo->prepare("INSERT INTO order_items (order_id, product_id, seller_id, quantity, price) VALUES (?, ?, ?, ?, ?)");
            foreach($cart_items as $item) {
                $stmt_item->execute([$order_id, $item['product_id'], $item['seller_id'], $item['quantity'], $item['price']]);
            }

            // Clear Cart
            $pdo->prepare("DELETE FROM cart WHERE user_id = ?")->execute([$_SESSION['user_id']]);
            setFlash('success', 'Order placed successfully! Check your dashboard.');
            redirect('?page=customer_dash');
        }
    }

    // UPDATE STATUS (Seller updates item status / Admin updates user status)
    if ($action === 'update_order_status' && getUserRole() === 'seller') {
        $pdo->prepare("UPDATE order_items SET status = ? WHERE id = ? AND seller_id = ?")->execute([$_POST['status'], $_POST['item_id'], $_SESSION['user_id']]);
        setFlash('success', 'Order status updated.');
        redirect('?page=seller_dash');
    }
    if ($action === 'update_user_status' && getUserRole() === 'admin') {
        $pdo->prepare("UPDATE users SET status = ? WHERE id = ?")->execute([$_POST['status'], $_POST['user_id']]);
        setFlash('success', 'User status updated.');
        redirect('?page=admin_dash');
    }
}

// GET ACTIONS (Deletions)
if (isset($_GET['remove_cart']) && getUserRole() === 'customer') {
    $pdo->prepare("DELETE FROM cart WHERE id = ? AND user_id = ?")->execute([$_GET['remove_cart'], $_SESSION['user_id']]);
    setFlash('success', 'Item removed from cart.');
    redirect('?page=cart');
}
if (isset($_GET['delete_product']) && getUserRole() === 'seller') {
    $pdo->prepare("DELETE FROM products WHERE id = ? AND seller_id = ?")->execute([$_GET['delete_product'], $_SESSION['user_id']]);
    setFlash('success', 'Product deleted.');
    redirect('?page=seller_dash');
}


// ==========================================
// ROUTER & VIEWS
// ==========================================
$valid_pages = ['home', 'login', 'register', 'cart', 'customer_dash', 'seller_dash', 'admin_dash'];
$page = in_array($_GET['page'] ?? 'home', $valid_pages) ? $_GET['page'] : 'home';

require_once 'includes/header.php';

switch ($page):

    case 'login':
    case 'register':
        if(isLoggedIn()) redirect('?page=home');
        ?>
        <div class="max-w-md mx-auto bg-white rounded-3xl p-8 shadow-sm border border-slate-100 mt-10">
            <h2 class="text-3xl font-bold text-slate-800 mb-6 text-center"><?= t($page) ?></h2>
            <form method="POST" action="?page=<?= $page ?>" class="space-y-5">
                <input type="hidden" name="auth_action" value="<?= $page ?>">
                <?php if($page === 'register'): ?>
                    <div>
                        <label class="block text-sm font-semibold text-slate-600 mb-2"><?= t('name') ?></label>
                        <input type="text" name="name" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 focus:ring-2 focus:ring-indigo-500 outline-none transition">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-600 mb-2"><?= t('role') ?></label>
                        <select name="role" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 focus:ring-2 focus:ring-indigo-500 outline-none transition">
                            <option value="customer"><?= t('customer') ?></option>
                            <option value="seller"><?= t('seller') ?></option>
                        </select>
                    </div>
                <?php endif; ?>
                <div>
                    <label class="block text-sm font-semibold text-slate-600 mb-2"><?= t('email') ?></label>
                    <input type="email" name="email" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 focus:ring-2 focus:ring-indigo-500 outline-none transition">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-600 mb-2"><?= t('password') ?></label>
                    <input type="password" name="password" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 focus:ring-2 focus:ring-indigo-500 outline-none transition">
                </div>
                <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl py-3 font-bold transition shadow-lg shadow-indigo-200"><?= t($page) ?></button>
            </form>
            <div class="mt-6 text-center text-sm text-slate-500">
                <?= $page === 'login' ? "Don't have an account? <a href='?page=register' class='text-indigo-600 font-bold'>Register</a>" : "Already have an account? <a href='?page=login' class='text-indigo-600 font-bold'>Login</a>" ?>
            </div>
        </div>
        <?php
        break;

    case 'cart':
        if(!isLoggedIn() || getUserRole() !== 'customer') redirect('?page=login');
        $stmt = $pdo->prepare("SELECT c.*, p.title, p.price, p.image FROM cart c JOIN products p ON c.product_id = p.id WHERE c.user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $items = $stmt->fetchAll();
        $total = array_reduce($items, fn($sum, $item) => $sum + ($item['price'] * $item['quantity']), 0);
        ?>
        <h2 class="text-3xl font-bold text-slate-800 mb-8"><?= t('cart') ?></h2>
        <?php if(empty($items)): ?>
            <div class="text-center py-20 bg-white rounded-3xl border border-slate-100"><i class="fa-solid fa-basket-shopping text-6xl text-slate-200 mb-4"></i><p class="text-slate-500 text-lg"><?= t('empty_cart') ?></p></div>
        <?php else: ?>
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                <div class="lg:col-span-2 space-y-4">
                    <?php foreach($items as $item): ?>
                        <div class="flex items-center gap-4 bg-white p-4 rounded-2xl border border-slate-100 shadow-sm">
                            <img src="uploads/<?= $item['image'] ?: 'placeholder.jpg' ?>" class="w-24 h-24 object-cover rounded-xl bg-slate-50">
                            <div class="flex-grow">
                                <h4 class="font-bold text-lg text-slate-800"><?= htmlspecialchars($item['title']) ?></h4>
                                <p class="text-indigo-600 font-bold"><?= t('price_inr') ?><?= number_format($item['price'], 2) ?> x <?= $item['quantity'] ?></p>
                            </div>
                            <a href="?page=cart&remove_cart=<?= $item['id'] ?>" class="h-10 w-10 bg-rose-50 text-rose-500 rounded-full flex items-center justify-center hover:bg-rose-500 hover:text-white transition"><i class="fa-solid fa-trash"></i></a>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="bg-white p-6 rounded-3xl border border-slate-100 shadow-sm h-fit">
                    <h3 class="text-xl font-bold text-slate-800 mb-4">Order Summary</h3>
                    <div class="flex justify-between text-lg font-bold text-slate-800 mb-6 pb-4 border-b border-slate-100">
                        <span><?= t('total') ?></span>
                        <span><?= t('price_inr') ?><?= number_format($total, 2) ?></span>
                    </div>
                    <form method="POST" action="?page=cart">
                        <input type="hidden" name="form_action" value="checkout">
                        <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl py-3 font-bold transition shadow-lg shadow-indigo-200"><?= t('checkout') ?></button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
        <?php
        break;

    case 'customer_dash':
        if(!isLoggedIn() || getUserRole() !== 'customer') redirect('?page=login');
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY id DESC");
        $stmt->execute([$_SESSION['user_id']]);
        $orders = $stmt->fetchAll();
        ?>
        <h2 class="text-3xl font-bold text-slate-800 mb-8"><?= t('my_orders') ?></h2>
        <div class="bg-white rounded-3xl border border-slate-100 overflow-hidden shadow-sm">
            <table class="w-full text-left">
                <thead class="bg-slate-50 text-slate-500 text-sm"><tr><th class="p-4">Order ID</th><th class="p-4">Date</th><th class="p-4"><?= t('total') ?></th><th class="p-4"><?= t('status') ?></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach($orders as $o): ?>
                        <tr>
                            <td class="p-4 font-bold text-slate-800">#<?= $o['id'] ?></td>
                            <td class="p-4 text-slate-500"><?= date('M d, Y', strtotime($o['created_at'])) ?></td>
                            <td class="p-4 font-bold text-indigo-600"><?= t('price_inr') ?><?= number_format($o['total_price'], 2) ?></td>
                            <td class="p-4"><span class="px-3 py-1 rounded-full text-xs font-bold <?= $o['status']=='Pending'?'bg-amber-100 text-amber-700':($o['status']=='Shipped'?'bg-blue-100 text-blue-700':'bg-emerald-100 text-emerald-700') ?>"><?= $o['status'] ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
        break;

    case 'seller_dash':
        if(!isLoggedIn() || getUserRole() !== 'seller') redirect('?page=login');
        
        $earnings = $pdo->prepare("SELECT SUM(price * quantity) FROM order_items WHERE seller_id = ? AND status = 'Delivered'");
        $earnings->execute([$_SESSION['user_id']]);
        $total_earnings = $earnings->fetchColumn() ?: 0;

        $products = $pdo->prepare("SELECT * FROM products WHERE seller_id = ? ORDER BY id DESC");
        $products->execute([$_SESSION['user_id']]);
        
        $orders = $pdo->prepare("SELECT oi.*, p.title, u.name as buyer FROM order_items oi JOIN products p ON oi.product_id = p.id JOIN orders o ON oi.order_id = o.id JOIN users u ON o.user_id = u.id WHERE oi.seller_id = ? ORDER BY oi.id DESC");
        $orders->execute([$_SESSION['user_id']]);
        ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            <div class="bg-gradient-to-br from-indigo-500 to-purple-600 rounded-3xl p-6 text-white shadow-lg">
                <p class="text-indigo-100 mb-1 font-medium"><?= t('earnings') ?></p>
                <h3 class="text-4xl font-bold"><?= t('price_inr') ?><?= number_format($total_earnings, 2) ?></h3>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <div class="lg:col-span-1">
                <div class="bg-white rounded-3xl p-6 border border-slate-100 shadow-sm">
                    <h3 class="text-xl font-bold text-slate-800 mb-6"><?= t('add_product') ?></h3>
                    <form method="POST" action="?page=seller_dash" enctype="multipart/form-data" class="space-y-4">
                        <input type="hidden" name="form_action" value="add_product">
                        <input type="text" name="title" required placeholder="<?= t('title') ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 focus:ring-2 focus:ring-indigo-500 outline-none">
                        <select name="category" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 focus:ring-2 focus:ring-indigo-500 outline-none">
                            <option value="Fashion">Fashion</option><option value="Electronics">Electronics</option><option value="Home">Home</option><option value="Beauty">Beauty</option><option value="Handmade">Handmade</option>
                        </select>
                        <input type="number" step="0.01" name="price" required placeholder="<?= t('price') ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 focus:ring-2 focus:ring-indigo-500 outline-none">
                        <textarea name="description" rows="3" placeholder="<?= t('description') ?>" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 focus:ring-2 focus:ring-indigo-500 outline-none"></textarea>
                        <input type="file" name="image" accept="image/*" class="w-full text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                        <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl py-3 font-bold transition"><?= t('add_product') ?></button>
                    </form>
                </div>
            </div>
            
            <div class="lg:col-span-2 space-y-8">
                <!-- Orders to Fulfill -->
                <div class="bg-white rounded-3xl border border-slate-100 overflow-hidden shadow-sm">
                    <div class="p-6 border-b border-slate-100 bg-slate-50/50"><h3 class="text-xl font-bold text-slate-800">Orders Received</h3></div>
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500"><tr><th class="p-4">Item</th><th class="p-4">Buyer</th><th class="p-4">Qty</th><th class="p-4">Update Status</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach($orders->fetchAll() as $o): ?>
                                <tr>
                                    <td class="p-4 font-medium"><?= htmlspecialchars($o['title']) ?></td>
                                    <td class="p-4"><?= htmlspecialchars($o['buyer']) ?></td>
                                    <td class="p-4"><?= $o['quantity'] ?></td>
                                    <td class="p-4">
                                        <form method="POST" action="?page=seller_dash" class="flex items-center gap-2">
                                            <input type="hidden" name="form_action" value="update_order_status">
                                            <input type="hidden" name="item_id" value="<?= $o['id'] ?>">
                                            <select name="status" class="bg-slate-50 border border-slate-200 rounded-lg px-2 py-1 text-xs outline-none">
                                                <option value="Pending" <?= $o['status']=='Pending'?'selected':'' ?>>Pending</option>
                                                <option value="Shipped" <?= $o['status']=='Shipped'?'selected':'' ?>>Shipped</option>
                                                <option value="Delivered" <?= $o['status']=='Delivered'?'selected':'' ?>>Delivered</option>
                                            </select>
                                            <button type="submit" class="bg-indigo-100 text-indigo-700 px-2 py-1 rounded-lg text-xs font-bold hover:bg-indigo-200 transition">Save</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Products Catalog -->
                <div class="bg-white rounded-3xl border border-slate-100 overflow-hidden shadow-sm">
                    <div class="p-6 border-b border-slate-100 bg-slate-50/50"><h3 class="text-xl font-bold text-slate-800">My Products</h3></div>
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500"><tr><th class="p-4">Product</th><th class="p-4">Price</th><th class="p-4">Action</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach($products->fetchAll() as $p): ?>
                                <tr>
                                    <td class="p-4 flex items-center gap-3">
                                        <img src="uploads/<?= $p['image']?:'placeholder.jpg' ?>" class="w-10 h-10 rounded-lg object-cover bg-slate-100">
                                        <span class="font-medium"><?= htmlspecialchars($p['title']) ?></span>
                                    </td>
                                    <td class="p-4 font-bold text-slate-700"><?= t('price_inr') ?><?= number_format($p['price'], 2) ?></td>
                                    <td class="p-4"><a href="?page=seller_dash&delete_product=<?= $p['id'] ?>" class="text-rose-500 hover:text-rose-700"><i class="fa-solid fa-trash"></i></a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php
        break;

    case 'admin_dash':
        if(!isLoggedIn() || getUserRole() !== 'admin') redirect('?page=login');
        $users = $pdo->query("SELECT * FROM users WHERE role != 'admin' ORDER BY id DESC")->fetchAll();
        $stats = $pdo->query("SELECT (SELECT COUNT(*) FROM users) as u_count, (SELECT COUNT(*) FROM orders) as o_count, (SELECT SUM(total_price) FROM orders) as rev")->fetch();
        ?>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            <div class="bg-white rounded-3xl p-6 border border-slate-100 shadow-sm flex items-center justify-between">
                <div><p class="text-slate-500 text-sm font-medium mb-1">Total Users</p><h3 class="text-3xl font-bold text-slate-800"><?= $stats['u_count'] ?></h3></div>
                <div class="h-12 w-12 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center text-xl"><i class="fa-solid fa-users"></i></div>
            </div>
            <div class="bg-white rounded-3xl p-6 border border-slate-100 shadow-sm flex items-center justify-between">
                <div><p class="text-slate-500 text-sm font-medium mb-1">Total Orders</p><h3 class="text-3xl font-bold text-slate-800"><?= $stats['o_count'] ?></h3></div>
                <div class="h-12 w-12 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl"><i class="fa-solid fa-box"></i></div>
            </div>
            <div class="bg-white rounded-3xl p-6 border border-slate-100 shadow-sm flex items-center justify-between">
                <div><p class="text-slate-500 text-sm font-medium mb-1">Revenue</p><h3 class="text-3xl font-bold text-slate-800"><?= t('price_inr') ?><?= number_format($stats['rev']?:0, 2) ?></h3></div>
                <div class="h-12 w-12 rounded-full bg-amber-50 text-amber-600 flex items-center justify-center text-xl"><i class="fa-solid fa-wallet"></i></div>
            </div>
        </div>

        <div class="bg-white rounded-3xl border border-slate-100 overflow-hidden shadow-sm">
            <div class="p-6 border-b border-slate-100 bg-slate-50/50"><h3 class="text-xl font-bold text-slate-800">User Management</h3></div>
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-slate-500"><tr><th class="p-4">Name</th><th class="p-4">Role</th><th class="p-4">Status</th><th class="p-4">Action</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach($users as $u): ?>
                        <tr>
                            <td class="p-4 font-medium text-slate-800"><?= htmlspecialchars($u['name']) ?><br><span class="text-xs text-slate-400 font-normal"><?= htmlspecialchars($u['email']) ?></span></td>
                            <td class="p-4 uppercase text-xs font-bold text-slate-500"><?= $u['role'] ?></td>
                            <td class="p-4">
                                <span class="px-2 py-1 rounded-md text-[10px] font-bold uppercase tracking-wide <?= $u['status']=='active'?'bg-emerald-100 text-emerald-700':($u['status']=='pending'?'bg-amber-100 text-amber-700':'bg-rose-100 text-rose-700') ?>"><?= $u['status'] ?></span>
                            </td>
                            <td class="p-4">
                                <form method="POST" action="?page=admin_dash" class="flex items-center gap-2">
                                    <input type="hidden" name="form_action" value="update_user_status">
                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                    <select name="status" class="bg-slate-50 border border-slate-200 rounded-lg px-2 py-1 text-xs outline-none">
                                        <option value="active" <?= $u['status']=='active'?'selected':'' ?>>Active</option>
                                        <option value="pending" <?= $u['status']=='pending'?'selected':'' ?>>Pending</option>
                                        <option value="blocked" <?= $u['status']=='blocked'?'selected':'' ?>>Blocked</option>
                                    </select>
                                    <button type="submit" class="bg-slate-800 text-white px-2 py-1 rounded-lg text-xs font-bold hover:bg-slate-700 transition">Update</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
        break;

    case 'home':
    default:
        $categories = ['Fashion', 'Electronics', 'Home', 'Beauty', 'Handmade'];
        $cat_filter = $_GET['category'] ?? '';
        $search = $_GET['search'] ?? '';

        $query = "SELECT p.*, u.name as seller_name FROM products p JOIN users u ON p.seller_id = u.id WHERE u.status = 'active'";
        $params = [];
        if ($cat_filter) { $query .= " AND p.category = ?"; $params[] = $cat_filter; }
        if ($search) { $query .= " AND p.title LIKE ?"; $params[] = "%$search%"; }
        $query .= " ORDER BY p.id DESC";
        $stmt = $pdo->prepare($query); $stmt->execute($params);
        $products = $stmt->fetchAll();
        ?>
        
        <!-- Hero Section -->
        <div class="bg-gradient-to-r from-indigo-50 to-purple-50 rounded-[2.5rem] p-10 md:p-16 mb-12 flex items-center justify-between shadow-sm border border-indigo-100/50">
            <div class="max-w-xl">
                <h1 class="text-4xl md:text-6xl font-extrabold text-slate-800 mb-6 leading-tight"><?= t('welcome') ?></h1>
                <p class="text-lg text-slate-600 mb-8"><?= t('hero_desc') ?></p>
                <form class="flex relative w-full max-w-md shadow-xl shadow-indigo-100 rounded-full" method="GET" action="index.php">
                    <input type="hidden" name="page" value="home">
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="<?= t('search') ?>" class="w-full bg-white pl-6 pr-14 py-4 rounded-full outline-none text-slate-700 font-medium border-2 border-transparent focus:border-indigo-100 transition">
                    <button type="submit" class="absolute right-2 top-2 bottom-2 bg-indigo-600 text-white rounded-full aspect-square flex items-center justify-center hover:bg-indigo-700 transition"><i class="fa-solid fa-magnifying-glass"></i></button>
                </form>
            </div>
            <div class="hidden lg:block text-indigo-200 opacity-60">
                <i class="fa-solid fa-bag-shopping fa-10x transform -rotate-12"></i>
            </div>
        </div>

        <!-- Categories -->
        <div class="flex flex-wrap gap-3 mb-10">
            <a href="?page=home" class="px-5 py-2.5 rounded-full text-sm font-bold transition <?= $cat_filter===''?'bg-slate-800 text-white':'bg-white text-slate-600 border border-slate-200 hover:border-slate-300' ?>"><?= t('all') ?></a>
            <?php foreach($categories as $cat): ?>
                <a href="?page=home&category=<?= urlencode($cat) ?>" class="px-5 py-2.5 rounded-full text-sm font-bold transition <?= $cat_filter===$cat?'bg-slate-800 text-white':'bg-white text-slate-600 border border-slate-200 hover:border-slate-300' ?>"><?= $cat ?></a>
            <?php endforeach; ?>
        </div>

        <!-- Product Grid -->
        <?php if(empty($products)): ?>
            <div class="text-center py-20"><i class="fa-solid fa-box-open text-6xl text-slate-200 mb-4"></i><p class="text-slate-500 font-medium text-lg"><?= t('no_products') ?></p></div>
        <?php else: ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6 md:gap-8">
                <?php foreach($products as $p): ?>
                    <div class="bg-white rounded-3xl p-4 shadow-sm border border-slate-100 hover:shadow-xl hover:-translate-y-1 transition-all duration-300 group flex flex-col">
                        <div class="aspect-square rounded-2xl overflow-hidden bg-slate-50 mb-5 relative">
                            <img src="uploads/<?= $p['image']?:'placeholder.jpg' ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" onerror="this.src='https://placehold.co/400x400/f8fafc/64748b?text=No+Image'">
                            <span class="absolute top-3 left-3 bg-white/90 backdrop-blur-sm text-slate-800 text-[10px] font-bold px-3 py-1.5 rounded-full shadow-sm uppercase tracking-wide"><?= $p['category'] ?></span>
                        </div>
                        <h3 class="font-bold text-slate-800 text-lg mb-1 truncate"><?= htmlspecialchars($p['title']) ?></h3>
                        <p class="text-slate-400 text-sm mb-4 text-xs font-medium">Sold by <?= htmlspecialchars($p['seller_name']) ?></p>
                        <div class="flex items-center justify-between mt-auto pt-2">
                            <span class="font-extrabold text-xl text-slate-900"><?= t('price_inr') ?><?= number_format($p['price'], 2) ?></span>
                            <?php if(isLoggedIn() && getUserRole() === 'customer'): ?>
                                <form method="POST" action="?page=home">
                                    <input type="hidden" name="form_action" value="add_to_cart">
                                    <input type="hidden" name="product_id" value="<?= $p['id'] ?>">
                                    <button type="submit" class="h-10 w-10 bg-indigo-50 text-indigo-600 rounded-full flex items-center justify-center hover:bg-indigo-600 hover:text-white transition-colors shadow-sm">
                                        <i class="fa-solid fa-cart-plus"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php
        break;

endswitch;
require_once 'includes/footer.php';
?>