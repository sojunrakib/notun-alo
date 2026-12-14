<?php
require_once __DIR__ . '/../includes/chatbot_state.php';
require_once __DIR__ . '/../includes/pickup_schedule.php';
date_default_timezone_set('Asia/Dhaka');
set_error_handler(function ($level, $message) { throw new RuntimeException($message); });
function verifyMinimum(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
class MinimumPDO extends PDO {
    public array $state = [];
    public int $inserts = 0;
    public int $transactions = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false { return new MinimumStatement($this, $query); }
    public function lastInsertId(?string $name = null): string|false { return '123'; }
    public function beginTransaction(): bool { $this->transactions++; throw new RuntimeException('Unexpected database transaction'); }
}
class MinimumStatement extends PDOStatement {
    public function __construct(private MinimumPDO $connection, private string $query) {}
    public function execute(?array $params = null): bool {
        if (str_contains($this->query, 'INSERT INTO chatbot_states')) $this->connection->state = ['step' => $params[2], 'data' => $params[3]];
        if (str_contains($this->query, 'INSERT INTO pickups')) $this->connection->inserts++;
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return $this->connection->state ?: false; }
}
function autoAssignPickupAI($id, $pdo): array { return ['success' => false]; }
foreach ([0, -1, 5.9, '5.999', null, [], '6abc', INF, NAN, '1e999'] as $weight) verifyMinimum(!pickupMeetsMinimumWeight($weight), 'Invalid weight accepted');
foreach ([6, '6', 6.1, 100] as $weight) verifyMinimum(pickupMeetsMinimumWeight($weight), 'Valid weight rejected');
verifyMinimum(!isset(chatMergeScheduleDetails('5.9 kg paper', [])['weight']), 'Chat accepts below minimum');
verifyMinimum(chatMergeScheduleDetails('৬ kg paper', [])['weight'] === 6.0, 'Bengali minimum rejected');
verifyMinimum(!isset(chatMergeScheduleDetails('make it 5 kg', ['weight' => 8])['weight']), 'Invalid correction retains old weight');
$pdo = new MinimumPDO();
verifyMinimum(chatSaveSchedule($pdo, 1, 'test', ['weight' => 5.9]) === null && $pdo->transactions === 0, 'Old draft bypassed persistence guard');
$draft = ['category' => 'Paper', 'date' => date('Y-m-d', strtotime('+1 day')), 'window_start' => '09:00', 'window_end' => '13:00'];
$reply = ''; $action = null;
$pdo->state = ['step' => 'awaiting_weight', 'data' => json_encode($draft)];
chatStateHandleFlow($pdo, 1, 'test', '5.9 kg', false, $reply, $action);
verifyMinimum($pdo->state['step'] === 'awaiting_weight' && str_contains($reply, '6 kg'), 'Chat failed to explain rejection');
chatStateHandleFlow($pdo, 1, 'test', '6 kg', false, $reply, $action);
verifyMinimum($pdo->state['step'] === 'awaiting_address', 'Chat rejects exactly 6 kg');
$pdo->state = ['step' => 'confirming', 'data' => json_encode($draft + ['weight' => 5, 'address' => 'Test', 'phone' => '01712345678'])];
chatStateHandleFlow($pdo, 1, 'test', 'yes', false, $reply, $action);
verifyMinimum($pdo->state['step'] === 'awaiting_weight' && $pdo->inserts === 0, 'Legacy confirmation bypasses minimum');
foreach (['awaiting_date','awaiting_window','awaiting_category','awaiting_weight','awaiting_address','awaiting_phone','confirming'] as $step) {
    foreach (['Hi', 'hello!', 'হাই', 'সালাম'] as $greeting) {
        $pdo->state = ['step' => $step, 'data' => json_encode($draft + ['weight' => 6])];
        $before = $pdo->state;
        verifyMinimum(!chatStateHandleFlow($pdo, 1, 'test', $greeting, false, $reply, $action, true), 'Greeting consumed by ' . $step);
        verifyMinimum($pdo->state === $before, 'Greeting modified the booking draft');
    }
    $pdo->state = ['step' => $step, 'data' => json_encode($draft)];
    verifyMinimum(!chatStateHandleFlow($pdo, 1, 'test', 'Explain why the sky is blue', false, $reply, $action, true), 'General question trapped in ' . $step);
}
$pdo->state = ['step' => 'awaiting_window', 'data' => json_encode(['category' => 'Paper', 'date' => date('Y-m-d', strtotime('+1 day'))])];
verifyMinimum(chatStateHandleFlow($pdo, 1, 'test', 'morning', false, $reply, $action, true), 'Booking could not resume');
verifyMinimum($pdo->state['step'] === 'awaiting_weight', 'Valid window did not advance booking');
// Execute the real manual POST validation against an isolated transport double.
$source = file_get_contents(__DIR__ . '/../user_request_pickup.php');
$start = strpos($source, "if (\$_SERVER['REQUEST_METHOD'] === 'POST')");
$end = strpos($source, '$flash =', $start);
$controller = substr($source, $start, $end - $start);
$_SERVER['REQUEST_METHOD'] = 'POST'; $impactCategories = ['Paper' => []]; $userId = 1;
foreach ([[5.9, false], [6, true], [6.1, true], ['6abc', false], [[], false]] as [$weight, $accept]) {
    $pdo = new MinimumPDO(); $flashMsg = null; $currentLang = 'en';
    $_POST = ['category' => 'Paper', 'estimated_weight' => $weight, 'schedule_date' => date('Y-m-d', strtotime('+1 day'))];
    eval($controller);
    verifyMinimum(($pdo->inserts === 1) === $accept, 'Manual form minimum boundary failed');
    if (!$accept) verifyMinimum(str_contains($flashMsg['message'], '6 kg'), 'Manual rejection has no minimum explanation');
}
echo "PASS: 6 kg boundary, malformed input, manual submissions, chatbot entry/corrections, and legacy confirmations; no real database writes.\n";
