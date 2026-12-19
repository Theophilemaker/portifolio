<?php
// api/github.php - latest public GitHub repositories, cached for 6 hours (called through public/index.php)
require_once __DIR__ . '/../app/Config/database.php';
require_once __DIR__ . '/../app/Helpers/Settings.php';
header('Content-Type: application/json');

$db = (new Database())->getConnection();
$url = Settings::get($db, 'social_github');
$user = '';
if (preg_match('~github\.com/([A-Za-z0-9](?:[A-Za-z0-9-]{0,38}))~i', (string)$url, $m)) $user = $m[1];
if ($user === '' || Settings::get($db, 'show_github', '1') !== '1') { echo json_encode(['repos' => []]); exit; }

$cacheDir = __DIR__ . '/../app/cache';
if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);
$cacheFile = $cacheDir . '/github-' . strtolower($user) . '.json';
$cached = is_file($cacheFile) ? json_decode((string)file_get_contents($cacheFile), true) : null;

if ($cached && (time() - ($cached['time'] ?? 0)) < 6 * 3600) {
    echo json_encode(['user' => $user, 'repos' => $cached['repos']]);
    exit;
}

$repos = null;
if (function_exists('curl_init')) {
    $ch = curl_init('https://api.github.com/users/' . rawurlencode($user) . '/repos?sort=pushed&per_page=30');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['User-Agent: portfolio-website', 'Accept: application/vnd.github+json'],
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = $code === 200 ? json_decode((string)$body, true) : null;
    if (is_array($data)) {
        $repos = [];
        foreach ($data as $r) {
            if (!empty($r['fork']) || !empty($r['archived'])) continue;
            $repos[] = [
                'name' => (string)$r['name'],
                'description' => (string)($r['description'] ?? ''),
                'url' => (string)$r['html_url'],
                'homepage' => (string)($r['homepage'] ?? ''),
                'language' => (string)($r['language'] ?? ''),
                'stars' => (int)$r['stargazers_count'],
                'forks' => (int)$r['forks_count'],
                'pushed' => (string)$r['pushed_at'],
            ];
            if (count($repos) >= 6) break;
        }
        @file_put_contents($cacheFile, json_encode(['time' => time(), 'repos' => $repos]));
    }
}
// If GitHub can't be reached, show the last saved list
echo json_encode(['user' => $user, 'repos' => $repos ?? ($cached['repos'] ?? [])]);
