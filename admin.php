<?php
// ============================================
// admin.php - Admin Dashboard
// Notun Alo (New Light) Recycling Platform
// ============================================
require_once 'includes/config.php';
requireRole('admin');
require_once 'includes/workflow_stats.php';

$flash = null;

// ---- Stats ----
$workflowStats = getAdminWorkflowStats($pdo);
$totalOrders = $workflowStats['orders']['total'];
$totalCancelled = $workflowStats['pickups']['cancelled'] + $workflowStats['orders']['cancelled'];
$totalPending = $workflowStats['pickups']['pending'] + $workflowStats['pickups']['assigned']
    + $workflowStats['orders']['pending'] + $workflowStats['orders']['confirmed'] + $workflowStats['orders']['assigned'];
$totalCompleted = $workflowStats['pickups']['completed'] + $workflowStats['orders']['delivered'];
$totalWaste    = $pdo->query("SELECT COALESCE(SUM(estimated_weight),0) as tw FROM pickups WHERE status='completed' AND COALESCE(task_type,'pickup') <> 'delivery'")->fetch()['tw'];
$wasteByCategory = array_fill_keys(['Paper', 'Plastic', 'Metal'], 0.0);
$categoryTotals = $pdo->query("SELECT category, COALESCE(SUM(estimated_weight),0) AS weight FROM pickups WHERE status='completed' AND COALESCE(task_type,'pickup') <> 'delivery' GROUP BY category")->fetchAll();
foreach ($categoryTotals as $categoryTotal) {
    $category = ucfirst(strtolower(trim((string)$categoryTotal['category'])));
    if (array_key_exists($category, $wasteByCategory)) {
        $wasteByCategory[$category] += (float)$categoryTotal['weight'];
    }
}
$totalPickups  = $workflowStats['pickups']['total'];
$totalUsers    = $pdo->query("SELECT COUNT(*) as cnt FROM users WHERE role='user'")->fetch()['cnt'];
$totalProducts = $pdo->query("SELECT COUNT(*) as cnt FROM products")->fetch()['cnt'];

// ---- Agencies ----
$agencies = $pdo->query("SELECT id, name FROM users WHERE role='agency' ORDER BY name")->fetchAll();

// ---- Top 10 Leaderboard ----
$stmt = $pdo->prepare("
    SELECT u.name, u.email, u.picture_url, r.lifetime_points
    FROM users u
    JOIN rewards r ON u.id = r.user_id
    WHERE u.role = 'user'
    ORDER BY r.lifetime_points DESC
    LIMIT 10
");
$stmt->execute();
$topRecyclers = $stmt->fetchAll();

// ---- Email Search ----
$searchResults = [];
$searchTerm = trim((string)($_GET['search'] ?? ''));
if ($searchTerm !== '') {
    $searchStmt = $pdo->prepare("
        SELECT u.name, u.email, u.picture_url, r.lifetime_points
        FROM users u
        JOIN rewards r ON u.id = r.user_id
        WHERE u.role = 'user'
          AND u.email LIKE ?
        ORDER BY r.lifetime_points DESC
    ");
    $searchStmt->execute(["%{$searchTerm}%"]);
    $searchResults = $searchStmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard — Notun Alo</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/leaderboard.css">
    <link rel="stylesheet" href="assets/css/sortable-table.css">
    <style>
        .dashboard-summary .stat-card { min-width:0;min-height:212px;align-items:flex-start; }
        .dashboard-summary .stat-card__body { min-width:0; }
        .dashboard-summary .stat-card__label { min-height:2.8em; }
        .dashboard-summary .stat-card__value { font-size:3rem;font-weight:700;line-height:1.1;letter-spacing:-.025em;margin-top:8px;font-variant-numeric:lining-nums tabular-nums; }
        .dashboard-summary [data-summary="waste"] .stat-card__value { font-size:2.15rem;white-space:nowrap; }
        .dashboard-summary__unit { font-size:.85rem;letter-spacing:0;margin-left:4px; }
        .dashboard-summary [data-summary="waste"] { display:grid;grid-template-columns:auto minmax(0,1fr);align-content:start;column-gap:1rem;row-gap:12px; }
        .waste-breakdown { grid-column:1 / -1;min-width:0;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0;margin:0;padding-top:10px;border-top:1px solid var(--border);font-family:var(--font-body); }
        .waste-breakdown > div { min-width:0;text-align:center;padding:0 4px; }
        .waste-breakdown > div + div { border-left:1px solid var(--border); }
        .waste-breakdown dt { font-size:.65rem;font-weight:500;color:var(--text-mid);line-height:1.4; }
        .waste-breakdown dd { margin:3px 0 0;font-size:.75rem;font-weight:600;color:var(--text);font-variant-numeric:tabular-nums;line-height:1.4; }
        .waste-breakdown dd span { font-size:.65rem;font-weight:400; }
        @media(max-width:1100px) {
            .dashboard-summary .stat-card__value { font-size:2.65rem; }
            .dashboard-summary [data-summary="waste"] .stat-card__value { font-size:1.9rem; }
        }
        .dashboard-summary__detail { font-size:.75rem;margin-top:8px;color:var(--text-mid); }
        .dashboard-summary__explanation { color:var(--text-mid);font-size:.8rem;margin:-4px 0 28px;line-height:1.7; }
        .dashboard-summary__explanation>span { display:block;color:var(--text-muted); }
    </style>

    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
</head>
<body>

<?php include 'includes/navbar.php'; ?>

<main class="main-content">
    <div class="container">

        <div class="page-header">
            <div>
                <h1 class="page-title" data-reveal><?= $lang['hello'] ?? 'Hello' ?>, <?= e(explode(' ', $_SESSION['name'] ?? 'Admin')[0]) ?> 👋</h1>
                <p class="page-sub"><?= $lang['platform_stats'] ?? 'Overview of platform statistics' ?></p>
            </div>
        </div>

        <?php
        $bn = ($_SESSION['lang'] ?? 'en') === 'bn';
        $pendingPickups = $workflowStats['pickups']['pending'] + $workflowStats['pickups']['assigned'];
        $pendingOrders = $workflowStats['orders']['pending'] + $workflowStats['orders']['confirmed'] + $workflowStats['orders']['assigned'];
        $breakdown = static fn(int $pickups, int $orders): string => en2bn(number_format($pickups)) . ($bn ? ' পিকআপ · ' : ' pickups · ') . en2bn(number_format($orders)) . ($bn ? ' অর্ডার' : ' orders');
        $summaryCards = [
            ['waste','green','fa-scale-balanced',$lang['total_waste_collected'] ?? 'Total Waste Collected',en2bn(number_format((float)$totalWaste, 1)),''],
            ['users','gold','fa-users',$lang['registered_users'] ?? 'Registered Users',en2bn(number_format((int)$totalUsers)),''],
            ['products','purple','fa-bag-shopping',$lang['products_in_shop'] ?? 'Products in Shop',en2bn(number_format((int)$totalProducts)),''],
            ['pickups','teal','fa-truck-fast',$bn ? 'মোট পিকআপ অনুরোধ' : 'Total Pickup Requests',en2bn(number_format($totalPickups)),$bn ? 'সব সংগ্রহের অনুরোধ' : 'All collection requests'],
            ['orders','teal','fa-box-open',$bn ? 'মোট অর্ডার' : 'Total Orders',en2bn(number_format($totalOrders)),$bn ? 'দোকানের সব অর্ডার' : 'All shop purchases'],
            ['pending','gold','fa-hourglass-half',$bn ? 'মোট অপেক্ষমাণ' : 'Total Pending',en2bn(number_format($totalPending)),$breakdown($pendingPickups,$pendingOrders)],
            ['completed','green','fa-circle-check',$bn ? 'মোট সম্পন্ন' : 'Total Completed',en2bn(number_format($totalCompleted)),$breakdown($workflowStats['pickups']['completed'],$workflowStats['orders']['delivered'])],
            ['cancelled','purple','fa-ban',$bn ? 'মোট বাতিল' : 'Total Cancelled',en2bn(number_format($totalCancelled)),$breakdown($workflowStats['pickups']['cancelled'],$workflowStats['orders']['cancelled'])],
        ];
        ?>
        <div class="stats-grid stats-grid--4 dashboard-summary" aria-label="Order and request totals">
            <?php foreach ($summaryCards as [$key,$color,$icon,$label,$value,$detail]): ?>
            <div class="stat-card stat-card--<?= e($color) ?>" data-summary="<?= e($key) ?>">
                <div class="stat-card__icon"><i class="fa-solid <?= e($icon) ?>" aria-hidden="true"></i></div>
                <div class="stat-card__body">
                    <p class="stat-card__label"><?= e($label) ?></p>
                    <p class="stat-card__value"><?= e($value) ?><?php if ($key === 'waste'): ?><span class="dashboard-summary__unit">KG</span><?php endif; ?></p>
                    <?php if ($detail !== ''): ?><p class="dashboard-summary__detail"><?= e($detail) ?></p><?php endif; ?>
                </div>
                <?php if ($key === 'waste'): ?>
                <dl class="waste-breakdown" aria-label="<?= $bn ? 'বর্জ্যের ধরন অনুযায়ী পরিমাণ' : 'Waste collected by material' ?>">
                    <?php foreach ($wasteByCategory as $category => $weight): ?>
                    <div>
                        <dt><?= e($bn ? ['Paper' => 'কাগজ', 'Plastic' => 'প্লাস্টিক', 'Metal' => 'ধাতু'][$category] : $category) ?></dt>
                        <dd><?= e(en2bn(number_format($weight, 1))) ?> <span><?= $bn ? 'কেজি' : 'kg' ?></span></dd>
                    </div>
                    <?php endforeach; ?>
                </dl>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <p class="dashboard-summary__explanation">
            <?= $bn ? 'সব অনুরোধের হিসাব:' : 'All requests:' ?>
            <?= en2bn(number_format($totalPickups)) ?> <?= $bn ? 'পিকআপ' : 'pickups' ?> + <?= en2bn(number_format($totalOrders)) ?> <?= $bn ? 'অর্ডার' : 'orders' ?>
            = <?= en2bn(number_format($totalPending)) ?> <?= $bn ? 'অপেক্ষমাণ' : 'pending' ?> + <?= en2bn(number_format($totalCompleted)) ?> <?= $bn ? 'সম্পন্ন' : 'completed' ?> + <?= en2bn(number_format($totalCancelled)) ?> <?= $bn ? 'বাতিল' : 'cancelled' ?>.
            <span><?= $bn ? 'অপেক্ষমাণের মধ্যে নিশ্চিত ও বরাদ্দকৃত কাজ অন্তর্ভুক্ত।' : 'Pending includes confirmed and assigned tasks.' ?></span>
        </p>

        <!-- Documentation & Pitch Control (New) -->
        <div class="card" data-reveal style="margin-bottom: 2.5rem; padding: 2rem; border-radius: 20px; border-left: 6px solid #38bdf8; background: var(--bg-card);">
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 20px;">
                <div>
                    <h2 style="font-size: 1.5rem; margin-bottom: 0.5rem;">📄 YC-Style Documentation & Pitch</h2>
                    <p style="color: var(--text-muted); margin-bottom: 1rem;">Manage the live /docs endpoint, scheduling, and technical whitepaper.</p>
                    <a href="admin_docs.php" class="btn btn-primary" style="background: #38bdf8; border: none; padding: 0.8rem 1.5rem; color: #fff; font-weight: 600; text-decoration: none; border-radius: 8px;">Manage Documentation ↗</a>
                </div>
                <div style="background: rgba(56, 189, 248, 0.1); padding: 1.5rem; border-radius: 50%; font-size: 2rem;">🚀</div>
            </div>
        </div>

        <!-- Global Leaderboard (Top 10) -->
        <div class="leaderboard-card" data-reveal>
            <div class="leaderboard-header">
                <h2><?= $lang['top_recyclers'] ?? '🌟 Top Recyclers Leaderboard' ?></h2>
                <p><?= $lang['top_recyclers_hint'] ?? 'The best of Notun Alo' ?></p>
                <form method="GET" class="leaderboard-search">
                    <input
                        type="text"
                        name="search"
                        placeholder="<?= $lang['search_by_email'] ?? 'Search user by email...' ?>"
                        value="<?= e($searchTerm) ?>"
                    >
                    <button type="submit"><?= $lang['search'] ?? 'Search' ?></button>
                    <?php if ($searchTerm !== ''): ?>
                        <a href="admin.php" class="btn btn-outline" style="padding:.85rem 1.2rem;"><?= $lang['clear'] ?? 'Clear' ?></a>
                    <?php endif; ?>
                </form>
            </div>

            <div class="leaderboard-list">
                <?php if (empty($topRecyclers)): ?>
                    <div style="padding: 2rem; text-align: center; color: var(--text-muted);"><?= $lang['no_users_yet'] ?? 'No recyclers yet.' ?></div>
                <?php else: ?>
                    <?php
                    $medals     = ['gold', 'silver', 'bronze'];
                    $medalEmoji = ['🥇', '🥈', '🥉'];
                    foreach ($topRecyclers as $index => $userR):
                        $isTop3    = $index < 3;
                        $itemClass = $isTop3 ? 'leader-item leader-item--' . $medals[$index] : 'leader-item';
                        $avClass   = $isTop3 ? 'leader-avatar leader-avatar--' . $medals[$index] : 'leader-avatar';
                    ?>
                    <div class="<?= $itemClass ?>">
                        <div class="leader-left">
                            <?php if ($isTop3): ?>
                                <div class="leader-rank"><?= $medalEmoji[$index] ?></div>
                            <?php else: ?>
                                <div class="leader-rank leader-rank--num"><?= en2bn($index + 1) ?></div>
                            <?php endif; ?>

                            <div class="<?= $avClass ?>">
                                <?php if (!empty($userR['picture_url'])): ?>
                                    <img src="<?= e($userR['picture_url']) ?>" alt="Profile"
                                         onerror="this.outerHTML='<div class=\'leader-avatar__placeholder\'>👤</div>'">
                                <?php else: ?>
                                    <div class="leader-avatar__placeholder">👤</div>
                                <?php endif; ?>
                            </div>

                            <div class="leader-user">
                                <strong><?= e($userR['name']) ?></strong>
                                <span><?= e($userR['email'] ?? '') ?></span>
                            </div>
                        </div>

                        <div class="leader-points">
                            <?= en2bn(number_format($userR['lifetime_points'])) ?> <?= $lang['pts'] ?? 'pts' ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Search Results -->
        <?php if ($searchTerm !== ''): ?>
        <div class="leaderboard-card" data-reveal style="margin-bottom: 2rem;">
            <div class="leaderboard-header">
                <h2 style="font-size: 1.2rem;">🔍 <?= $lang['search_results'] ?? 'Search Results' ?></h2>
                <p><?= $lang['users_matching'] ?? 'Users matching email:' ?> <strong><?= e($searchTerm) ?></strong></p>
            </div>
            <div class="leaderboard-list">
                <?php if (empty($searchResults)): ?>
                    <div style="padding: 1.5rem; text-align: center; color: var(--text-muted);"><?= $lang['no_users_found'] ?? 'No users found for this email search.' ?></div>
                <?php else: ?>
                    <?php foreach ($searchResults as $srIdx => $userR): ?>
                    <div class="leader-item">
                        <div class="leader-left">
                            <div class="leader-rank leader-rank--num"><?= en2bn($srIdx + 1) ?></div>
                            <div class="leader-avatar">
                                <?php if (!empty($userR['picture_url'])): ?>
                                    <img src="<?= e($userR['picture_url']) ?>" alt="Profile"
                                         onerror="this.outerHTML='<div class=\'leader-avatar__placeholder\'>👤</div>'">
                                <?php else: ?>
                                    <div class="leader-avatar__placeholder">👤</div>
                                <?php endif; ?>
                            </div>
                            <div class="leader-user">
                                <strong><?= e($userR['name']) ?></strong>
                                <span><?= e($userR['email']) ?></span>
                            </div>
                        </div>
                        <div class="leader-points">
                            <?= en2bn(number_format($userR['lifetime_points'])) ?> <?= $lang['pts'] ?? 'pts' ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($flash)): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" style="margin-bottom: 2rem; border-radius: 12px;"><?= e($flash['message']) ?></div>
        <?php endif; ?>

        <!-- AI Churn Risk Monitor -->
        <div class="card" data-reveal style="margin-top: 2.5rem; margin-bottom: 2rem;">
            <?php include 'admin_churn_table.php'; ?>
        </div>

    </div>
</main>
</body>
</html>
