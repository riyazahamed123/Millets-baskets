<?php
$cart_count = 0;
if (isLoggedIn() && getUserRole() === 'customer') {
    $stmt = $pdo->prepare("SELECT SUM(quantity) FROM cart WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $cart_count = $stmt->fetchColumn() ?: 0;
}
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HelloThozhi | Premium Marketplace</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap');
        body { font-family: 'Outfit', sans-serif; background-color: #f8fafc; }
        .glass-nav { background: rgba(255, 255, 255, 0.85); backdrop-filter: blur(12px); border-bottom: 1px solid rgba(226, 232, 240, 0.8); }
    </style>
</head>
<body class="text-slate-800 flex flex-col min-h-screen">
    <nav class="glass-nav sticky top-0 z-50">
        <div class="container mx-auto px-6 py-4 flex items-center justify-between">
            <a href="?page=home" class="text-2xl font-extrabold text-indigo-600 tracking-tight flex items-center gap-2">
                <i class="fa-solid fa-basket-shopping"></i> Millets baskets
            </a>
            
            <div class="flex items-center gap-6 font-medium text-sm">
                <?php if(!isLoggedIn()): ?>
                    <a href="?page=login" class="text-slate-600 hover:text-indigo-600 transition"><i class="fa-solid fa-user mr-1"></i> <?= t('login') ?></a>
                <?php else: ?>
                    <?php if(getUserRole() == 'admin'): ?>
                        <a href="?page=admin_dash" class="text-slate-600 hover:text-indigo-600 transition"><i class="fa-solid fa-chart-pie mr-1"></i> <?= t('dashboard') ?></a>
                    <?php elseif(getUserRole() == 'seller'): ?>
                        <a href="?page=seller_dash" class="text-slate-600 hover:text-indigo-600 transition"><i class="fa-solid fa-store mr-1"></i> <?= t('dashboard') ?></a>
                    <?php else: ?>
                        <a href="?page=customer_dash" class="text-slate-600 hover:text-indigo-600 transition"><i class="fa-solid fa-box-open mr-1"></i> <?= t('my_orders') ?></a>
                        <a href="?page=cart" class="relative text-slate-600 hover:text-indigo-600 transition">
                            <i class="fa-solid fa-cart-shopping text-xl"></i>
                            <?php if($cart_count > 0): ?>
                                <span class="absolute -top-2 -right-2 bg-rose-500 text-white text-[10px] font-bold h-4 w-4 rounded-full flex items-center justify-center"><?= $cart_count ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>
                    <a href="?action=logout" class="text-slate-500 hover:text-rose-500 transition"><i class="fa-solid fa-arrow-right-from-bracket"></i></a>
                <?php endif; ?>

                <div class="h-6 w-px bg-slate-200 mx-2"></div>
                <div class="flex items-center gap-3">
                    <a href="?page=<?= $_GET['page'] ?? 'home' ?>&lang=en" class="<?= $lang == 'en' ? 'text-indigo-600 font-bold' : 'text-slate-400' ?> hover:text-indigo-600 transition">EN</a>
                    <a href="?page=<?= $_GET['page'] ?? 'home' ?>&lang=ta" class="<?= $lang == 'ta' ? 'text-indigo-600 font-bold' : 'text-slate-400' ?> hover:text-indigo-600 transition">TA</a>
                </div>
            </div>
        </div>
    </nav>
    <main class="flex-grow container mx-auto px-6 py-8">
        <?php if(isset($_SESSION['flash'])): 
            $type = $_SESSION['flash']['type'] === 'success' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200';
            $icon = $_SESSION['flash']['type'] === 'success' ? 'fa-check-circle' : 'fa-triangle-exclamation';
        ?>
            <div class="mb-6 p-4 rounded-2xl border <?= $type ?> flex items-center shadow-sm">
                <i class="fa-solid <?= $icon ?> mr-3 text-lg"></i>
                <span class="font-medium"><?= htmlspecialchars($_SESSION['flash']['msg']) ?></span>
            </div>
        <?php unset($_SESSION['flash']); endif; ?>