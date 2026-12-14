"""Run the actual controller with isolated SQL doubles and optional real Gemini transport."""
from pathlib import Path
import json
import os
import shutil
import subprocess
import tempfile

ROOT = Path(os.environ.get('GENERAL_TEST_ROOT', Path(__file__).resolve().parents[1]))
LIVE = os.environ.get('GENERAL_TEST_LIVE') == '1'
FILES = ['chatbot_api.php', 'includes/chatbot_request.php', 'includes/chatbot_context.php',
         'includes/chatbot_fallback.php', 'includes/chatbot_state.php', 'includes/pickup_rules.php',
         'includes/auto_assign_v2.php', 'includes/pickup_schedule.php']
HEADER = '<?php\nnamespace GeneralAssistantTest;\nuse PDO; use PDOStatement; use InvalidArgumentException; use RuntimeException; use Throwable; use DateTimeImmutable; use DateTimeZone;\n'
CONFIG = r'''
class FixturePDO extends PDO {
    public function __construct() {}
    public function exec(string $statement): int|false { return 0; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false { return new FixtureStatement($query); }
    public function prepare(string $query, array $options = []): PDOStatement|false { return new FixtureStatement($query); }
}
class FixtureStatement extends PDOStatement {
    public function __construct(private string $query) {
        if (str_contains($query, 'FROM chatbot_cache')) throw new RuntimeException('General Assistant must bypass the static cache.');
    }
    public function execute(?array $params = null): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed {
        if (str_contains($this->query, 'FROM chatbot_states') && getenv('GENERAL_TEST_PENDING') === '1') return ['step' => 'awaiting_window', 'data' => json_encode(['date' => date('Y-m-d', strtotime('+1 day'))])];
        return false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
    public function fetchColumn(int $column = 0): mixed { return 1; }
}
$pdo = new FixturePDO();
$_SESSION = ['user_id' => 987654321, 'role' => 'user'];
function requireLoginJson(): void {}
function verifyDeploymentTables(PDO $pdo, array $tables): void {}
function getCurrentUser(PDO $pdo): array { return ['id' => 987654321, 'name' => 'Isolated Fixture', 'role' => 'user']; }
function getUserPoints(PDO $pdo, int $id): int { return 0; }
date_default_timezone_set('Asia/Dhaka');
set_error_handler(function ($severity, $message) { throw new RuntimeException($message); });
'''
MOCKS = r'''
function curl_init($url) {
    if (!str_starts_with($url, 'https://generativelanguage.googleapis.com/')) throw new RuntimeException('General Assistant incorrectly used RAG.');
    $GLOBALS['test_url'] = $url;
    return true;
}
function curl_setopt_array($ch, $options) { $GLOBALS['test_options'] = $options; }
function curl_exec($ch) {
    $payload = json_decode($GLOBALS['test_options'][CURLOPT_POSTFIELDS], true);
    if (!str_contains($payload['systemInstruction']['parts'][0]['text'], 'GENERAL ASSISTANT MODE')) throw new RuntimeException('Missing general prompt.');
    if (count($payload['contents']) !== 3) throw new RuntimeException('Follow-up history missing.');
    if (isset($payload['tools'])) throw new RuntimeException('Paid tools enabled.');
    return json_encode(['candidates' => [['content' => ['parts' => [['text' => 'AI-generated general answer']]]]]]);
}
function curl_getinfo($ch, $key) { return getenv('GENERAL_TEST_FAILURE') === '1' || str_contains($GLOBALS['test_url'], '/gemini-3.8-flash:') ? 503 : 200; }
function curl_error($ch) { return ''; }
function curl_close($ch) {}
'''
with tempfile.TemporaryDirectory(prefix='general-assistant-') as directory:
    target = Path(directory)
    (target/'includes').mkdir()
    for name in FILES:
        # GENERAL_TEST_ROOT can point at the production public root, including its protected symlinks.
        content = (ROOT/name).read_text()
        if name == 'chatbot_api.php':
            content = content.replace("file_get_contents('php://input')", "getenv('GENERAL_TEST_BODY')")
        (target/name).write_text(content.replace('<?php', HEADER, 1))
    (target/'includes/config.php').write_text(HEADER + CONFIG + ('' if LIVE else MOCKS))
    body = {'message': os.environ.get('GENERAL_TEST_MESSAGE', 'Explain why the sky appears blue, using the previous context.'), 'session_id': 'main',
            'assistant_mode': 'general', 'history': [{'role': 'user', 'content': 'I am learning about sunlight.'},
                                                   {'role': 'assistant', 'content': 'Sunlight contains different colors.'}]}
    if body['message'].lower() == 'hi':
        body['history'] = [{'role': 'user', 'content': 'I want to book a pickup tomorrow.'}, {'role': 'assistant', 'content': 'The collection request covers your chosen day and the following day. Choose a preferred daily range: morning (09:00–13:00), afternoon (13:00–18:00), or flexible (09:00–18:00), Dhaka time.'}]
    for failure in ([False] if LIVE else [False, True]):
        env = {**os.environ, 'GENERAL_TEST_BODY': json.dumps(body), 'RAG_ENABLED': 'true',
               'GENERAL_TEST_FAILURE': '1' if failure else '0', 'GENERAL_TEST_PENDING': '1'}
        if not LIVE:
            env.update({'GEMINI_API_KEY': 'test-only-key', 'GEMINI_MODEL': 'gemini-3.8-flash'})
        result = subprocess.run(['php', str(target/'chatbot_api.php')], cwd=target, env=env,
                                text=True, capture_output=True, timeout=50)
        try:
            data = json.loads(result.stdout)
        except Exception:
            raise RuntimeError('Controller did not return JSON: ' + result.stdout[:300])
        expected = 'local_fallback' if failure else 'gemini'
        assert data.get('source') == expected, {'source': data.get('source'), 'expected': expected}
        assert data.get('reply')
        if body['message'].lower() == 'hi':
            assert 'choose a preferred daily range' not in data['reply'].lower()
            assert 'collection request covers' not in data['reply'].lower()
        if failure:
            assert 'model' not in data
        else:
            assert data.get('model') in ['gemini-3.8-flash', 'gemini-3.5-flash-lite']
        print(json.dumps({'path': 'General Assistant controller', 'live_model': LIVE,
                          'source': data.get('source'), 'model': data.get('model'),
                          'answer_received': bool(data.get('reply')), 'answer_length': len(data['reply']), 'question': body['message'], 'pending_booking': True, 'answer_preview': data['reply'][:220]}))
