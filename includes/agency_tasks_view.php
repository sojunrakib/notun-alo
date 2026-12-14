<?php
// Rendered by agency.php after authentication and task loading.
if (!isset($tasks, $agencyId, $csrfToken)) { http_response_code(404); exit; }
?>
<!DOCTYPE html>
<html lang="<?= ($_SESSION['lang'] ?? 'en') === 'bn' ? 'bn' : 'en' ?>">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agency Portal — Notun Alo</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/agency.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body class="agency-portal">
<?php include __DIR__ . '/navbar.php'; ?>
<main class="main-content"><div class="container agent-container">
    <?php if ($flash): ?><div class="alert alert-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
    <header class="page-header agent-page-header">
        <div><p class="agent-eyebrow">YOUR DAILY WORKSPACE</p><h1 class="page-title"><?= $lang['agency_portal'] ?? 'Agency Portal' ?></h1>
        <p class="page-sub">Welcome, <?= e($_SESSION['name'] ?? 'Agent') ?>. Your assigned pickups and deliveries, all in one place.</p></div>
        <div class="agent-task-total"><strong><?= en2bn($totalAssigned) ?></strong><span>Assigned tasks</span></div>
    </header>
    <section class="agent-workspace" aria-labelledby="assigned-heading">
        <div class="agent-section-heading"><div><h2 id="assigned-heading"><?= $lang['assigned_tasks'] ?? 'Assigned tasks' ?></h2>
            <p><?= $totalAssigned ? 'Showing ' . ($taskOffset + 1) . '–' . min($taskOffset + $tasksPerPage, $totalAssigned) . ' of ' . $totalAssigned . ' tasks' : 'Your next tasks will appear here.' ?></p></div>
            <span class="agent-page-chip">Page <?= $taskPage ?> of <?= $taskPageCount ?></span>
        </div>
        <?php if (!$tasks): ?><div class="card empty-state"><p class="empty-icon">✓</p><h3>All caught up</h3><p>No pending tasks assigned to you.</p></div>
        <?php else: ?>
        <div class="agent-task-grid">
        <?php foreach ($tasks as $t):
            $isDelivery = ($t['task_type'] ?? '') === 'delivery';
            $isPlastic = !$isDelivery && strtolower((string)$t['category']) === 'plastic';
            $pickupId = (int)$t['id'];
            $taskName = $isDelivery ? 'delivery' : 'pickup';
            $note = trim((string)($t['notes'] ?? $t['note'] ?? ''));
        ?>
            <article class="agent-task" aria-labelledby="task-title-<?= $pickupId ?>">
                <header class="agent-task__header">
                    <span class="agent-type <?= $isDelivery ? 'agent-type--delivery' : '' ?>"><i class="fa-solid <?= $isDelivery ? 'fa-box' : 'fa-recycle' ?>" aria-hidden="true"></i> <?= $isDelivery ? 'Delivery' : 'Pickup' ?></span>
                    <span class="agent-task-id">#<?= $pickupId ?><?= $isDelivery && !empty($t['order_id']) ? ' · Order #' . (int)$t['order_id'] : '' ?></span>
                </header>
                <div class="agent-task__content">
                    <div class="agent-task__info">
                        <h3 id="task-title-<?= $pickupId ?>"><?= e($t['user_name']) ?></h3>
                        <a class="agent-phone" href="<?= !empty($t['phone']) ? 'tel:' . e((string)$t['phone']) : '#' ?>"><i class="fa-solid fa-phone" aria-hidden="true"></i> <?= e((string)($t['phone'] ?: 'Phone not provided')) ?></a>
                        <p class="agent-address"><i class="fa-solid fa-location-dot" aria-hidden="true"></i><span><?= e((string)($t['address'] ?: 'Address not provided')) ?></span></p>
                        <dl class="agent-facts">
                            <div><dt><?= $isDelivery ? 'Product' : 'Material' ?></dt><dd><?= e((string)($isDelivery ? ($t['product_name'] ?: $t['category']) : $t['category'])) ?><?php if (!$isDelivery && !empty($t['subcategory'])): ?><small><?= e($t['subcategory']) ?></small><?php endif; ?></dd></div>
                            <div><dt>Scheduled</dt><dd><?= e(pickupDateLabel($t)) ?><br><?= e(pickupWindowLabel($t)) ?></dd></div>
                            <?php if (!$isDelivery): ?><div><dt>Estimated weight</dt><dd><?= en2bn(number_format((float)$t['estimated_weight'], 1)) ?> kg</dd></div><?php endif; ?>
                        </dl>
                        <?php if ($note !== ''): ?><div class="agent-note"><strong>Note</strong><p><?= nl2br(e($note)) ?></p></div><?php endif; ?>
                    </div>
                    <div class="agent-task__actions">
                    <?php if ($isPlastic): ?>
                        <?php if (!empty($t['bottle_review_id'])): ?>
                        <div class="plastic-review">
                            <div class="agent-action-heading"><h4>Review bottle detection</h4><span><?= max(1, count($t['bottle_photos'])) ?> photo<?= count($t['bottle_photos']) > 1 ? 's' : '' ?></span></div>
                            <p class="agent-hint">Check every photo and correct the total counts before confirming.</p>
                            <div class="plastic-review__gallery" tabindex="0" aria-label="Detection photos. Scroll sideways to review all photos.">
                            <?php $photos = $t['bottle_photos'] ?: [['id'=>null,'transparent_count'=>$t['bottle_transparent_count'],'colored_count'=>$t['bottle_colored_count']]];
                            foreach ($photos as $index=>$photo): $photoUrl = $photo['id'] ? 'plastic_review_image.php?photo_id=' . (int)$photo['id'] : 'plastic_review_image.php?review_id=' . (int)$t['bottle_review_id']; ?>
                                <figure>
                                    <button type="button" class="agent-photo-button" data-photo-src="<?= e($photoUrl) ?>" aria-label="Enlarge detection photo <?= $index+1 ?> for pickup <?= $pickupId ?>">
                                        <img class="plastic-review__preview" src="<?= e($photoUrl) ?>" alt="Detected bottles, photo <?= $index+1 ?>" loading="lazy">
                                        <span><i class="fa-solid fa-expand" aria-hidden="true"></i> Enlarge</span>
                                    </button>
                                    <figcaption>Photo <?= $index+1 ?>/<?= count($photos) ?> · <?= (int)$photo['transparent_count'] ?> clear · <?= (int)$photo['colored_count'] ?> colored</figcaption>
                                </figure>
                            <?php endforeach; ?>
                            </div>
                            <form method="POST" class="collect-form plastic-review__form agent-form">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="pickup_id" value="<?= $pickupId ?>"><input type="hidden" name="review_id" value="<?= (int)$t['bottle_review_id'] ?>">
                                <div class="plastic-counts">
                                    <label>Transparent <small>5 points each</small><input type="number" name="transparent_count" min="0" max="1600" required value="<?= (int)$t['bottle_transparent_count'] ?>"></label>
                                    <label>Colored <small>3 points each</small><input type="number" name="colored_count" min="0" max="1600" required value="<?= (int)$t['bottle_colored_count'] ?>"></label>
                                </div>
                                <div class="plastic-points-preview" data-points-preview><span>Customer reward</span><strong><?= (int)$t['bottle_transparent_count']*5+(int)$t['bottle_colored_count']*3 ?> points</strong></div>
                                <label>Collected weight <small>kg · optional</small><input type="number" name="actual_weight" min="0.1" max="10000" step="0.1" placeholder="Keep estimated weight"></label>
                                <button class="btn btn-primary" type="submit" name="confirm_plastic_points">Confirm counts &amp; award points</button>
                                <button class="agent-retake" type="submit" name="retake_plastic_photo" formnovalidate><i class="fa-solid fa-rotate-right" aria-hidden="true"></i> Retake photos</button>
                            </form>
                        </div>
                        <?php else: ?>
                        <form method="POST" enctype="multipart/form-data" class="collect-form plastic-upload-form agent-form">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="pickup_id" value="<?= $pickupId ?>">
                            <h4>Plastic bottle detection</h4><p class="agent-hint">Upload clear bottle photos, then review the detected counts.</p>
                            <label class="agent-upload"><span><i class="fa-solid fa-camera" aria-hidden="true"></i> Choose bottle photos</span><input type="file" name="plastic_photos[]" accept="image/jpeg,image/png,image/webp" multiple required><small>Up to 8 photos · 5 MB each</small></label>
                            <div class="agent-selected-photos" aria-live="polite"></div>
                            <button class="btn btn-primary" type="submit" name="analyze_plastic_photo"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Analyze bottles</button>
                        </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <form method="POST" class="collect-form agent-form">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="pickup_id" value="<?= $pickupId ?>">
                            <?php if (!$isDelivery): ?><label>Collected weight <small>kg · required</small><input type="number" name="actual_weight" step="0.1" min="0.1" placeholder="Enter actual weight" required></label><p class="agent-hint">Confirm the weight after collecting the material.</p><?php else: ?><p class="agent-hint">Confirm delivery after handing the parcel to the customer.</p><?php endif; ?>
                            <button class="btn btn-primary" type="submit" name="mark_collected"><i class="fa-solid fa-check" aria-hidden="true"></i> <?= $isDelivery ? 'Mark as delivered' : 'Mark as collected' ?></button>
                        </form>
                    <?php endif; ?>
                    </div>
                </div>
                <details class="agent-cancel">
                    <summary><span><i class="fa-solid fa-ban" aria-hidden="true"></i> Cancel <?= $taskName ?></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
                    <form method="POST" class="cancellation-form agent-form">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="pickup_id" value="<?= $pickupId ?>">
                        <label>Cancellation reason <small>required</small><select name="reason_code" required><option value="">Select a reason</option><?php foreach (cancellationReasons() as $code=>$label): ?><option value="<?= e($code) ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
                        <label>Additional details <small data-details-hint>optional · required for Other</small><textarea name="reason_details" maxlength="500" rows="2" placeholder="Briefly explain what happened"></textarea></label>
                        <p class="agent-hint">The task will close and your reason will be saved.</p>
                        <button class="btn agent-cancel-submit" type="submit" name="cancel_task">Confirm cancellation</button>
                    </form>
                </details>
            </article>
        <?php endforeach; ?>
        </div>
        <?php if ($taskPageCount > 1): ?>
        <nav class="agent-pagination" aria-label="Assigned task pages">
            <?php if ($taskPage > 1): ?><a href="agency.php?page=<?= $taskPage-1 ?>" class="btn agent-page-button" rel="prev">← Previous</a><?php else: ?><span class="btn agent-page-button" aria-disabled="true">← Previous</span><?php endif; ?>
            <span>Page <strong><?= $taskPage ?></strong> of <?= $taskPageCount ?></span>
            <?php if ($taskPage < $taskPageCount): ?><a href="agency.php?page=<?= $taskPage+1 ?>" class="btn agent-page-button" rel="next">Next →</a><?php else: ?><span class="btn agent-page-button" aria-disabled="true">Next →</span><?php endif; ?>
        </nav>
        <?php endif; endif; ?>
    </section>
    <footer class="agent-history"><a href="agency_completed.php"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> <?= $lang['view_all_completed'] ?? 'View completed tasks' ?></a></footer>
</div></main>
<dialog class="agent-photo-dialog" aria-labelledby="photo-dialog-heading"><div><h2 id="photo-dialog-heading">Detection photo</h2><button type="button" class="agent-dialog-close" aria-label="Close photo">✕</button></div><img alt="Enlarged bottle detection preview"></dialog>
<script src="assets/js/agency.js"></script>
</body></html>
