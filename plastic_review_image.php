<?php
require_once 'includes/config.php';
requireLogin();
startSession();

if (!in_array($_SESSION['role'] ?? '', ['agency', 'admin'], true)) {
    http_response_code(403);
    exit;
}

$reviewId = (int)($_GET['review_id'] ?? 0);
$photoId = (int)($_GET['photo_id'] ?? 0);
if ($reviewId < 1) {
    if ($photoId < 1) {
        http_response_code(404);
        exit;
    }
    $stmt = $pdo->prepare("SELECT ph.preview_path, r.agency_id, r.status FROM plastic_detection_review_photos ph
                           JOIN plastic_detection_reviews r ON r.id=ph.review_id WHERE ph.id=? LIMIT 1");
    $stmt->execute([$photoId]);
    $review = $stmt->fetch();
    if (!$review || ($_SESSION['role'] === 'agency' && ((int)$review['agency_id'] !== (int)$_SESSION['user_id'] || $review['status'] !== 'pending'))) {
        http_response_code(404);
        exit;
    }
} else {
    $stmt = $pdo->prepare("SELECT preview_path,agency_id,status FROM plastic_detection_reviews WHERE id=? LIMIT 1");
    $stmt->execute([$reviewId]);
    $review = $stmt->fetch();
    if (!$review || ($_SESSION['role'] === 'agency' && ((int)$review['agency_id'] !== (int)$_SESSION['user_id'] || $review['status'] !== 'pending'))) {
        http_response_code(404);
        exit;
    }
}
$baseDir = realpath(__DIR__ . '/uploads/plastic_reviews');
$imagePath = $review ? realpath(__DIR__ . '/' . $review['preview_path']) : false;
if (!$baseDir || !$imagePath || !str_starts_with($imagePath, $baseDir . DIRECTORY_SEPARATOR) || !is_file($imagePath)) {
    http_response_code(404);
    exit;
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($imagePath));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($imagePath);
