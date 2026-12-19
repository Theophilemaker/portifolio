<?php
// api/ai-chat.php

// Catch any stray output so the response is always clean JSON
ob_start();

require_once __DIR__ . '/../app/Config/database.php';
require_once __DIR__ . '/../app/Helpers/Security.php';
require_once __DIR__ . '/../app/Helpers/Settings.php';
require_once __DIR__ . '/../app/Helpers/Analytics.php';
require_once __DIR__ . '/../app/Helpers/Visibility.php';

ini_set('display_errors', 0);
error_reporting(E_ALL);
@set_time_limit(40);

$GLOBALS['__chat_replied'] = false;

function chat_reply($ok, $text) {
    $GLOBALS['__chat_replied'] = true;
    // Save the question + answer for Admin > AI Chat History (visitors only, not the admin)
    if (!empty($GLOBALS['__chat_log']) && empty($_SESSION['admin_id'])) {
        $l = $GLOBALS['__chat_log'];
        $GLOBALS['__chat_log'] = null;
        Analytics::logChat($l['db'], $l['question'], $text, $ok, $l['language'], $l['tz']);
    }
    while (ob_get_level() > 0) { ob_end_clean(); }
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    $data = $ok ? ['success' => true, 'answer' => $text] : ['success' => false, 'error' => $text];
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// If PHP dies (time limit, memory, fatal error), still send a JSON answer
register_shutdown_function(function () {
    if ($GLOBALS['__chat_replied']) return;
    $err = error_get_last();
    if ($err) error_log('AI chat fatal: ' . $err['message'] . ' in ' . $err['file'] . ':' . $err['line']);
    chat_reply(false, 'The AI Assistant took too long to answer. Please try again.');
});

try {
    Security::startSession();

    $viaGet = $_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ai_chat']) && isset($_GET['question']);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !$viaGet) {
        chat_reply(false, 'Invalid request.');
    }

    // Get Input
    // Accept a normal form post (works through host security filters) or JSON
    $input = !empty($_POST) ? $_POST : ($viaGet ? $_GET : (json_decode(file_get_contents('php://input'), true) ?: []));
    $question = trim((string)($input['question'] ?? ''));
    $language = (string)($input['language'] ?? 'en');

    if ($question === '' || mb_strlen($question) > 500) {
        chat_reply(false, 'Please ask a question (max 500 characters).');
    }

    // Only allow known languages (stops prompt injection through this field)
    $languages = ['en' => 'English', 'fr' => 'French', 'rw' => 'Kinyarwanda', 'sw' => 'Swahili'];
    $languageName = $languages[$language] ?? 'English';

    $database = new Database();
    $db = $database->getConnection();
    $GLOBALS['__chat_log'] = ['db' => $db, 'question' => $question, 'language' => $language, 'tz' => (string)($input['tz'] ?? '')];

    // Rate limit by IP: 10 questions per minute, 60 per hour
    if (!Security::rateLimit($db, 'ai_min', 10, 60) || !Security::rateLimit($db, 'ai_hour', 60, 3600)) {
        chat_reply(false, 'Too many requests. Please wait a minute.');
    }

    // Enforce server-side policy toggle (independent of floating button visibility)
    if (!Visibility::allowed($db, 'allow_ai_assistant')) {
        chat_reply(false, 'The AI Assistant is currently disabled.');
    }

    // Is the assistant switched on?
    $enabled = '1';
    try {
        $stmt = $db->query("SELECT setting_value FROM tp_ai_settings WHERE setting_key = 'ai_enabled'");
        $val = $stmt->fetchColumn();
        if ($val !== false) $enabled = (string)$val;
    } catch (PDOException $e) { /* table missing = enabled */ }
    if ($enabled !== '1') {
        chat_reply(false, 'The AI Assistant is currently offline. Please use the contact form.');
    }

    $ai = Settings::ai($db);
    $AI_API_KEY = $ai['key'];
    $AI_MODEL   = $ai['model'];

    if ($AI_API_KEY === '') {
        error_log('AI chat: no Groq API key (Admin > Site Settings > AI Assistant)');
        chat_reply(false, 'The AI Assistant is not configured yet. Please use the contact form.');
    }

    // ---- Build verified context from the database ----
    $context = "--- PROFILE ---\n";
    $profile = $db->query("SELECT full_name, headline, bio, location FROM tp_profile LIMIT 1")->fetch();
    if ($profile) {
        $context .= "Name: {$profile['full_name']}\nHeadline: {$profile['headline']}\nBio: {$profile['bio']}\nLocation: {$profile['location']}\n";
    }

    $knowledge = trim(Settings::aiKnowledge($db));
    if ($knowledge !== '') {
        $context .= "\n--- ABOUT HIM (written by the portfolio owner) ---\n" . $knowledge . "\n\n";
    }

    $settings = Settings::all($db);
    $context .= "Email: {$settings['contact_email']}\nPhone: {$settings['contact_phone']}\nAddress: {$settings['contact_address']}\n";

    $sections = [
        'SKILLS'         => ["SELECT name, category, proficiency_label FROM tp_skills ORDER BY display_order", fn($r) => "- {$r['name']} ({$r['category']} - {$r['proficiency_label']})"],
        'PROJECTS'       => ["SELECT title, short_description, technologies, status FROM tp_projects WHERE is_published = 1", fn($r) => "- {$r['title']} [{$r['status']}]: {$r['short_description']} (Tech: {$r['technologies']})"],
        'SERVICES'       => ["SELECT title, description FROM tp_services WHERE is_published = 1 ORDER BY display_order", fn($r) => "- {$r['title']}: {$r['description']}"],
        'PRICING'        => ["SELECT name, price, features FROM tp_packages WHERE is_published = 1", fn($r) => "- {$r['name']}: {$r['price']} (Includes: {$r['features']})"],
        'EXPERIENCE'     => ["SELECT position, organization, start_date, end_date FROM tp_experience ORDER BY id DESC", fn($r) => "- {$r['position']} at {$r['organization']} ({$r['start_date']} - {$r['end_date']})"],
        'EDUCATION'      => ["SELECT qualification, program, institution, start_date, end_date FROM tp_education ORDER BY id DESC", fn($r) => "- {$r['qualification']} in {$r['program']}, {$r['institution']} ({$r['start_date']} - {$r['end_date']})"],
        'CERTIFICATES'   => ["SELECT title, issuer, issue_date FROM tp_certificates ORDER BY id DESC", fn($r) => "- {$r['title']} by {$r['issuer']} ({$r['issue_date']})"],
    ];
    foreach ($sections as $label => [$sql, $fmt]) {
        try {
            $rows = $db->query($sql)->fetchAll();
            if ($rows) {
                $context .= "\n--- $label ---\n";
                foreach ($rows as $r) { $context .= $fmt($r) . "\n"; }
            }
        } catch (PDOException $e) { /* table not present - skip */ }
    }
    $context = mb_substr($context, 0, 16000);

    $name = $profile['full_name'] ?? 'the portfolio owner';
    $system_prompt = "You are the friendly AI Assistant on {$name}'s professional portfolio website. "
        . "Answer the visitor's question using ONLY the verified portfolio information below. "
        . "If the answer is not in the information, politely say you don't know and suggest using the contact form or booking a call. "
        . "Never invent qualifications, projects, prices or skills. Speak about him in the third person. Keep answers short (under 150 words), in plain text without markdown. "
        . "Always respond in {$languageName}.\n\nVERIFIED PORTFOLIO INFORMATION:\n{$context}";

    $body = [
        "model" => $AI_MODEL,
        "messages" => [
            ["role" => "system", "content" => $system_prompt],
            ["role" => "user", "content" => $question]
        ],
        "temperature" => 0.3,
        "max_tokens" => 700
    ];
    // gpt-oss models "think" before answering; keep that short so replies are fast
    if (strpos($AI_MODEL, 'gpt-oss') !== false) {
        $body["reasoning_effort"] = "low";
    }
    $payload = json_encode($body);

    // Call Groq API
    $ch = curl_init('https://api.groq.com/openai/v1/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $AI_API_KEY,
            'Content-Type: application/json'
        ],
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        error_log('AI chat cURL error: ' . $curl_error);
        chat_reply(false, 'The AI Assistant could not be reached (' . $curl_error . '). Please try again shortly.');
    }

    $data = json_decode($response, true);
    if ($http_code !== 200) {
        // Log the real reason privately; show visitors a friendly message
        error_log('AI chat provider error (' . $http_code . '): ' . ($data['error']['message'] ?? $response));
        $why = [401 => 'invalid API key', 403 => 'access denied', 404 => 'model not found', 429 => 'too many requests'][$http_code] ?? ('error ' . $http_code);
        chat_reply(false, 'The AI Assistant is unavailable right now (' . $why . '). Please try again shortly.');
    }

    $answer = trim($data['choices'][0]['message']['content'] ?? '');
    chat_reply(true, $answer !== '' ? $answer : 'Sorry, I could not generate a response.');

} catch (Throwable $e) {
    error_log('AI chat error: ' . $e->getMessage());
    chat_reply(false, 'Something went wrong. Please try again.');
}
