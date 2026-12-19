<?php
// app/Helpers/Text.php - links, short summaries and safe article formatting

class Text {
    public static function slug($s) {
        $s = (string)$s;
        if (function_exists('iconv')) {
            $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
            if ($t !== false) $s = $t;
        }
        $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-'));
        return substr($s, 0, 70) ?: 'item';
    }

    public static function projectUrl(array $p) { return 'project.php?p=' . self::slug($p['title']) . '-' . (int)$p['id']; }
    public static function labUrl(array $l) { return 'lab.php?l=' . self::slug($l['title']) . '-' . (int)$l['id']; }
    public static function articleUrl(array $a) { return 'article.php?a=' . self::slug($a['title']) . '-' . (int)$a['id']; }

    /** "my-great-project-12" -> 12 */
    public static function idFromSlug($s) {
        return preg_match('/(\d+)$/', (string)$s, $m) ? (int)$m[1] : 0;
    }

    public static function excerpt($text, $len = 170) {
        $plain = preg_replace(['/```.*?```/s', '/!\[[^\]]*\]\([^)]*\)/', '/\[([^\]]+)\]\([^)]*\)/', '/[#>*`_\-]+/', '/\s+/'], [' ', ' ', '$1', ' ', ' '], (string)$text);
        $plain = trim($plain);
        return mb_strlen($plain) > $len ? rtrim(mb_substr($plain, 0, $len - 1)) . '…' : $plain;
    }

    public static function readingMinutes($text) {
        return max(1, (int)round(str_word_count(strip_tags((string)$text)) / 200));
    }

    /**
     * Small, safe Markdown: ## headings, **bold**, *italic*, `code`, ```code blocks```,
     * - lists, 1. lists, > quotes, [links](https://...), ![images](uploads/...).
     * Everything is escaped first, so no HTML or scripts can be injected.
     */
    public static function markdown($text) {
        $text = str_replace(["\r\n", "\r"], "\n", (string)$text);
        $blocks = [];
        // Pull out code blocks first
        $text = preg_replace_callback('/```[a-z0-9]*\n(.*?)```/s', function ($m) use (&$blocks) {
            $blocks[] = '<pre><code>' . htmlspecialchars(rtrim($m[1]), ENT_QUOTES, 'UTF-8') . '</code></pre>';
            return "\n@@BLOCK" . (count($blocks) - 1) . "@@\n";
        }, $text);

        $html = ''; $para = []; $list = null;
        $flushPara = function () use (&$para, &$html) {
            if ($para) { $html .= '<p>' . implode('<br>', array_map([self::class, 'inline'], $para)) . "</p>\n"; $para = []; }
        };
        $closeList = function () use (&$list, &$html) {
            if ($list) { $html .= "</$list>\n"; $list = null; }
        };

        foreach (explode("\n", $text) as $line) {
            $t = trim($line);
            if ($t === '') { $flushPara(); $closeList(); continue; }
            if (preg_match('/^@@BLOCK(\d+)@@$/', $t, $m)) { $flushPara(); $closeList(); $html .= $blocks[(int)$m[1]] . "\n"; continue; }
            if (preg_match('/^(#{2,4})\s+(.+)$/', $t, $m)) {
                $flushPara(); $closeList();
                $lvl = min(4, strlen($m[1]));
                $html .= "<h$lvl>" . self::inline($m[2]) . "</h$lvl>\n"; continue;
            }
            if (preg_match('/^[-*]\s+(.+)$/', $t, $m)) {
                $flushPara();
                if ($list !== 'ul') { $closeList(); $html .= "<ul>\n"; $list = 'ul'; }
                $html .= '<li>' . self::inline($m[1]) . "</li>\n"; continue;
            }
            if (preg_match('/^\d+[.)]\s+(.+)$/', $t, $m)) {
                $flushPara();
                if ($list !== 'ol') { $closeList(); $html .= "<ol>\n"; $list = 'ol'; }
                $html .= '<li>' . self::inline($m[1]) . "</li>\n"; continue;
            }
            if (preg_match('/^>\s?(.*)$/', $t, $m)) {
                $flushPara(); $closeList();
                $html .= '<blockquote>' . self::inline($m[1]) . "</blockquote>\n"; continue;
            }
            $closeList();
            $para[] = $t;
        }
        $flushPara(); $closeList();
        return $html;
    }

    private static function safeUrl($url) {
        $url = trim($url);
        return (preg_match('~^https?://~i', $url) || preg_match('~^(uploads/|/|#)~', $url)) ? $url : '#';
    }

    public static function inline($s) {
        $s = htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $codes = [];
        $s = preg_replace_callback('/`([^`]+)`/', function ($m) use (&$codes) { $codes[] = '<code>' . $m[1] . '</code>'; return '@@C' . (count($codes) - 1) . '@@'; }, $s);
        $s = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)\)/', fn($m) => '<img src="' . htmlspecialchars(self::safeUrl(html_entity_decode($m[2])), ENT_QUOTES, 'UTF-8') . '" alt="' . $m[1] . '" loading="lazy">', $s);
        $s = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
            $url = self::safeUrl(html_entity_decode($m[2]));
            $ext = preg_match('~^https?://~i', $url) ? ' target="_blank" rel="noopener"' : '';
            return '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"' . $ext . '>' . $m[1] . '</a>';
        }, $s);
        $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
        $s = preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/', '<em>$1</em>', $s);
        return preg_replace_callback('/@@C(\d+)@@/', fn($m) => $codes[(int)$m[1]], $s);
    }
}
