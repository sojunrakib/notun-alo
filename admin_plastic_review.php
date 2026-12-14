<?php
require_once 'includes/config.php';
requireRole('admin');

$pickupId = (int)($_GET['pickup_id'] ?? 0);
$pickupStmt = $pdo->prepare("SELECT p.id,p.category,p.status,p.user_id,u.name AS user_name,a.name AS agency_name
                             FROM pickups p JOIN users u ON u.id=p.user_id
                             LEFT JOIN users a ON a.id=p.agency_id WHERE p.id=? LIMIT 1");
$pickupStmt->execute([$pickupId]);
$pickup = $pickupStmt->fetch();
if (!$pickup || strtolower((string)$pickup['category']) !== 'plastic') {
    http_response_code(404);
    exit('Plastic pickup review not found.');
}

$reviewStmt = $pdo->prepare("SELECT * FROM plastic_detection_reviews WHERE pickup_id=? ORDER BY id DESC");
$reviewStmt->execute([$pickupId]);
$reviews = $reviewStmt->fetchAll();
$photoStmt = $pdo->prepare("SELECT id,photo_path,preview_path,transparent_count,colored_count,detections_json,created_at
                            FROM plastic_detection_review_photos WHERE review_id=? ORDER BY id");
foreach ($reviews as &$review) {
    $photoStmt->execute([(int)$review['id']]);
    $review['photos'] = $photoStmt->fetchAll();
    if (!$review['photos']) {
        $review['photos'][] = [
            'id' => null,
            'preview_path' => $review['preview_path'],
            'transparent_count' => $review['transparent_count'],
            'colored_count' => $review['colored_count'],
            'legacy_review_id' => $review['id'],
            'created_at' => $review['created_at'],
        ];
    }
}
unset($review);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Plastic Photo Review — Notun Alo</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php include 'includes/navbar.php'; ?>
<main class="main-content"><div class="container">
    <p><a class="btn btn-secondary" href="admin_pickups.php">← Back to pickups</a></p>
    <section class="card">
        <div class="card-header">
            <h1 class="card-title">🧴 Plastic pickup #<?= (int)$pickup['id'] ?> photo reviews</h1>
            <p class="card-sub">User: <?= e($pickup['user_name']) ?> · Agent: <?= e($pickup['agency_name'] ?? 'Not assigned') ?> · Status: <?= e($pickup['status']) ?></p>
        </div>
        <?php if (!$reviews): ?>
            <p>No photos have been submitted for this pickup yet.</p>
        <?php else: ?>
            <?php foreach ($reviews as $review): ?>
                <?php $displayPoints = $review['status'] === 'confirmed'
                    ? (int)$review['points_awarded']
                    : ((int)$review['transparent_count'] * 5 + (int)$review['colored_count'] * 3); ?>
                <article class="review-batch">
                    <header>
                        <div><strong><?= e(ucwords(str_replace('_', ' ', $review['status']))) ?></strong><br><small>Submitted <?= e($review['created_at']) ?></small></div>
                        <div class="review-total">
                            <span><?= (int)$review['transparent_count'] ?> transparent × 5 + <?= (int)$review['colored_count'] ?> colored × 3</span>
                            <strong><?= $displayPoints ?> points <?= $review['status'] === 'confirmed' ? 'awarded' : 'proposed' ?></strong>
                        </div>
                    </header>
                    <div class="review-gallery">
                        <?php foreach ($review['photos'] as $photo): ?>
                            <figure>
                                <img src="plastic_review_image.php?<?= !empty($photo['id']) ? 'photo_id=' . (int)$photo['id'] : 'review_id=' . (int)$photo['legacy_review_id'] ?>" alt="Detected bottles for pickup #<?= (int)$pickup['id'] ?>" loading="lazy">
                                <figcaption><strong><?= (int)$photo['transparent_count'] ?> transparent</strong> + <strong><?= (int)$photo['colored_count'] ?> colored</strong> detected</figcaption>
                            </figure>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</div></main>
<style>
.review-batch { border-top:1px solid var(--border,#e5e7eb); padding:1.25rem 0; }
.review-batch header { display:flex; justify-content:space-between; gap:1rem; align-items:center; flex-wrap:wrap; margin-bottom:1rem; }
.review-total { display:flex; flex-direction:column; text-align:right; gap:.25rem; }
.review-gallery { display:grid; grid-template-columns:repeat(auto-fill,minmax(220px,1fr)); gap:1rem; }
.review-gallery figure { margin:0; padding:.75rem; border:1px solid var(--border,#e5e7eb); border-radius:12px; }
.review-gallery img { display:block; width:100%; max-height:320px; object-fit:contain; background:#111; border-radius:8px; }
.review-gallery figcaption { padding-top:.6rem; }
@media(max-width:600px) { .review-total { text-align:left; } }
</style>
</body>
</html>
