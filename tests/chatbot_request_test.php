<?php
require_once __DIR__ . '/../includes/chatbot_request.php';
set_error_handler(function ($severity, $message) { throw new RuntimeException($message); });
$checks = 0;
foreach (['null', '[]', '"hello"', '{', '{}', '{"message":null}', '{"message":[]}', '{"message":{}}', '{"message":123}', '{"message":true}', '{"message":"hi","session_id":[]}', '{"message":"hi","session_id":{}}'] as $raw) {
    try {
        parseChatbotRequest($raw);
        throw new RuntimeException('Malformed input accepted: ' . $raw);
    } catch (InvalidArgumentException $e) { $checks++; }
}
$parsed = parseChatbotRequest(json_encode([
    'message' => '  কাগজ recycle  ', 'session_id' => 'chat_123',
    'history' => [null, ['role' => 'system', 'content' => 'ignored'], ['role' => [], 'content' => 'ignored'],
        ['role' => 'assistant', 'content' => []], ['role' => 'user', 'content' => 'hello'],
        ['role' => 'assistant', 'content' => str_repeat('ক', 3100)]],
]));
if ($parsed['message'] !== 'কাগজ recycle' || $parsed['session_id'] !== 'chat_123'
    || count($parsed['history']) !== 2 || mb_strlen($parsed['history'][1]['content']) !== 3000) {
    throw new RuntimeException('Valid bilingual message/history normalization failed.');
}
foreach ([null, '', '../other', str_repeat('a', 65)] as $session) {
    if (parseChatbotRequest(json_encode(['message' => 'hi', 'session_id' => $session]))['session_id'] !== 'main') {
        throw new RuntimeException('Invalid session did not use the default.');
    }
    $checks++;
}
if (count(parseChatbotRequest(json_encode(['message' => 'hi', 'history' => array_fill(0, 12, ['role' => 'user', 'content' => 'hi'])]))['history']) !== 8) {
    throw new RuntimeException('History limit failed.');
}
if (parseChatbotRequest('{"message":"hi","session_id":"main"}')['assistant_mode'] !== 'general'
    || parseChatbotRequest('{"message":"hi","session_id":"conv_123"}')['assistant_mode'] !== 'general'
    || parseChatbotRequest('{"message":"hi","session_id":"points"}')['assistant_mode'] !== 'platform') throw new RuntimeException('Conversation routing mode failed.');
$checks += 3;
foreach (['[]', '"invalid"'] as $mode) {
    try { parseChatbotRequest('{"message":"hi","assistant_mode":' . $mode . '}'); throw new RuntimeException('Invalid mode accepted'); }
    catch (InvalidArgumentException $e) { $checks++; }
}
echo 'PASS: '
 . ($checks + 2) . " request validation checks; no PHP warnings.\n";
