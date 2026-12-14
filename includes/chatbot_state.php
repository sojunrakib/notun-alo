<?php
require_once __DIR__ . '/pickup_rules.php';
function ensureChatbotStateTables(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_circuit (
        id INT PRIMARY KEY DEFAULT 1,
        consecutive_failures INT NOT NULL DEFAULT 0,
        last_failure_at TIMESTAMP NULL,
        opened_at TIMESTAMP NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("INSERT IGNORE INTO chatbot_circuit (id, consecutive_failures) VALUES (1, 0)");

    $pdo->exec("CREATE TABLE IF NOT EXISTS chatbot_states (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        session_id VARCHAR(64) NOT NULL DEFAULT 'main',
        step VARCHAR(32) NOT NULL DEFAULT 'idle',
        data JSON DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_user_session (user_id, session_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

// ─── Circuit Breaker ──────────────────────────────────────────────────────────
function circuitBreakerIsOpen(PDO $pdo): bool {
    $row = $pdo->query("SELECT consecutive_failures, opened_at FROM chatbot_circuit WHERE id = 1")->fetch();
    if (!$row) return false;
    if ((int)$row['consecutive_failures'] < 3) return false;
    if (!$row['opened_at']) return false;
    return (time() - strtotime($row['opened_at'])) < 300;
}

function circuitBreakerRecordSuccess(PDO $pdo): void {
    $pdo->exec("UPDATE chatbot_circuit SET consecutive_failures = 0, last_failure_at = NULL, opened_at = NULL WHERE id = 1");
}

function circuitBreakerRecordFailure(PDO $pdo): void {
    $pdo->exec("UPDATE chatbot_circuit SET
        consecutive_failures = consecutive_failures + 1,
        last_failure_at = NOW(),
        opened_at = IF(opened_at IS NULL, NOW(), opened_at)
        WHERE id = 1");
}

// ─── State Machine ────────────────────────────────────────────────────────────
function chatStateGet(PDO $pdo, int $userId, string $sessionId): ?array {
    $stmt = $pdo->prepare("SELECT step, data FROM chatbot_states WHERE user_id = ? AND session_id = ?");
    $stmt->execute([$userId, $sessionId]);
    $row = $stmt->fetch();
    if (!$row) return null;
    $row['data'] = $row['data'] ? json_decode($row['data'], true) : [];
    return $row;
}

function chatStateSet(PDO $pdo, int $userId, string $sessionId, string $step, array $data = []): void {
    $stmt = $pdo->prepare(
        "INSERT INTO chatbot_states (user_id, session_id, step, data) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE step = VALUES(step), data = VALUES(data), updated_at = NOW()"
    );
    $stmt->execute([$userId, $sessionId, $step, json_encode($data)]);
}

function chatStateClear(PDO $pdo, int $userId, string $sessionId): void {
    $stmt = $pdo->prepare("DELETE FROM chatbot_states WHERE user_id = ? AND session_id = ?");
    $stmt->execute([$userId, $sessionId]);
}

/** Greetings and unrelated general chat must not be consumed as booking fields. */
function chatIsGreeting(string $message): bool {
    return (bool)preg_match('/^\s*(?:hi|hello|hey|hii+|helloo+|salam|assalamu\s*alaikum|good\s+(?:morning|afternoon|evening)|হাই|হ্যালো|হ্যালো|সালাম|আসসালামু\s*আলাইকুম)[\s!.?।]*$/iu', $message);
}

function chatMessageContinuesBooking(string $step, string $message): bool {
    if (chatIsGreeting($message)) return false;
    if (detectSchedulingIntent($message)) return true;
    // Answer questions and topic changes through the assistant, leaving the draft intact.
    if (preg_match('/^\s*(?:what|why|how|who|where|when|which|explain|write|tell|describe|teach|sing|can you|could you|ki|kivabe|keno|কী|কি|কেন|কিভাবে|কীভাবে|বলুন|বলো|লিখুন|লিখে)(?=\s|[?!]|$)/iu', $message)) return false;
    $normalized = normalizeBanglaDigits($message);
    return match ($step) {
        'awaiting_date' => chatParseScheduleDate($message) !== null || (bool)preg_match('/\d{4}-\d{1,2}-\d{1,2}|today|tomorrow|আজ|আগামীকাল/iu', $normalized),
        'awaiting_window' => chatParseScheduleWindow($message) !== null || (bool)preg_match('/\d\s*(?:am|pm)|\d{1,2}:\d{2}/iu', $normalized),
        'awaiting_category' => (bool)preg_match('/^\s*(?:paper|plastic|metal|kagoj|plastik|dhatu|কাগজ|প্লাস্টিক|ধাতু|লোহা)(?=\s|[.!]|$)/iu', $message),
        'awaiting_weight' => (bool)preg_match('/^\s*\d+(?:\.\d+)?\s*(?:kg|kilos?|কেজি)?[.!]?\s*$/iu', $normalized),
        'awaiting_address' => (bool)preg_match('/\d|house|road|street|flat|block|lane|dhaka|mirpur|dhanmondi|banani|বাসা|বাড়ি|বাড়ি|রোড|রাস্তা|ঢাকা/iu', $normalized),
        'awaiting_phone' => (bool)preg_match('/^\s*[+\d\s()-]+\s*$/u', $normalized),
        'confirming' => (bool)preg_match('/^\s*(?:yes|y|ha|hya|ji|thik ache|thik ase|হ্যাঁ|হ্যা|হ|ঠিক আছে|ok|okay|confirm|নিশ্চিত)[.!]?\s*$/iu', $message)
            || chatMergeScheduleDetails($message, []) !== [],
        default => false,
    };
}

// ─── Multi-turn scheduling flow ──────────────────────────────────────────────
function chatStateHandleFlow(PDO $pdo, int $userId, string $sessionId, string $message, bool $isBengali, string &$reply, ?array &$action, bool $generalAssistant = false): bool {
    $state = chatStateGet($pdo, $userId, $sessionId);
    if (!$state || $state['step'] === 'idle') return false;

    $data = $state['data'];
    $step = $state['step'];
    $lower = mb_strtolower(trim($message));

    // Cancel command
    if (preg_match('/^(cancel|stop|exit|quit|batil|bad dao|na|no|বাতিল|থামুন|ছাড়ুন|না)$/iu', $lower)) {
        chatStateClear($pdo, $userId, $sessionId);
        $reply = $isBengali
            ? 'ঠিক আছে, বাতিল করা হয়েছে। আবার শুরু করতে বলবেন! 😊'
            : 'Okay, cancelled. Let me know if you want to start again! 😊';
        return true;
    }

    if (chatIsGreeting($message) || ($generalAssistant && !chatMessageContinuesBooking($step, $message))) {
        return false; // Pause the draft; never treat unrelated chat as a booking answer.
    }

    $catMap = [
        'paper'  => 'Paper', 'কাগজ' => 'Paper', 'kagoj'  => 'Paper',
        'plastic'=> 'Plastic', 'প্লাস্টিক' => 'Plastic', 'plastik' => 'Plastic',
        'metal'  => 'Metal', 'ধাতু' => 'Metal', 'dhatu'  => 'Metal', 'লোহা' => 'Metal',
    ];

    switch ($step) {

        case 'awaiting_category':
            $category = null;
            foreach ($catMap as $key => $val) {
                if (mb_stripos($lower, $key) !== false) { $category = $val; break; }
            }
            if (!$category) {
                $reply = $isBengali
                    ? 'আমরা শুধু 📄কাগজ, 🧴প্লাস্টিক এবং 🔩ধাতু গ্রহণ করি। কোনটি নিতে চান?'
                    : 'We accept 📄Paper, 🧴Plastic, and 🔩Metal. Which one?';
                return true;
            }
            $data['category'] = $category;
            $data = chatMergeScheduleDetails($message, $data);
            chatAdvanceScheduleState($pdo, $userId, $sessionId, $data, $isBengali, $reply);
            return true;

        case 'awaiting_weight':
            $normalizedMessage = normalizeBanglaDigits($message);
            if (preg_match('/^\s*(\d+(?:\.\d+)?)\s*(?:kg|kilos?|কেজি)?\s*$/iu', $normalizedMessage, $m)
                || preg_match('/(?<![\d.])(\d+(?:\.\d+)?)\s*(?:kg|kilos?|কেজি)\b/iu', $normalizedMessage, $m)) {
                $weight = (float)$m[1];
                if (!pickupMeetsMinimumWeight($weight) || $weight > 100) {
                    $reply = $isBengali
                        ? 'ওজন ৬ kg থেকে ১০০ kg এর মধ্যে হতে হবে। আবার বলুন।'
                        : 'Minimum pickup weight is 6 kg. Weight must be between 6 kg and 100 kg. Please try again.';
                    return true;
                }
                $data['weight'] = $weight;
                $data = chatMergeScheduleDetails($message, $data);
                chatAdvanceScheduleState($pdo, $userId, $sessionId, $data, $isBengali, $reply);
                return true;
            }
            $reply = $isBengali
                ? 'দয়া করে সংখ্যায় দিন (যেমন: ৬, ৬.৫)।'
                : 'Please give a number (e.g., 6, 6.5).';
            return true;

        case 'awaiting_date':
            $parsedDate = chatParseScheduleDate($message);
            if (!$parsedDate) {
                $minDate = date('Y-m-d', strtotime('+1 day'));
                $reply = $isBengali
                    ? "তারিখ দিন (YYYY-MM-DD, যেমন {$minDate}, অথবা 'আগামীকাল')।"
                    : "Give a date (YYYY-MM-DD like {$minDate}, or 'tomorrow').";
                return true;
            }
            $data['date'] = $parsedDate;
            $data = chatMergeScheduleDetails($message, $data);
            chatAdvanceScheduleState($pdo, $userId, $sessionId, $data, $isBengali, $reply);
            return true;

        case 'awaiting_window':
            $window = chatParseScheduleWindow($message);
            if ($window === null) {
                $reply = chatWindowPrompt($isBengali);
                return true;
            }
            $data = array_merge($data, $window);
            chatAdvanceScheduleState($pdo, $userId, $sessionId, $data, $isBengali, $reply);
            return true;

        case 'awaiting_address':
            $address = trim($message);
            if (mb_strlen($address) < 10 || mb_strlen($address) > 500) {
                $reply = $isBengali ? 'বাড়ি/রাস্তা ও এলাকাসহ সম্পূর্ণ ঠিকানা দিন (১০–৫০০ অক্ষর)।' : 'Please give a full pickup address including house/street and area (10–500 characters).';
                return true;
            }
            $data['address'] = $address;
            chatAdvanceScheduleState($pdo, $userId, $sessionId, $data, $isBengali, $reply);
            return true;

        case 'awaiting_phone':
            $phone = preg_replace('/[\s()-]/u', '', normalizeBanglaDigits($message));
            if (!preg_match('/^(?:\+?88)?01[3-9]\d{8}$/', $phone)) {
                $reply = $isBengali ? 'যোগাযোগের জন্য সঠিক বাংলাদেশি মোবাইল নম্বর দিন (01XXXXXXXXX)।' : 'Please give a valid Bangladesh mobile number (01XXXXXXXXX).';
                return true;
            }
            $data['phone'] = $phone;
            chatAdvanceScheduleState($pdo, $userId, $sessionId, $data, $isBengali, $reply);
            return true;

        case 'confirming':
            if (preg_match('/^(yes|y|ha|hya|ji|thik ache|thik ase|হ্যাঁ|হ্যা|হ|ঠিক আছে|ok|okay|confirm|নিশ্চিত)$/iu', trim($lower))) {
                // Recheck old/incomplete drafts and dates that passed overnight.
                if (empty($data['date']) || chatParseScheduleDate($data['date']) === null) unset($data['date']);
                if (!isset($data['date'], $data['window_start'], $data['window_end'], $data['category'], $data['weight'], $data['address'], $data['phone'])
                    || !pickupMeetsMinimumWeight($data['weight']) || $data['weight'] > 100) {
                    chatAdvanceScheduleState($pdo, $userId, $sessionId, $data, $isBengali, $reply);
                    return true;
                }
                $cat  = $data['category'];
                $wt   = $data['weight'];
                $dt   = $data['date'];
                $isBottlePlastic = strtolower((string)$cat) === 'plastic';
                $rates  = ['Paper' => POINTS_PAPER, 'Metal' => POINTS_METAL];
                $estPts = $isBottlePlastic ? null : (int)round($wt * ($rates[$cat] ?? 5));
                $label  = date('d M Y', strtotime($dt));

                $pickupId = chatSaveSchedule($pdo, $userId, $sessionId, $data);
                if ($pickupId === null) {
                    $reply = $isBengali ? 'এই অনুরোধটি ইতিমধ্যে প্রক্রিয়াকৃত হয়েছে। পিকআপ ইতিহাস দেখুন।' : 'This request has already been processed. Please check your pickup history.';
                    return true;
                }
                $label .= ' – ' . date('d M Y', strtotime(chatScheduleEndDate($dt))) . ', ' . $data['window_start'] . '–' . $data['window_end'] . ' (Dhaka; preferred daily range)';
                $assigned = false;
                if (function_exists('autoAssignPickupAI')) {
                    try {
                        $assignment = autoAssignPickupAI($pickupId, $pdo);
                        $assigned = !empty($assignment['success']);
                    } catch (Throwable $assignmentError) {
                        error_log('[Notun Alo Chatbot] Pickup saved but auto-assignment failed: ' . $assignmentError->getMessage());
                    }
                }

                $rewardLine = $isBottlePlastic
                    ? ($isBengali ? 'সংগ্রহের পরে ছবিতে নিশ্চিত বোতল অনুযায়ী (স্বচ্ছ ৫, রঙিন ৩ পয়েন্ট/বোতল)' : 'based on bottles confirmed in the collection photo (5 transparent, 3 colored points each)')
                    : ($isBengali ? "আনুমানিক পয়েন্ট: +{$estPts} pts" : "Estimated points: +{$estPts} pts");
                $statusLine = $assigned
                    ? ($isBengali ? 'এজেন্সির কাছে পাঠানো হয়েছে।' : 'It has been assigned to a collection agency.')
                    : ($isBengali ? 'অনুরোধটি সংরক্ষিত আছে; এজেন্সি বরাদ্দ এখনো সম্পন্ন হয়নি।' : 'The request is saved; agency assignment is still pending.');
                $reply = $isBengali
                    ? "✅ আপনার pickup অনুরোধ #{$pickupId} সংরক্ষণ করা হয়েছে।\n{$statusLine}\n\n📋 বিবরণ:\n• ধরন: {$cat}\n• পরিমাণ: {$wt} kg\n• তারিখ: {$label}\n\n🏆 {$rewardLine}"
                    : "✅ Pickup request #{$pickupId} has been saved.\n{$statusLine}\n\n📋 Details:\n• Type: {$cat}\n• Weight: {$wt} kg\n• Date: {$label}\n\n🏆 {$rewardLine}";

                $action = ['type' => 'pickup_scheduled', 'pickup_id' => $pickupId, 'assigned' => $assigned, 'category' => $cat, 'weight' => $wt, 'date' => $dt, 'points' => $estPts];
                $action['window_start'] = $data['window_start'];
                $action['window_end'] = $data['window_end'];
                $action['date_end'] = chatScheduleEndDate($dt);
                $reply .= $isBengali ? "\nসময়সীমাটি আপনার পছন্দ হিসেবে সংরক্ষিত। এজেন্সি যোগাযোগ করে আগমনের সময় নিশ্চিত করবে।" : "\nYour preferred collection window is saved. The agency will contact you to confirm arrival; an exact arrival time is not guaranteed.";
                return true;
            }
            $updated = chatMergeScheduleDetails($message, $data);
            if ($updated !== $data) {
                chatAdvanceScheduleState($pdo, $userId, $sessionId, $updated, $isBengali, $reply);
            } else {
                $reply = chatScheduleConfirmationReply($data, $isBengali);
            }
            return true;
    }

    return false;
}

// ─── Scheduling intent detection ─────────────────────────────────────────────
function detectSchedulingIntent(string $message): bool {
    if (chatParseScheduleDate($message) !== null && preg_match('/^\s*(?:tomorrow|day\s+after\s+tomorrow|আগামীকাল|পরশু|agamikal|kalke|[0-9০-৯]{4}-[0-9০-৯]{1,2}-[0-9০-৯]{1,2})[.!?]?\s*$/iu', $message)) return true;
    if (preg_match('/^\s*(?:book|schedule|booking|বুক|শিডিউল)(?:\s+(?:a|an|please|schedule))*[.!?]?\s*$/iu', $message)) return true;
    if (chatParseScheduleDate($message) !== null && preg_match('/\b(book|schedule|arrange)\b|বুক|শিডিউল/iu', $message)) return true;
    $normalized = normalizeBanglaDigits($message);
    $hasPickup = (bool)preg_match('/pickup|collection|পিকআপ/iu', $message);
    $hasCategory = (bool)preg_match('/paper|kagoj|কাগজ|plastic|plastik|প্লাস্টিক|metal|dhatu|ধাতু|লোহা/iu', $message);
    $hasWeight = (bool)preg_match('/\d{1,3}(?:\.\d+)?\s*(?:kg|কেজি)/iu', $normalized);
    if ($hasPickup && $hasCategory && $hasWeight && chatParseScheduleDate($message) !== null) return true;

    $patterns = [
        '/\b(want|need|like|can you|please)\b.*\b(book|schedule)\b/i',
        '/\b(pick.?up|collection)\b.*\b(tomorrow|morning|afternoon)\b/i',
        '/\b(schedule|scheduling|book|arrange|set.?up|fix|create|new)\b.*\b(pickup|collection)\b/i',
        '/\b(pickup|collection)\b.*\b(schedule|book|arrange|need|want|request)\b/i',
        '/\b(need|want|would like|please)\b.*\b(pick.?up|collection)\b/i',
        '/\b(pick.?up|collection)\b.*\b(chai|lagbe|korbo|book|schedule)\b/i',
        '/\b(ami|amar|amr)\b.*\b(pick.?up|collection)\b.*\b(chai|lagbe|korbo|booking|schedule)\b/i',
        '/\b(need|want|would like)\b.*\b(recycle|throw|give|donate|dispose)\b/i',
        '/(আমার\s*)?(পিকআপ|pickup).*(চাই|করতে চাই|করব|করবো|শিডিউল|বুক|ব্যবস্থা করুন)/iu',
        '/(বুক|শিডিউল).*(পিকআপ|collection)/iu',
    ];
    foreach ($patterns as $pat) {
        if (preg_match($pat, $message)) return true;
    }
    return false;
}

function normalizeBanglaDigits(string $text): string {
    return strtr($text, [
        '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
        '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        '٫' => '.', '।' => '.',
    ]);
}

function chatParseScheduleDate(string $message, ?DateTimeImmutable $now = null): ?string {
    $today = ($now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Dhaka')))->setTimezone(new DateTimeZone('Asia/Dhaka'))->setTime(0, 0);
    $normalized = normalizeBanglaDigits($message);
    if (preg_match('/(?<!\d)(\d{4})-(\d{1,2})-(\d{1,2})(?!\d)/', $normalized, $m)) {
        $candidate = sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
    } elseif (preg_match('/পরশু|porosh[u]?|day\s+after\s+tomorrow/iu', $message)) {
        $candidate = $today->modify('+2 days')->format('Y-m-d');
    } elseif (preg_match('/আগামীকাল|\btomorrow\b|\bagamikal\b|\bkalke\b|(?<!\S)কাল(?!\S)/iu', $message)) {
        $candidate = $today->modify('+1 day')->format('Y-m-d');
    } elseif (preg_match('/(\d+)\s*(দিন|days?)/iu', $normalized, $m) && (int)$m[1] <= 3650) {
        $candidate = $today->modify('+' . (int)$m[1] . ' days')->format('Y-m-d');
    } else {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $candidate, new DateTimeZone('Asia/Dhaka'));
    $minDate = $today->modify('+1 day');
    return $date && $date->format('Y-m-d') === $candidate && $date >= $minDate ? $candidate : null;
}

function chatScheduleConfirmationReply(array $data, bool $isBengali): string {
    $category = (string)$data['category'];
    $weight = (float)$data['weight'];
    $date = (string)$data['date'];
    $date .= ' – ' . chatScheduleEndDate($date) . ', ' . $data['window_start'] . '–' . $data['window_end'] . ' (Asia/Dhaka, daily)';
    $isBottlePlastic = strtolower($category) === 'plastic';
    $rates = ['Paper' => POINTS_PAPER, 'Metal' => POINTS_METAL];
    $points = $isBottlePlastic ? null : (int)round($weight * ($rates[$category] ?? 5));
    $pointsLine = $isBottlePlastic
        ? ($isBengali ? 'বোতলের ছবি এজেন্ট নিশ্চিত করার পর পয়েন্ট যোগ হবে (স্বচ্ছ ৫, রঙিন ৩ পয়েন্ট/বোতল)' : 'Points will be added after agent photo review (5 per transparent, 3 per colored bottle)')
        : ($isBengali ? "আনুমানিক পয়েন্ট: +{$points} pts" : "Estimated points: +{$points} pts");
    $details = $isBengali
        ? "\n• ঠিকানা: {$data['address']}\n• ফোন: {$data['phone']}\nএটি পছন্দের সময়সীমা; এজেন্সি যোগাযোগ করে আগমন নিশ্চিত করবে। এখনও অনুরোধ সংরক্ষিত হয়নি।\n"
        : "\n• Address: {$data['address']}\n• Phone: {$data['phone']}\nThis is your preferred window; the agency will contact you to confirm arrival. The request has not been saved yet.\n";
    return $details . ($isBengali
        ? "✅ **নিশ্চিত করুন:**\n• ধরন: {$category}\n• ওজন: {$weight} kg\n• তারিখ: {$date}\n• {$pointsLine}\n\nসঠিক হলে 'হ্যাঁ' লিখুন, বাতিল করতে 'না' লিখুন।"
        : "✅ **Please confirm:**\n• Category: {$category}\n• Weight: {$weight} kg\n• Date: {$date}\n• {$pointsLine}\n\nType 'yes' to book or 'no' to cancel.");
}

function chatMergeScheduleDetails(string $message, array $data): array {
    $lower = mb_strtolower($message);
    $categories = ['paper' => 'Paper', 'কাগজ' => 'Paper', 'kagoj' => 'Paper', 'plastic' => 'Plastic', 'প্লাস্টিক' => 'Plastic', 'plastik' => 'Plastic', 'metal' => 'Metal', 'ধাতু' => 'Metal', 'dhatu' => 'Metal', 'লোহা' => 'Metal'];
    foreach ($categories as $needle => $category) {
        if (mb_stripos($lower, $needle) !== false) { $data['category'] = $category; break; }
    }
    $normalized = normalizeBanglaDigits($message);
    if (preg_match('/(?<![\d.])(\d{1,3}(?:\.\d+)?)\s*(?:kg|kilo(?:grams?)?|কেজি)/iu', $normalized, $m)) {
        $weight = (float)$m[1];
        if (pickupMeetsMinimumWeight($weight) && $weight <= 100) $data['weight'] = $weight;
        else unset($data['weight']);
    }
    $date = chatParseScheduleDate($message);
    if ($date !== null) $data['date'] = $date;
    $window = chatParseScheduleWindow($message);
    if ($window !== null) $data = array_merge($data, $window);
    return $data;
}

function chatAdvanceScheduleState(PDO $pdo, int $userId, string $sessionId, array $data, bool $isBengali, string &$reply): void {
    if (isset($data['weight']) && (!pickupMeetsMinimumWeight($data['weight']) || $data['weight'] > 100)) unset($data['weight']);
    if (!isset($data['date'])) {
        chatStateSet($pdo, $userId, $sessionId, 'awaiting_date', $data);
        $reply = $isBengali ? 'কোন তারিখে পিকআপ চান? আগামীকাল বা পরের কোনো তারিখ (YYYY-MM-DD) বলুন।' : 'What date would you prefer for collection? Say tomorrow or a later date (YYYY-MM-DD).';
    } elseif (!isset($data['window_start'], $data['window_end'])) {
        chatStateSet($pdo, $userId, $sessionId, 'awaiting_window', $data);
        $reply = $data['date'] . ' – ' . chatScheduleEndDate($data['date']) . "\n" . chatWindowPrompt($isBengali);
    } elseif (!isset($data['category'])) {
        chatStateSet($pdo, $userId, $sessionId, 'awaiting_category', $data);
        $reply = $isBengali
            ? 'আমরা কাগজ, প্লাস্টিক ও ধাতুর পিকআপ নিই। কোনটি দিতে চান?'
            : 'We collect Paper, Plastic, and Metal. Which would you like to schedule?';
    } elseif (!isset($data['weight'])) {
        chatStateSet($pdo, $userId, $sessionId, 'awaiting_weight', $data);
        $reply = $isBengali ? "{$data['category']} ঠিক আছে। আনুমানিক কত kg? (৬–১০০ kg)" : "Okay, {$data['category']}. What is the estimated weight in kg? (6–100 kg; minimum pickup: 6 kg)";
    } elseif (!isset($data['address'])) {
        chatStateSet($pdo, $userId, $sessionId, 'awaiting_address', $data);
        $reply = $isBengali ? 'বাড়ি/রাস্তা ও এলাকাসহ পিকআপের সম্পূর্ণ ঠিকানা দিন।' : 'What is the full pickup address, including house/street and area?';
    } elseif (!isset($data['phone'])) {
        chatStateSet($pdo, $userId, $sessionId, 'awaiting_phone', $data);
        $reply = $isBengali ? 'এজেন্সি কোন মোবাইল নম্বরে যোগাযোগ করবে?' : 'What Bangladesh mobile number should the collection agency contact?';
    } else {
        chatStateSet($pdo, $userId, $sessionId, 'confirming', $data);
        $reply = chatScheduleConfirmationReply($data, $isBengali);
    }
}

function chatWindowPrompt(bool $isBengali): string {
    return $isBengali
        ? 'নির্বাচিত দিন থেকে পরের দিন পর্যন্ত দুই দিনের মধ্যে সংগ্রহের অনুরোধ করা হবে। প্রতিদিনের পছন্দের সময়সীমা বলুন: সকাল (09:00–13:00), বিকাল (13:00–18:00), অথবা যেকোনো সময় (09:00–18:00)। এজেন্সি আগমন নিশ্চিত করবে।'
        : 'The collection request covers your chosen day and the following day. Choose a preferred daily range: morning (09:00–13:00), afternoon (13:00–18:00), or flexible (09:00–18:00), Dhaka time. The agency will confirm arrival.';
}

function chatScheduleEndDate(string $start): string {
    return (new DateTimeImmutable($start, new DateTimeZone('Asia/Dhaka')))->modify('+1 day')->format('Y-m-d');
}

function chatParseScheduleWindow(string $message): ?array {
    if (preg_match('/\bmorning\b|সকাল/iu', $message)) return ['window_start' => '09:00', 'window_end' => '13:00'];
    if (preg_match('/\bafternoon\b|বিকাল|বিকেল|দুপুর/iu', $message)) return ['window_start' => '13:00', 'window_end' => '18:00'];
    if (preg_match('/\b(flexible|anytime|any time)\b|যেকোনো সময়|যে কোনো সময়/iu', $message)) return ['window_start' => '09:00', 'window_end' => '18:00'];
    if (preg_match('/(?<!\d)(09:00|13:00)\s*[-–]\s*(13:00|18:00)(?!\d)/u', normalizeBanglaDigits($message), $m) && $m[1] < $m[2]) {
        return ['window_start' => $m[1], 'window_end' => $m[2]];
    }
    return null;
}

// Consume the confirmed draft and insert its pickup atomically. A retry cannot
// insert the same draft twice, and a failed insert leaves the draft available.
function chatSaveSchedule(PDO $pdo, int $userId, string $sessionId, array $data): ?int {
    if (!pickupMeetsMinimumWeight($data['weight'] ?? null) || $data['weight'] > 100) return null;
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT step, data FROM chatbot_states WHERE user_id=? AND session_id=? FOR UPDATE');
        $stmt->execute([$userId, $sessionId]);
        $state = $stmt->fetch();
        if (!$state || $state['step'] !== 'confirming' || json_decode($state['data'], true) != $data) {
            $pdo->rollBack();
            return null;
        }
        $stmt = $pdo->prepare("INSERT INTO pickups (user_id, category, estimated_weight, status, schedule_date, schedule_date_end, schedule_window_start, schedule_window_end, pickup_address, pickup_phone) VALUES (?, ?, ?, 'pending', ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $data['category'], $data['weight'], $data['date'], chatScheduleEndDate($data['date']), $data['window_start'], $data['window_end'], $data['address'], $data['phone']]);
        $id = (int)$pdo->lastInsertId();
        chatStateClear($pdo, $userId, $sessionId);
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function chatStateStartSchedule(PDO $pdo, int $userId, string $sessionId, string $message, bool $isBengali, string &$reply, ?array &$action): void {
    $data = chatMergeScheduleDetails($message, []);
    chatAdvanceScheduleState($pdo, $userId, $sessionId, $data, $isBengali, $reply);
    $action = null;
}
