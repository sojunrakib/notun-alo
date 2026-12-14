<?php
// ============================================
// agency.php - Agency Driver Portal
// Notun Alo (New Light) Recycling Platform
// ============================================
require_once 'includes/config.php';
require_once 'includes/cancellations.php';
requireRole('agency');
startSession();

$agencyId = (int)$_SESSION['user_id'];
$flash    = null;
$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$requestedTaskPage = max(1, (int)($_GET['page'] ?? 1));

// Only a currently assigned plastic pickup belonging to this agency may use the detector.
$getPlasticPickup = static function (int $pickupId) use ($pdo, $agencyId): ?array {
    $stmt = $pdo->prepare("SELECT id, user_id, category, task_type, status FROM pickups
                           WHERE id = ? AND agency_id = ? AND status = 'assigned' LIMIT 1");
    $stmt->execute([$pickupId, $agencyId]);
    $pickup = $stmt->fetch();
    if (!$pickup || strtolower((string)$pickup['category']) !== 'plastic' || ($pickup['task_type'] ?? '') === 'delivery') {
        return null;
    }
    return $pickup;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
        $flash = ['type' => 'error', 'message' => 'This form expired. Reload the page and try again.'];
    } elseif (isset($_POST['cancel_task'])) {
        try {
            cancelAssignedTask($pdo, (int)($_POST['pickup_id'] ?? 0), $agencyId,
                (string)($_POST['reason_code'] ?? ''), (string)($_POST['reason_details'] ?? ''));
            $_SESSION['task_flash'] = ['type' => 'success', 'message' => 'Task cancelled. Your reason has been saved.'];
            redirect('agency.php?page=' . $requestedTaskPage);
        } catch (DomainException $e) {
            $flash = ['type' => 'error', 'message' => $e->getMessage()];
        } catch (Throwable $e) {
            error_log('[Task cancellation] ' . $e->getMessage());
            $flash = ['type' => 'error', 'message' => 'Could not cancel the task. Please try again.'];
        }
    } elseif (isset($_POST['analyze_plastic_photo'])) {
        $pickupId = (int)($_POST['pickup_id'] ?? 0);
        $pickup = $getPlasticPickup($pickupId);
        $upload = $_FILES['plastic_photos'] ?? null;

        if (!$pickup) {
            $flash = ['type' => 'error', 'message' => 'That plastic pickup is no longer assigned to you.'];
        } elseif (!$upload || !isset($upload['name']) || !is_array($upload['name'])) {
            $flash = ['type' => 'error', 'message' => 'Choose one or more bottle photos to analyze.'];
        } else {
            $fileIndexes = array_values(array_filter(array_keys($upload['name']), static fn($i) => (int)($upload['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE));
            if (!$fileIndexes || count($fileIndexes) > 8) {
                $flash = ['type' => 'error', 'message' => 'Select between 1 and 8 bottle photos per upload.'];
            } else {
                $uploadDir = __DIR__ . '/uploads/plastic_reviews';
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                    $flash = ['type' => 'error', 'message' => 'The server could not prepare photo storage.'];
                } else {
                    if (!function_exists('exec')) {
                        $flash = ['type' => 'error', 'message' => 'Photo analysis is unavailable because PHP cannot run the configured local detector.'];
                    } else {
                        $python = trim((string)(getenv('PLASTIC_DETECTOR_PYTHON') ?: 'python'));
                        $modelPath = __DIR__ . '/ai-service/models/plastic_bottles/best.pt';
                        $detectorPath = __DIR__ . '/ai-service/plastic_detector.py';
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                        $processed = [];
                        $createdFiles = [];
                        $totalBytes = 0;
                        $analysisError = null;
                        foreach ($fileIndexes as $index) {
                            $tmp = (string)($upload['tmp_name'][$index] ?? '');
                            $error = (int)($upload['error'][$index] ?? UPLOAD_ERR_NO_FILE);
                            $size = (int)($upload['size'][$index] ?? 0);
                            $totalBytes += $size;
                            if ($error !== UPLOAD_ERR_OK || $size < 1 || $size > 5 * 1024 * 1024 || $totalBytes > 30 * 1024 * 1024) {
                                $analysisError = 'Each photo must be under 5 MB and the total upload must be under 30 MB.';
                                break;
                            }
                            $mime = $finfo->file($tmp);
                            $imageInfo = @getimagesize($tmp);
                            if (!isset($extensions[$mime]) || !$imageInfo || $imageInfo[0] > 6000 || $imageInfo[1] > 6000 || !is_uploaded_file($tmp)) {
                                $analysisError = 'Use valid JPG, PNG, or WEBP photos no larger than 6000 × 6000 pixels.';
                                break;
                            }
                            $token = bin2hex(random_bytes(12));
                            $photoName = 'pickup_' . $pickupId . '_' . $token . '.' . $extensions[$mime];
                            $previewName = 'pickup_' . $pickupId . '_' . $token . '_preview.jpg';
                            $photoAbsolute = $uploadDir . '/' . $photoName;
                            $previewAbsolute = $uploadDir . '/' . $previewName;
                            if (!move_uploaded_file($tmp, $photoAbsolute)) {
                                $analysisError = 'An uploaded photo could not be saved.';
                                break;
                            }
                            $createdFiles[] = $photoAbsolute;
                            $command = escapeshellarg($python) . ' ' . escapeshellarg($detectorPath)
                                . ' ' . escapeshellarg($photoAbsolute)
                                . ' --output ' . escapeshellarg($previewAbsolute)
                                . ' --model ' . escapeshellarg($modelPath) . ' 2>&1';
                            $lines = [];
                            $exitCode = 1;
                            exec($command, $lines, $exitCode);
                            $analysis = json_decode(trim((string)end($lines)), true);
                            if ($exitCode !== 0 || !is_array($analysis) || !isset($analysis['counts'], $analysis['detections']) || !is_file($previewAbsolute)) {
                                error_log('[Plastic detector] ' . implode("\n", $lines));
                                $analysisError = 'Bottle analysis failed for one photo. Check the detector setup and try again.';
                                break;
                            }
                            $createdFiles[] = $previewAbsolute;
                            $processed[] = [
                                'photo_path' => 'uploads/plastic_reviews/' . $photoName,
                                'preview_path' => 'uploads/plastic_reviews/' . $previewName,
                                'detections' => $analysis['detections'],
                                'transparent' => (int)($analysis['counts']['transparent_bottle'] ?? 0),
                                'colored' => (int)($analysis['counts']['colored_bottle'] ?? 0),
                            ];
                        }

                        if ($analysisError !== null) {
                            foreach ($createdFiles as $createdFile) @unlink($createdFile);
                            $flash = ['type' => 'error', 'message' => $analysisError];
                        } else {
                            $transparent = array_sum(array_column($processed, 'transparent'));
                            $colored = array_sum(array_column($processed, 'colored'));
                            $allDetections = [];
                            foreach ($processed as $photo) $allDetections = array_merge($allDetections, $photo['detections']);
                            try {
                                $pdo->beginTransaction();
                                $pdo->prepare("UPDATE plastic_detection_reviews SET status='superseded' WHERE pickup_id=? AND status='pending'")->execute([$pickupId]);
                                $first = $processed[0];
                                $pdo->prepare("INSERT INTO plastic_detection_reviews
                                    (pickup_id,user_id,agency_id,photo_path,preview_path,detections_json,transparent_count,colored_count,status)
                                    VALUES (?,?,?,?,?,?,?,?,'pending')")
                                    ->execute([$pickupId, (int)$pickup['user_id'], $agencyId, $first['photo_path'], $first['preview_path'],
                                        json_encode($allDetections, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $transparent, $colored]);
                                $reviewId = (int)$pdo->lastInsertId();
                                $photoInsert = $pdo->prepare("INSERT INTO plastic_detection_review_photos
                                    (review_id,photo_path,preview_path,detections_json,transparent_count,colored_count) VALUES (?,?,?,?,?,?)");
                                foreach ($processed as $photo) {
                                    $photoInsert->execute([$reviewId, $photo['photo_path'], $photo['preview_path'],
                                        json_encode($photo['detections'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $photo['transparent'], $photo['colored']]);
                                }
                                $pdo->commit();
                                $flash = ['type' => 'success', 'message' => count($processed) . ' photos analyzed and saved. Review all previews and counts below, then confirm the total points.'];
                            } catch (Throwable $e) {
                                if ($pdo->inTransaction()) $pdo->rollBack();
                                foreach ($createdFiles as $createdFile) @unlink($createdFile);
                                error_log('[Plastic review save] ' . $e->getMessage());
                                $flash = ['type' => 'error', 'message' => 'Could not save the photo review. Please try again.'];
                            }
                        }
                    }
                }
            }
        }
    } elseif (isset($_POST['retake_plastic_photo'])) {
        $pickupId = (int)($_POST['pickup_id'] ?? 0);
        $reviewId = (int)($_POST['review_id'] ?? 0);
        if ($getPlasticPickup($pickupId)) {
            $stmt = $pdo->prepare("UPDATE plastic_detection_reviews SET status='retake_required'
                                   WHERE id=? AND pickup_id=? AND agency_id=? AND status='pending'");
            $stmt->execute([$reviewId, $pickupId, $agencyId]);
            $flash = $stmt->rowCount() === 1
                ? ['type' => 'success', 'message' => 'No points were awarded. Upload a clearer or correctly framed photo to try again.']
                : ['type' => 'error', 'message' => 'That review is no longer available.'];
        } else {
            $flash = ['type' => 'error', 'message' => 'That plastic pickup is no longer assigned to you.'];
        }
    } elseif (isset($_POST['confirm_plastic_points'])) {
        $pickupId = (int)($_POST['pickup_id'] ?? 0);
        $reviewId = (int)($_POST['review_id'] ?? 0);
        $transparent = filter_var($_POST['transparent_count'] ?? null, FILTER_VALIDATE_INT);
        $colored = filter_var($_POST['colored_count'] ?? null, FILTER_VALIDATE_INT);
        $weightInput = trim((string)($_POST['actual_weight'] ?? ''));
        if (!$getPlasticPickup($pickupId)) {
            $flash = ['type' => 'error', 'message' => 'That plastic pickup is no longer assigned to you.'];
        } elseif ($transparent === false || $colored === false || $transparent < 0 || $colored < 0
            || $transparent > 1600 || $colored > 1600 || ($transparent + $colored) < 1) {
            $flash = ['type' => 'error', 'message' => 'Correct the bottle counts first. At least one visible bottle is required to award points.'];
        } elseif ($weightInput !== '' && (!is_numeric($weightInput) || (float)$weightInput <= 0 || (float)$weightInput > 10000)) {
            $flash = ['type' => 'error', 'message' => 'If provided, collected weight must be greater than 0 kg.'];
        } else {
            try {
                $pdo->beginTransaction();
                $pickupStmt = $pdo->prepare("SELECT id,user_id FROM pickups WHERE id=? AND agency_id=?
                                             AND category='Plastic' AND status='assigned' FOR UPDATE");
                $pickupStmt->execute([$pickupId, $agencyId]);
                $pickupData = $pickupStmt->fetch();
                $reviewStmt = $pdo->prepare("SELECT id FROM plastic_detection_reviews WHERE id=? AND pickup_id=?
                                             AND user_id=? AND agency_id=? AND status='pending' FOR UPDATE");
                if ($pickupData) {
                    $reviewStmt->execute([$reviewId, $pickupId, (int)$pickupData['user_id'], $agencyId]);
                }
                if (!$pickupData || !$reviewStmt->fetch()) {
                    throw new RuntimeException('This photo review has already been handled or the pickup is no longer active.');
                }
                $points = ($transparent * 5) + ($colored * 3);
                $updateReview = $pdo->prepare("UPDATE plastic_detection_reviews SET transparent_count=?,colored_count=?,
                                               points_awarded=?,status='confirmed',confirmed_at=NOW()
                                               WHERE id=? AND status='pending'");
                $updateReview->execute([$transparent, $colored, $points, $reviewId]);
                if ($updateReview->rowCount() !== 1) {
                    throw new RuntimeException('This photo review has already been handled.');
                }
                $weight = $weightInput === '' ? null : (float)$weightInput;
                $updatePickup = $pdo->prepare("UPDATE pickups SET status='completed',completed_at=NOW(),
                                               estimated_weight=COALESCE(?,estimated_weight)
                                               WHERE id=? AND agency_id=? AND status='assigned'");
                $updatePickup->execute([$weight, $pickupId, $agencyId]);
                if ($updatePickup->rowCount() !== 1) {
                    throw new RuntimeException('The pickup was completed by another request. No duplicate points were added.');
                }
                $pdo->prepare("INSERT INTO rewards (user_id,total_points,lifetime_points) VALUES (?,?,?)
                               ON DUPLICATE KEY UPDATE total_points=total_points+VALUES(total_points),
                               lifetime_points=lifetime_points+VALUES(lifetime_points)")
                    ->execute([(int)$pickupData['user_id'], $points, $points]);
                try {
                    $cache = $pdo->prepare('DELETE FROM user_rank_cache WHERE user_id=?');
                    $cache->execute([(int)$pickupData['user_id']]);
                } catch (Throwable $_) {}
                $pdo->commit();
                $flash = ['type' => 'success', 'message' => "Pickup #$pickupId confirmed: $transparent transparent + $colored colored bottle(s) = $points points added to the user's rewards."];
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $flash = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'Could not confirm this pickup. Please try again.'];
                if (!$e instanceof RuntimeException) error_log('[Plastic point award] ' . $e->getMessage());
            }
        }
    } elseif (isset($_POST['mark_collected'])) {
        $pickupId = (int)($_POST['pickup_id'] ?? 0);
        $weight = (float)($_POST['actual_weight'] ?? 0);
        $stmt = $pdo->prepare("SELECT id,user_id,category,task_type,order_id FROM pickups
                               WHERE id=? AND agency_id=? AND status='assigned' LIMIT 1");
        $stmt->execute([$pickupId, $agencyId]);
        $pickup = $stmt->fetch();
        if (!$pickup) {
            $flash = ['type' => 'error', 'message' => 'That task is no longer assigned to you.'];
        } elseif (strtolower((string)$pickup['category']) === 'plastic' && ($pickup['task_type'] ?? '') !== 'delivery') {
            $flash = ['type' => 'error', 'message' => 'Plastic pickups now require a bottle photo review. Use the photo analyzer on the pickup card.'];
        } elseif (($pickup['task_type'] ?? '') !== 'delivery' && $weight <= 0) {
            $flash = ['type' => 'error', 'message' => 'Enter the collected weight before completing this task.'];
        } else {
            $pdo->beginTransaction();
            try {
                $update = $pdo->prepare("UPDATE pickups SET status='completed',completed_at=NOW(), estimated_weight=CASE WHEN ? > 0 THEN ? ELSE estimated_weight END
                                         WHERE id=? AND agency_id=? AND status='assigned'");
                $update->execute([$weight, $weight, $pickupId, $agencyId]);
                if ($update->rowCount() !== 1) throw new RuntimeException('This task has already been completed.');
                if (($pickup['task_type'] ?? '') === 'delivery') {
                    if (empty($pickup['order_id'])) throw new RuntimeException('Ask an administrator to link this older delivery to its exact order first.');
                    $orderUpdate = $pdo->prepare("UPDATE orders SET status='delivered',delivered_at=NOW() WHERE id=? AND user_id=? AND agency_id=? AND status='assigned'");
                    $orderUpdate->execute([(int)$pickup['order_id'], (int)$pickup['user_id'], $agencyId]);
                    if ($orderUpdate->rowCount() !== 1) throw new RuntimeException('The linked order is no longer assigned.');
                } else {
                    $rate = match($pickup['category']) {
                        'Paper' => POINTS_PAPER,
                        'Metal' => POINTS_METAL,
                        default => 5,
                    };
                    $earnedPoints = (int)round($rate * $weight);
                    $pdo->prepare("INSERT INTO rewards (user_id,total_points,lifetime_points) VALUES (?,?,?)
                                   ON DUPLICATE KEY UPDATE total_points=total_points+VALUES(total_points),
                                   lifetime_points=lifetime_points+VALUES(lifetime_points)")
                        ->execute([(int)$pickup['user_id'], $earnedPoints, $earnedPoints]);
                }
                $pdo->commit();
                $flash = ['type' => 'success', 'message' => "Task #$pickupId marked complete."];
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $flash = ['type' => 'error', 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'Could not complete this task.'];
            }
        }
    }
}

// ---- Fetch assigned pickups ----
$tasksPerPage = 6;
$countAssigned = $pdo->prepare("SELECT COUNT(*) FROM pickups p JOIN users u ON u.id=p.user_id WHERE p.agency_id=? AND p.status='assigned'");
$countAssigned->execute([$agencyId]);
$totalAssigned = (int)$countAssigned->fetchColumn();
$taskPageCount = max(1, (int)ceil($totalAssigned / $tasksPerPage));
$taskPage = min($requestedTaskPage, $taskPageCount);
$taskOffset = ($taskPage - 1) * $tasksPerPage;
$assigned = $pdo->prepare(
    "SELECT 
    p.*,
    u.name as user_name,
    COALESCE(p.pickup_address, u.address) AS address,
    COALESCE(p.pickup_phone, u.phone) AS phone,
    o.product_id,
    pr.name AS product_name,
    dr.id AS bottle_review_id,
    dr.preview_path AS bottle_preview_path,
    dr.detections_json AS bottle_detections_json,
    dr.transparent_count AS bottle_transparent_count,
    dr.colored_count AS bottle_colored_count
    FROM pickups p

    JOIN users u 
        ON u.id = p.user_id

    LEFT JOIN orders o
        ON o.id = p.order_id AND p.task_type = 'delivery'

    LEFT JOIN products pr
        ON pr.id = o.product_id

    LEFT JOIN plastic_detection_reviews dr
        ON dr.id = (
            SELECT r.id FROM plastic_detection_reviews r
            WHERE r.pickup_id = p.id AND r.status = 'pending'
            ORDER BY r.id DESC LIMIT 1
        )

    WHERE p.agency_id = ?
    AND p.status = 'assigned'

    ORDER BY p.created_at DESC,p.id DESC LIMIT ? OFFSET ?"
);
$assigned->bindValue(1, $agencyId, PDO::PARAM_INT);
$assigned->bindValue(2, $tasksPerPage, PDO::PARAM_INT);
$assigned->bindValue(3, $taskOffset, PDO::PARAM_INT);
$assigned->execute();
$tasks = $assigned->fetchAll();
foreach ($tasks as &$task) {
    $task['bottle_photos'] = [];
    if (!empty($task['bottle_review_id'])) {
        $photoStmt = $pdo->prepare('SELECT id,transparent_count,colored_count FROM plastic_detection_review_photos WHERE review_id=? ORDER BY id');
        $photoStmt->execute([(int)$task['bottle_review_id']]);
        $task['bottle_photos'] = $photoStmt->fetchAll();
    }
}
unset($task);

if (isset($_SESSION['task_flash'])) {
    $flash = $_SESSION['task_flash'];
    unset($_SESSION['task_flash']);
}
require __DIR__ . '/includes/agency_tasks_view.php';
