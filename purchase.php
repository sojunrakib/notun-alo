<?php
// ============================================
// purchase.php - Purchase Product
// Notun Alo (New Light) Recycling Platform
// ============================================
require_once 'includes/config.php';
requireLogin();
startSession();

$userId = (int)$_SESSION['user_id'];
$points = getUserPoints($pdo, $userId);
$flash  = null;
$currentLang = $_SESSION['lang'] ?? 'en';

$t = function($en, $bn) use ($currentLang) {
    return $currentLang === 'bn' ? $bn : $en;
};

$productId = (int)($_GET['id'] ?? 0);
if (!$productId) {
    redirect('shop.php');
}

$stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
$stmt->execute([$productId]);
$product = $stmt->fetch();

if (!$product) {
    redirect('shop.php');
}

// Store the exact paid points so cancellations can return the original charge.
$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_purchase'])) {
    try {
        if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) throw new DomainException('This form expired. Reload and try again.');
        $paymentType = (string)($_POST['payment_type'] ?? '');
        if (!in_array($paymentType, ['points','cash'], true)) throw new DomainException('Select a valid payment method.');
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT * FROM products WHERE id=? FOR UPDATE');
        $stmt->execute([$productId]);
        $product = $stmt->fetch();
        if (!$product || (int)$product['stock'] <= 0) throw new DomainException('This product is out of stock.');
        $paid = $paymentType === 'points' ? (int)$product['price_points'] : null;
        if ($paymentType === 'points') {
            $deduct = $pdo->prepare('UPDATE rewards SET total_points=total_points-? WHERE user_id=? AND total_points>=?');
            $deduct->execute([$paid,$userId,$paid]);
            if ($deduct->rowCount() !== 1 && $paid !== 0) throw new DomainException('Points are not sufficient.');
        }
        $pdo->prepare('INSERT INTO orders (user_id,product_id,payment_type,status,points_paid) VALUES (?,?,?,?,?)')
            ->execute([$userId,$productId,$paymentType,$paymentType === 'points' ? 'confirmed' : 'pending',$paid]);
        $pdo->prepare('UPDATE products SET stock=stock-1 WHERE id=?')->execute([$productId]);
        $pdo->commit();
        $product['stock']--;
        $points = getUserPoints($pdo, $userId);
        $flash = ['type'=>'success','message'=>$paymentType === 'points' ? 'Order placed using points.' : 'Order placed! Payment is due on delivery.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[Purchase] ' . $e->getMessage());
        $flash = ['type'=>'error','message'=>$e instanceof DomainException ? $e->getMessage() : 'Could not place the order. Please try again.'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $t('Purchase — Notun Alo', 'ক্রয় — নতুন আলো') ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
</head>
<body>

<?php include 'includes/navbar.php'; ?>

<main class="main-content">
    <div class="container" style="max-width: 600px; margin: 0 auto;">

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php if ($flash['type'] === 'success'): ?>
                <div style="margin-top: 1rem; text-align: center;">
                    <a href="shop.php" class="btn btn-outline"><?= $t('Back to Shop', 'শপে ফিরে যান') ?></a>
                    <a href="dashboard.php" class="btn btn-primary"><?= $t('Go to Dashboard', 'ড্যাশবোর্ডে যান') ?></a>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (!$flash || $flash['type'] !== 'success'): ?>
        <section class="card">
            <div class="card-header">
                <h2 class="card-title"><?= $t('Checkout', 'চেকআউট') ?></h2>
                <p class="card-sub"><?= $t('Review your product and select payment method', 'আপনার পণ্য পর্যালোচনা করুন এবং পেমেন্ট পদ্ধতি নির্বাচন করুন') ?></p>
            </div>
            
            <div style="display: flex; gap: 1rem; align-items: center; margin: 1rem 0; padding-bottom: 1rem; border-bottom: 1px solid var(--border);">
                <?php if ($product['image_url']): ?>
                    <img src="<?= e($product['image_url']) ?>" alt="Product" style="width: 100px; height: 100px; border-radius: 8px; object-fit: cover;">
                <?php endif; ?>
                <div>
                    <h3 style="margin-bottom: 0.5rem;"><?= e($product['name']) ?></h3>
                    <p style="color: var(--text-muted); font-size: 0.9rem;"><?= e($product['description']) ?></p>
                    <p style="margin-top: 0.5rem;"><strong>🏆 <?= number_format($product['price_points']) ?> pts</strong> or <strong>৳<?= number_format($product['price_cash'], 2) ?></strong></p>
                </div>
            </div>

            <div style="margin-bottom: 1rem;">
                <p><strong><?= $t('Your Current Points:', 'আপনার বর্তমান পয়েন্ট:') ?></strong> <?= number_format($points) ?> pts</p>
            </div>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <div class="form-group">
                    <label for="payment_type"><?= $t('Payment Method', 'পেমেন্ট পদ্ধতি') ?> <span class="req">*</span></label>
                    <select name="payment_type" id="payment_type" required>
                        <option value="">— <?= $t('Select', 'নির্বাচন করুন') ?> —</option>
                        <option value="points"><?= $t('Reward Points', 'রিওয়ার্ড পয়েন্ট') ?> (<?= number_format($product['price_points']) ?> pts)</option>
                        <option value="cash"><?= $t('Cash on Delivery', 'ক্যাশ অন ডেলিভারি') ?> (৳<?= number_format($product['price_cash'], 2) ?>)</option>
                    </select>
                </div>
                
                <?php if ($product['stock'] > 0): ?>
                    <button type="submit" name="confirm_purchase" class="btn btn-primary btn-full"><?= $t('Confirm Purchase', 'ক্রয় নিশ্চিত করুন') ?></button>
                <?php else: ?>
                    <button type="button" class="btn btn-disabled btn-full" disabled><?= $t('Out of Stock', 'স্টকে নেই') ?></button>
                <?php endif; ?>
                <a href="shop.php" style="display: block; text-align: center; margin-top: 1rem; color: var(--text-muted); text-decoration: none;"><?= $t('Cancel and return to shop', 'বাতিল করুন এবং শপে ফিরে যান') ?></a>
            </form>
        </section>
        <?php endif; ?>

    </div>
</main>
</body>
</html>
