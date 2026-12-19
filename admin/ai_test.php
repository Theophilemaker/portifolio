<?php
// admin/ai_test.php - checks every step the AI Assistant needs, on YOUR server
require_once 'includes/auth_check.php';
require_once __DIR__ . '/../app/Helpers/Rbac.php';
Rbac::enforce('settings');
@set_time_limit(60);

$database = new Database();
$db = $database->getConnection();
require_once '../app/Helpers/Settings.php';
$aiCfg = Settings::ai($db);

$checks = [];   // [ok(bool|null), title, detail]
$add = function ($ok, $title, $detail = '') use (&$checks) { $checks[] = [$ok, $title, $detail]; };
$mask = fn($k) => strlen($k) > 10 ? substr($k, 0, 4) . str_repeat('•', 8) . substr($k, -4) : '(too short)';

$key   = $aiCfg['key'];
$model = $aiCfg['model'];
$runTest = $_SERVER['REQUEST_METHOD'] === 'POST' && Security::verifyCSRF($_POST['csrf_token'] ?? '');

// 1. Settings file
$secretsFile = is_file(__DIR__ . '/../app/Config/secrets.local.php') ? 'secrets.local.php' : 'secrets.php';
$add(is_file(__DIR__ . '/../app/Config/' . $secretsFile), "Settings file found", "Using app/Config/$secretsFile");

// 2. API key present
if ($key === '') {
    $add(false, "Groq API key", "No key yet. Paste it in Site Settings → AI Assistant → Groq API Key.");
} elseif (strpos($key, 'gsk_') !== 0) {
    $add(false, "Groq API key", "The key should start with gsk_ — found " . Security::escape($mask($key)) . ". Check you copied the whole key.");
} else {
    $add(true, "Groq API key", "Found " . Security::escape($mask($key)));
}
$add(true, "Model", Security::escape($model));

// 3. AI switched on
$enabled = '1';
try { $v = $db->query("SELECT setting_value FROM tp_ai_settings WHERE setting_key='ai_enabled'")->fetchColumn(); if ($v !== false) $enabled = (string)$v; } catch (PDOException $e) {}
$add($enabled === '1', "AI Assistant switched on", $enabled === '1' ? 'Enabled in Settings' : 'It is switched OFF — tick "Enable the AI chat assistant" in Site Settings.');

// 4. PHP requirements
$add(version_compare(PHP_VERSION, '7.4', '>='), "PHP version", PHP_VERSION . (version_compare(PHP_VERSION, '7.4', '>=') ? '' : ' — needs 7.4 or newer (change it in the InfinityFree control panel).'));
$add(function_exists('curl_init'), "cURL extension", function_exists('curl_init') ? 'Available' : 'Missing — the server cannot call Groq.');

// 5. Live tests (only when the button is pressed)
$answer = null;
if ($runTest && function_exists('curl_init') && strpos($key, 'gsk_') === 0) {
    $call = function ($url, $payload = null) use ($key) {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
        ];
        if ($payload !== null) { $opts[CURLOPT_POST] = true; $opts[CURLOPT_POSTFIELDS] = json_encode($payload); }
        curl_setopt_array($ch, $opts);
        $t = microtime(true);
        $body = curl_exec($ch);
        $res = ['code' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'error' => curl_error($ch), 'errno' => curl_errno($ch), 'body' => $body, 'secs' => round(microtime(true) - $t, 1)];
        curl_close($ch);
        return $res;
    };

    // a) Can the server reach Groq, and is the key valid?
    $r = $call('https://api.groq.com/openai/v1/models');
    if ($r['body'] === false) {
        $hint = $r['errno'] == 6 ? 'The server could not find api.groq.com (DNS). Your host may block it.'
              : ($r['errno'] == 28 ? 'The connection timed out. Your host may block outgoing connections to Groq.'
              : 'The connection failed.');
        $add(false, "Connect to Groq", Security::escape($hint . ' (cURL ' . $r['errno'] . ': ' . $r['error'] . ')'));
    } elseif ($r['code'] === 401) {
        $add(true, "Connect to Groq", "Reached api.groq.com in {$r['secs']}s");
        $add(false, "API key accepted", "Groq says the key is invalid (401). Create a new key at console.groq.com/keys and paste it again.");
    } elseif ($r['code'] !== 200) {
        $add(true, "Connect to Groq", "Reached api.groq.com in {$r['secs']}s");
        $add(false, "API key accepted", "Groq answered HTTP {$r['code']}: " . Security::escape(mb_substr((string)$r['body'], 0, 200)));
    } else {
        $add(true, "Connect to Groq", "Reached api.groq.com in {$r['secs']}s");
        $add(true, "API key accepted", "Groq accepted the key");
        $models = array_column(json_decode($r['body'], true)['data'] ?? [], 'id');
        $modelOk = in_array($model, $models, true);
        $suggest = array_values(array_filter($models, fn($m) => stripos($m, 'gpt-oss') !== false || stripos($m, 'llama') !== false || stripos($m, 'qwen') !== false));
        $add($modelOk, "Model available", $modelOk ? Security::escape($model) . ' is available'
            : Security::escape($model) . ' is NOT available on your account. Put one of these in groq_model: ' . Security::escape(implode(', ', array_slice($suggest ?: $models, 0, 6))));

        // b) Ask a real question
        if ($modelOk) {
            $payload = ['model' => $model, 'messages' => [['role' => 'user', 'content' => 'Reply with one short friendly sentence: the AI assistant works.']], 'max_tokens' => 300];
            if (strpos($model, 'gpt-oss') !== false) $payload['reasoning_effort'] = 'low';
            $q = $call('https://api.groq.com/openai/v1/chat/completions', $payload);
            $data = json_decode((string)$q['body'], true);
            $answer = trim($data['choices'][0]['message']['content'] ?? '');
            if ($q['code'] === 200 && $answer !== '') {
                $add(true, "Test question", "Answered in {$q['secs']}s");
            } else {
                $add(false, "Test question", "HTTP {$q['code']} after {$q['secs']}s: " . Security::escape(mb_substr($data['error']['message'] ?? (string)$q['body'], 0, 250)));
            }
            if ($q['secs'] > 20) $add(false, "Speed", "Groq took {$q['secs']}s. Your host may stop requests that take this long.");
        }
    }
}


$csrf_token = Security::generateCSRF();
$pageTitle = 'AI Assistant Test';
$activePage = 'settings.php';
require __DIR__ . '/includes/header.php';
?>
    <main class="main-content">
        <h2><i class="fas fa-stethoscope"></i> AI Assistant Test</h2>
        <div class="form-card">
            <p style="color: var(--text-secondary); margin-bottom: 18px;">This checks each step the chat needs, directly on your server. Your key is never shown in full.</p>

            <table>
                <tbody>
                <?php foreach ($checks as [$ok, $title, $detail]): ?>
                    <tr>
                        <td style="width: 34px;"><?= $ok ? '<span class="badge badge-success">✔</span>' : '<span class="badge badge-danger">✘</span>' ?></td>
                        <td style="width: 210px;"><strong><?= $title ?></strong></td>
                        <td><?= $detail ?></td>
                    </tr>
                <?php endforeach; ?>
                    <?php foreach (['POST index.php' => 'r1', 'GET index.php' => 'r2', 'POST chat.php' => 'r3', 'POST api/ai-chat.php' => 'r4'] as $label => $id): ?>
                    <tr>
                        <td><span class="badge badge-muted" id="<?= $id ?>-badge">…</span></td>
                        <td><strong>Website route: <?= $label ?></strong></td>
                        <td id="<?= $id ?>-detail">Sending a test message from your browser…</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ($answer): ?>
                <div class="alert alert-success" style="margin-top: 18px;">🤖 <?= Security::escape($answer) ?></div>
            <?php endif; ?>

            <form method="POST" style="margin-top: 20px;">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <button type="submit" class="btn-save"><i class="fas fa-play"></i> <?= $runTest ? 'Run the test again' : 'Run live test (connects to Groq)' ?></button>
                <a href="settings.php" class="btn btn-light" style="margin-left: 8px;">Back to Settings</a>
            </form>
        </div>
    </main>
    <script>
        // Sends a test message through each route the website can use, like a visitor would
        const params = { ai_chat: '1', question: 'Hello', language: 'en' };
        const routes = [
            ['r1', () => fetch('../public/index.php', { method: 'POST', body: new URLSearchParams(params), credentials: 'same-origin' })],
            ['r2', () => fetch('../public/index.php?' + new URLSearchParams({ ...params, t: Date.now() }), { credentials: 'same-origin', cache: 'no-store' })],
            ['r3', () => fetch('../public/chat.php', { method: 'POST', body: new URLSearchParams(params), credentials: 'same-origin' })],
            ['r4', () => fetch('../api/ai-chat.php', { method: 'POST', body: new URLSearchParams(params), credentials: 'same-origin' })],
        ];
        (async () => {
            for (const [id, go] of routes) {
                const badge = document.getElementById(id + '-badge'), detail = document.getElementById(id + '-detail');
                try {
                    const r = await go();
                    const text = await r.text();
                    let json = null; try { json = JSON.parse(text.trim()); } catch (e) {}
                    if (json && json.success) {
                        badge.className = 'badge badge-success'; badge.textContent = '✔';
                        detail.textContent = 'Works. Answer: ' + json.answer;
                    } else if (json) {
                        badge.className = 'badge badge-warning'; badge.textContent = '!';
                        detail.textContent = 'Route open, but the chat replied: ' + json.error;
                    } else {
                        badge.className = 'badge badge-danger'; badge.textContent = '✘';
                        detail.textContent = 'Blocked by the server (HTTP ' + r.status + '). ' + text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 120);
                    }
                } catch (err) {
                    badge.className = 'badge badge-danger'; badge.textContent = '✘';
                    detail.textContent = 'Request failed: ' + err.message;
                }
            }
        })();
    </script>
<?php require __DIR__ . '/includes/footer.php'; ?>
