<?php
namespace GeminiFreeTest;
// Namespace transport mocks prevent network requests.
foreach (['CURLOPT_RETURNTRANSFER', 'CURLOPT_POST', 'CURLOPT_POSTFIELDS', 'CURLOPT_HTTPHEADER', 'CURLOPT_TIMEOUT', 'CURLOPT_CONNECTTIMEOUT', 'CURLOPT_SSL_VERIFYPEER', 'CURLINFO_HTTP_CODE'] as $i => $name) define(__NAMESPACE__ . '\\' . $name, $i);
function configuredGeminiApiKey(): string { return 'test-only-key'; }
function curl_init($url) { $GLOBALS['url'] = $url; return true; }
function curl_setopt_array($ch, $options) { $GLOBALS['options'] = $options; }
function curl_exec($ch) { return json_encode(['candidates' => [['content' => ['parts' => [['thought' => true, 'text' => 'hidden'], ['text' => 'বাংলা answer']]]]]]); }
function curl_getinfo($ch, $key) { return !empty($GLOBALS['codes']) ? array_shift($GLOBALS['codes']) : ($GLOBALS['status'] ?? 200); }
function curl_error($ch) { return ''; }
function curl_close($ch) {}
$source = file_get_contents(__DIR__ . '/../chatbot_api.php');
$start = strpos($source, 'function callGeminiAssistant(');
$end = strpos($source, 'function chatbotStatusLabel(', $start);
eval('namespace GeminiFreeTest; ' . substr($source, $start, $end - $start));
putenv('GEMINI_MODEL=');
$answer = callGeminiAssistant('system', [['role' => 'user', 'content' => 'প্রশ্ন']]);
$payload = json_decode($GLOBALS['options'][CURLOPT_POSTFIELDS], true);
if ($answer['reply'] !== 'বাংলা answer' || !str_contains($GLOBALS['url'], '/gemini-3.8-flash:generateContent') || isset($payload['tools']) || $payload['generationConfig']['thinkingConfig']['thinkingLevel'] !== 'low') throw new RuntimeException('Generation payload or answer incorrect.');
$GLOBALS['codes'] = [503, 200];
$answer = callGeminiAssistant('system', [['role' => 'user', 'content' => 'test']]);
$alternatePayload = json_decode($GLOBALS['options'][CURLOPT_POSTFIELDS], true);
if ($answer['reply'] !== 'বাংলা answer' || !str_contains($GLOBALS['url'], '/gemini-3.5-flash-lite:generateContent') || isset($alternatePayload['tools']) || isset($alternatePayload['generationConfig']['thinkingConfig'])) throw new RuntimeException('Free alternate did not recover from primary outage.');
$GLOBALS['status'] = 429;
if (callGeminiAssistant('system', [['role' => 'user', 'content' => 'hi']]) !== null) throw new RuntimeException('Quota failure did not return control to local fallback.');
echo "PASS: new model, bilingual output, hidden thoughts filtered, no paid tools, quota fallback.\n";
