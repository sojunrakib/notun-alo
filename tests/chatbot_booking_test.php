<?php
require_once __DIR__ . '/../includes/chatbot_state.php';
require_once __DIR__ . '/../includes/pickup_schedule.php';
define('POINTS_PAPER', 15);
define('POINTS_METAL', 30);
date_default_timezone_set('Asia/Dhaka');
$checks = 0;
function check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    $checks++;
}
$now = new DateTimeImmutable('2026-10-16 23:59:00', new DateTimeZone('Asia/Dhaka'));
check(chatParseScheduleDate('tomorrow', $now) === '2026-10-17', 'Tomorrow uses Dhaka calendar');
check(chatParseScheduleDate('day after tomorrow', $now) === '2026-10-18', 'Longer relative date wins');
check(chatParseScheduleDate('পরশু', $now) === '2026-10-18', 'Bengali relative date');
check(chatParseScheduleDate('in 2 days', $now) === '2026-10-18', 'Relative day count');
check(chatParseScheduleDate('২০২৬-১০-১৭', $now) === '2026-10-17', 'Bengali digits');
check(chatParseScheduleDate('2027-02-30', $now) === null, 'Impossible date rejected');
check(chatParseScheduleDate('2026-10-16', $now) === null, 'Today rejected');
check(chatParseScheduleDate('tomorrow', new DateTimeImmutable('2026-10-16 20:00:00 UTC')) === '2026-10-18', 'UTC midnight boundary converted to Dhaka');
check(detectSchedulingIntent('Can I book a schedule for tomorrow?'), 'Conversational schedule intent');
check(detectSchedulingIntent('tomorrow'), 'Date-first request stays in local booking flow');
check(detectSchedulingIntent('I want to schedule'), 'Booking request without pickup keyword');
check((chatMergeScheduleDetails('1100 kg paper tomorrow', [])['weight'] ?? null) === null, 'Oversized weights not truncated');
check(chatParseScheduleWindow('at 10 am') === null, 'Exact time cannot silently become a range');
check(chatParseScheduleWindow('বিকালে')['window_start'] === '13:00', 'Bengali window');

// Explicit server DSN, without a database: tests create and remove only a unique
// temporary schema. They never load config.php or connect to the app database.
$dsn = getenv('BOOKING_TEST_DSN');
if (!$dsn || preg_match('/dbname\s*=/i', $dsn)) throw new RuntimeException('Set BOOKING_TEST_DSN to a MySQL server DSN without dbname for isolated integration tests.');
$pdo = new PDO($dsn, getenv('BOOKING_TEST_USER') ?: 'root', getenv('BOOKING_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$schema = 'codex_booking_test_' . bin2hex(random_bytes(6));
$pdo->exec("CREATE DATABASE `{$schema}` CHARACTER SET utf8mb4");
try {
    $pdo->exec("USE `{$schema}`");
    $pdo->exec("CREATE TABLE pickups (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, category VARCHAR(50), estimated_weight DECIMAL(8,2), status VARCHAR(20), schedule_date DATE, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    ensureChatbotStateTables($pdo);
    ensurePickupScheduleSchema($pdo);
    ensurePickupScheduleSchema($pdo);
    $reply = ''; $action = null;
    function turn(string $message, bool $bn = false): array {
        global $pdo, $reply, $action;
        $reply = ''; $action = null;
        check(chatStateHandleFlow($pdo, 42, 'test', $message, $bn, $reply, $action), 'Turn handled: ' . $message);
        return chatStateGet($pdo, 42, 'test') ?? [];
    }
    chatStateStartSchedule($pdo, 42, 'test', 'Schedule pickup', false, $reply, $action);
    check(chatStateGet($pdo,42,'test')['step'] === 'awaiting_date', 'Date first');
    $state = turn('tomorrow');
    check($state['step'] === 'awaiting_window' && $state['data']['date'] === date('Y-m-d', strtotime('+1 day')), 'Tomorrow retained');
    check(turn('morning')['step'] === 'awaiting_category', 'Window then material');
    check(turn('Paper')['step'] === 'awaiting_weight', 'Material then weight');
    check(turn('2027-01-05')['step'] === 'awaiting_weight', 'Date cannot be mistaken for weight');
    check(turn('1000 kg')['step'] === 'awaiting_weight', 'Out of bounds weight rejected');
    check(turn('5.9 kg')['step'] === 'awaiting_weight', 'Below 6 kg rejected');
    check(turn('6 kg')['step'] === 'awaiting_address', 'Exactly 6 kg accepted');
    check(turn('House 10, Road 5, Mirpur, Dhaka')['step'] === 'awaiting_phone', 'Address then phone');
    check(turn('123')['step'] === 'awaiting_phone', 'Invalid phone rejected');
    $state = turn('01712345678');
    check($state['step'] === 'confirming', 'Review required');
    check((int)$pdo->query('SELECT COUNT(*) FROM pickups')->fetchColumn() === 0, 'No save before confirmation');
    $state = turn('make it afternoon');
    check($state['data']['window_start'] === '13:00', 'Window correction retained');
    check(turn('maybe')['step'] === 'confirming', 'Unclear confirmation keeps draft');
    $confirmedData = $state['data'];
    check(chatSaveSchedule($pdo, 43, 'test', $confirmedData) === null, 'Another user cannot confirm this draft');
    check(chatSaveSchedule($pdo, 42, 'other', $confirmedData) === null, 'Another chat session cannot confirm this draft');
    turn('yes');
    $saved = $pdo->query('SELECT * FROM pickups')->fetch();
    check($saved['schedule_date'] === date('Y-m-d', strtotime('+1 day')), 'Database stores next day');
    check($saved['schedule_date_end'] === date('Y-m-d', strtotime('+2 days')), 'Collection window includes the following day');
    check($action['date_end'] === $saved['schedule_date_end'], 'Response matches saved end date');
    check(pickupDateLabel($saved) === $saved['schedule_date'] . ' – ' . $saved['schedule_date_end'], 'Admin/agency date label shows complete window');
    check(str_contains(pickupWindowLabel($saved), '13:00–18:00'), 'Admin/agency label shows saved hours');
    check(pickupWindowLabel(['schedule_date' => '2026-10-17']) === 'Time to be arranged', 'Legacy records do not invent time slots');
    check($saved['schedule_window_start'] === '13:00:00' && $saved['schedule_window_end'] === '18:00:00', 'Database stores time range');
    check($saved['pickup_address'] === 'House 10, Road 5, Mirpur, Dhaka' && $saved['pickup_phone'] === '01712345678', 'Contact snapshot persisted');
    check($saved['status'] === 'pending' && $action['pickup_id'] === (int)$saved['id'], 'Success references actual persisted ID');
    check(chatSaveSchedule($pdo, 42, 'test', $confirmedData) === null, 'Duplicate confirmation cannot save twice');
    check(chatStateGet($pdo,42,'test') === null, 'Draft consumed');
    $pdo->exec("CREATE TRIGGER reject_booking BEFORE INSERT ON pickups FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Simulated write failure'");
    chatStateSet($pdo, 42, 'test', 'confirming', $confirmedData);
    try { turn('yes'); throw new RuntimeException('Expected insert failure'); }
    catch (PDOException $e) { check(true, 'Write failure propagated'); }
    check($action === null && chatStateGet($pdo,42,'test')['step'] === 'confirming', 'Failure has no success and preserves draft');
    check((int)$pdo->query('SELECT COUNT(*) FROM pickups')->fetchColumn() === 1, 'Failure leaves no partial insert');
    $pdo->exec('DROP TRIGGER reject_booking');
    $expired = $confirmedData; $expired['date'] = date('Y-m-d');
    chatStateSet($pdo, 42, 'test', 'confirming', $expired);
    check(turn('yes')['step'] === 'awaiting_date', 'Expired draft requires new date');
    turn('cancel');
    check(chatStateGet($pdo,42,'test') === null, 'Cancellation clears draft');
    chatStateStartSchedule($pdo,42,'test','আগামীকাল সকালে ৩ কেজি কাগজ পিকআপ চাই',true,$reply,$action);
    check(chatStateGet($pdo,42,'test')['step'] === 'awaiting_address', 'Bengali all-in-one details');
    turn('বাড়ি ১০, রোড ৫, মিরপুর, ঢাকা', true);
    check(turn('০১৭১২৩৪৫৬৭৮',true)['step'] === 'confirming', 'Bengali phone normalized');
    turn('হ্যাঁ',true);
    check((int)$pdo->query('SELECT COUNT(*) FROM pickups')->fetchColumn() === 2, 'Bengali booking persisted');
    echo "PASS: {$checks} booking checks\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec("DROP DATABASE `{$schema}`");
}
