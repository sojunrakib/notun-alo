<?php
/**
 * Applink subscription notification URL.
 * Register https://<your-domain>/applink_notify.php in the Applink portal
 * (Subscription API settings → notification URL).
 *
 * The body contains the Applink password: it is never logged.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/applink.php';

header('Content-Type: application/json;charset=utf-8');
$ok = json_encode(['statusCode' => 'S1000', 'statusDetail' => 'Success']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

$client = ApplinkOtp::fromEnv();
$body   = json_decode((string) file_get_contents('php://input'), true);

if ($client === null || !is_array($body)) {
    http_response_code(400);
    echo json_encode(['statusCode' => 'E1312', 'statusDetail' => 'Invalid request']);
    exit;
}

// Only Applink knows our applicationId + password. Anything else is not from Applink.
if (!$client->matchesCredentials((string) ($body['applicationId'] ?? ''), (string) ($body['password'] ?? ''))) {
    http_response_code(401);
    echo json_encode(['statusCode' => 'E1313', 'statusDetail' => 'Authentication failed']);
    exit;
}

$subscriberId = substr(trim((string) ($body['subscriberId'] ?? '')), 0, 1024);
$status       = substr(strtoupper(rtrim(trim((string) ($body['status'] ?? '')), '.')), 0, 30);
$timeStamp    = substr(preg_replace('/\D/', '', (string) ($body['timeStamp'] ?? '')), 0, 20);
$frequency    = substr((string) ($body['frequency'] ?? ''), 0, 20);

if ($subscriberId === '' || $status === '' || !phoneVerificationReady($pdo)) {
    echo $ok; // acknowledged; nothing we can store
    exit;
}

try {
    // The same change can arrive more than once: the unique key de-duplicates it.
    $insert = $pdo->prepare(
        "INSERT IGNORE INTO applink_subscription_events (subscriber_id, status, event_time_stamp, frequency) VALUES (?, ?, ?, ?)"
    );
    $insert->execute([$subscriberId, $status, $timeStamp, $frequency ?: null]);
    if ($insert->rowCount() > 0) {
        $pdo->prepare("UPDATE phone_verifications SET subscription_status = ? WHERE subscriber_id = ?")
            ->execute([$status, $subscriberId]);
    }
} catch (Throwable $e) {
    error_log('[applink] subscription notification could not be stored: ' . $e->getMessage());
}

echo $ok;
