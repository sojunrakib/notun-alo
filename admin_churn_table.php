<?php
require_once 'includes/config.php';
requireLogin();

$currentLang = $_SESSION['lang'] ?? 'en';
$t = function($en, $bn) use ($currentLang) {
    return $currentLang === 'bn' ? $bn : $en;
};

global $pdo;
$currentUser = getCurrentUser($pdo);
if (!$currentUser || ($currentUser['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access denied.');
}

$message = '';
$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bonus_user_id'])
    && hash_equals($csrfToken, (string)($_POST['csrf_token'] ?? ''))) {
    $bonusUserId = (int) $_POST['bonus_user_id'];

    $stmt = $pdo->prepare("
        INSERT INTO rewards (user_id, total_points)
        VALUES (?, 50)
        ON DUPLICATE KEY UPDATE total_points = total_points + 50
    ");
    $stmt->execute([$bonusUserId]);
    $message = '50 bonus points sent successfully.';
}

$churnUsers = refreshChurnScores($pdo);
$scoreCount = count($churnUsers);
function churnBadgeClass(string $risk): string {
    return match ($risk) { 'high'=>'badge-red', 'medium'=>'badge-orange', default=>'badge-green' };
}
?>

<style>
.churn-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 16px;
}
.churn-table th,
.churn-table td {
    padding: 12px;
    border-bottom: 1px solid #e5e7eb;
    text-align: left;
}
.churn-badge {
    display: inline-block;
    min-width: 72px;
    padding: 4px 8px;
    border-radius: 6px;
    color: #111827;
    font-weight: 700;
    text-align: center;
}
.badge-red {
    background: #fecaca;
    color: #991b1b;
}
.badge-orange {
    background: #ffedd5;
    color: #9a3412;
}
.badge-green {
    background: #dcfce7;
    color: #166534;
}
.bonus-button {
    border: 0;
    border-radius: 6px;
    padding: 8px 12px;
    background: #15803d;
    color: #ffffff;
    cursor: pointer;
    font-weight: 700;
}
.bonus-message {
    margin-top: 12px;
    color: #166534;
    font-weight: 700;
}
</style>

<?php if ($message): ?>
    <div class="bonus-message"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: 1rem; flex-wrap: wrap;">
    <div>
        <h2 style="margin: 0; color: var(--green-dark);"><?= $t('Churn Risk Monitor', 'চার্ন রিস্ক মনিটর') ?></h2>
        <p style="margin: 0.35rem 0 0; color: var(--text-muted);"><?= $t('Based on the latest login or activity: green under 6 months, orange from 6 months to 1 year, red over 1 year.', 'সর্বশেষ লগইন বা কার্যক্রম অনুযায়ী: ৬ মাসের কম হলে সবুজ, ৬ মাস থেকে ১ বছর হলে কমলা, ১ বছরের বেশি হলে লাল।') ?></p>
    </div>
    <div style="display:flex; align-items:center; gap:0.75rem; flex-wrap:wrap;">
        <!-- Risk filter -->
        <select id="riskFilter" class="filter-select" onchange="applyChurnFilters()" title="<?= $t('Filter by risk level', 'ঝুঁকির মাত্রা অনুযায়ী ফিল্টার') ?>">
            <option value="">⚠️ <?= $t('All Risk Levels', 'সব ঝুঁকির মাত্রা') ?></option>
            <option value="high">🔴 <?= $t('High — over 1 year inactive', 'উচ্চ — ১ বছরের বেশি নিষ্ক্রিয়') ?></option>
            <option value="medium">🟠 <?= $t('Medium — 6 months to 1 year inactive', 'মাঝারি — ৬ মাস থেকে ১ বছর নিষ্ক্রিয়') ?></option>
            <option value="low">🟢 <?= $t('Healthy — active within 6 months', 'সুস্থ — গত ৬ মাসে সক্রিয়') ?></option>
        </select>
        <div class="table-search-wrap">
            <span class="table-search-icon">🔍</span>
            <input
                type="text"
                id="churnSearch"
                class="table-search-input"
                placeholder="<?= $t('Search name or email...', 'নাম বা ইমেইল অনুসন্ধান...') ?>"
                oninput="applyChurnFilters()"
                autocomplete="off"
            >
        </div>
        <div style="font-weight: 700; color: var(--text-muted); white-space:nowrap;"><?= (int) $scoreCount ?> <?= $t('scored users', 'স্কোরকৃত ব্যবহারকারী') ?></div>
    </div>
</div>

<table class="churn-table" id="churnTable">
    <thead>
        <tr>
            <th><?= $t('Name', 'নাম') ?></th>
            <th><?= $t('Email', 'ইমেইল') ?></th>
            <th><?= $t('Last Activity', 'সর্বশেষ কার্যক্রম') ?></th>
            <th><?= $t('Days Inactive', 'নিষ্ক্রিয় দিন') ?></th>
            <th><?= $t('Churn Score', 'চার্ন স্কোর') ?></th>
            <th><?= $t('Risk Level', 'ঝুঁকির মাত্রা') ?></th>
            <th><?= $t('Action', 'পদক্ষেপ') ?></th>
        </tr>
    </thead>
    <tbody>
        <?php if (!$churnUsers): ?>
            <tr>
                <td colspan="7"><?= $t('No customer accounts found.', 'কোনো ব্যবহারকারী পাওয়া যায়নি।') ?></td>
            </tr>
        <?php endif; ?>

        <?php foreach ($churnUsers as $user): ?>
            <?php
                $score = (float) $user['churn_score'];
                $scorePercent = round($score * 100);
            ?>
            <tr data-risk="<?= e($user['risk_label']) ?>">
                <td><?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($user['email'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= e($user['last_activity']) ?></td>
                <td><?= (int) $user['days_inactive'] ?></td>
                <td>
                    <span class="churn-badge <?= churnBadgeClass($user['risk_label']) ?>" title="Inactivity score: higher means longer without activity">
                        <?= $scorePercent ?>%
                    </span>
                </td>
                <td><span class="churn-badge <?= churnBadgeClass($user['risk_label']) ?>"><?= e(match ($user['risk_label']) {
                    'high'=>$t('High','উচ্চ'), 'medium'=>$t('Needs attention','নজর দেওয়া প্রয়োজন'), default=>$t('Healthy','সুস্থ')
                }) ?></span></td>
                <td>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="bonus_user_id" value="<?= (int) $user['id'] ?>">
                        <button class="bonus-button" type="submit"><?= $t('Send 50 Bonus Points', '৫০ বোনাস পয়েন্ট পাঠান') ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<script>
function applyChurnFilters() {
    const q    = document.getElementById('churnSearch').value.trim().toLowerCase();
    const risk = document.getElementById('riskFilter').value;
    document.querySelectorAll('#churnTable tbody tr').forEach(row => {
        const textOk = !q || row.textContent.toLowerCase().includes(q);
        const riskOk = !risk || row.dataset.risk === risk;
        row.style.display = (textOk && riskOk) ? '' : 'none';
    });
}
</script>
<style>
.filter-select {
    padding: 0.45rem 0.75rem;
    border-radius: 10px;
    border: 1.5px solid #d1fae5;
    background: #f0fdf4;
    color: #15803d;
    font-size: 0.88rem; font-weight: 600;
    cursor: pointer; outline: none;
    transition: border-color 0.22s, box-shadow 0.22s;
    font-family: inherit;
}
.filter-select:focus { border-color: #22c55e; box-shadow: 0 0 0 3px rgba(34,197,94,.14); }
body.dark-mode .filter-select { background: #132314; border-color: #2d4a2e; color: #4ade80; }
body.dark-mode .filter-select:focus { border-color: #22c55e; background: #1a2e1b; }
body.dark-mode .churn-table th,
body.dark-mode .churn-table td {
    border-color: #2a3a2a;
}
body.dark-mode .bonus-button {
    background: #166534;
}
body.dark-mode .badge-red {
    background: #3b1a1a;
    color: #fca5a5;
}
body.dark-mode .badge-orange {
    background: #3b2e1a;
    color: #fde68a;
}
body.dark-mode .badge-green {
    background: #1a3b1a;
    color: #86efac;
}
</style>
