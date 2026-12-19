<?php
// app/Helpers/Motion.php
// Advanced Animation & Interaction Settings System.
// Always respects OS prefers-reduced-motion and stays clean when animations are disabled.

class Motion {
    public const INTENSITIES = ['none', 'minimal', 'normal', 'advanced', 'cinematic'];

    public static function categories(): array {
        return [
            'page_transitions'    => 'Smooth page transitions',
            'hero_intro'          => 'Animated hero introduction',
            'typing_effect'       => 'Typing effect for professional titles',
            'gradient_bg'         => 'Animated gradient backgrounds',
            'floating_icons'      => 'Floating technology icons',
            'scroll_reveals'      => 'Scroll-triggered section animations',
            'smooth_scroll'       => 'Smooth scrolling',
            'skill_bars'          => 'Animated skill progress bars',
            'card_hover'          => 'Project card hover effects',
            'counters'            => 'Animated statistics counters',
            'button_effects'      => 'Button hover and click effects',
            'nav_transitions'     => 'Navigation transitions',
            'mobile_menu'         => 'Mobile menu animations',
            'loading_screen'      => 'Loading animations',
            'skeleton_states'     => 'Skeleton loading states',
            'modal_animations'    => 'Modal opening and closing animations',
            'notification_badges' => 'Animated notification indicators',
            'timeline_reveal'     => 'Timeline reveal animations',
            'particles'           => 'Background particle effects',
            'cursor_glow'         => 'Subtle desktop cursor glow effect',
        ];
    }

    public static function defaults(): array {
        $cats = [];
        foreach (array_keys(self::categories()) as $k) {
            $cats[$k] = in_array($k, ['particles', 'cursor_glow'], true) ? '0' : '1';
        }
        return [
            'enabled'    => '1',
            'intensity'  => 'normal',
            'speed'      => '1.0',
            'duration'   => '600',
            'categories' => $cats,
        ];
    }

    public static function load(PDO $db): array {
        static $cache = null;
        if ($cache !== null) return $cache;
        $cfg = self::defaults();
        try {
            $rows = $db->query("SELECT setting_key, setting_value FROM tp_animation_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
            if (isset($rows['enabled'])) $cfg['enabled'] = $rows['enabled'] === '1' ? '1' : '0';
            if (isset($rows['intensity']) && in_array($rows['intensity'], self::INTENSITIES, true)) $cfg['intensity'] = $rows['intensity'];
            if (isset($rows['speed'])) {
                $sp = max(0.3, min(2.5, (float)$rows['speed']));
                $cfg['speed'] = number_format($sp, 2, '.', '');
            }
            if (isset($rows['duration'])) {
                $dur = max(100, min(2000, (int)$rows['duration']));
                $cfg['duration'] = (string)$dur;
            }
            if (isset($rows['categories'])) {
                $dec = json_decode((string)$rows['categories'], true);
                if (is_array($dec)) {
                    foreach (array_keys(self::categories()) as $k) {
                        if (array_key_exists($k, $dec)) $cfg['categories'][$k] = $dec[$k] ? '1' : '0';
                    }
                }
            }
        } catch (Throwable $e) {}
        $cache = $cfg;
        return $cfg;
    }

    public static function save(PDO $db, array $data): void {
        $stmt = $db->prepare("INSERT INTO tp_animation_settings (setting_key, setting_value) VALUES (?, ?)
                              ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $enabled = !empty($data['enabled']) ? '1' : '0';
        $intensity = in_array($data['intensity'] ?? 'normal', self::INTENSITIES, true) ? $data['intensity'] : 'normal';
        $speed = number_format(max(0.3, min(2.5, (float)($data['speed'] ?? 1.0))), 2, '.', '');
        $duration = (string)max(100, min(2000, (int)($data['duration'] ?? 600)));
        $cats = [];
        foreach (array_keys(self::categories()) as $k) {
            $cats[$k] = !empty($data['categories'][$k]) ? '1' : '0';
        }
        $stmt->execute(['enabled', $enabled]);
        $stmt->execute(['intensity', $intensity]);
        $stmt->execute(['speed', $speed]);
        $stmt->execute(['duration', $duration]);
        $stmt->execute(['categories', json_encode($cats)]);
    }

    public static function clientConfigJson(PDO $db): string {
        $cfg = self::load($db);
        $speed = max(0.3, (float)$cfg['speed']);
        $effectiveDuration = (int)round(((int)$cfg['duration']) / $speed);
        return json_encode([
            'enabled'    => $cfg['enabled'] === '1' && $cfg['intensity'] !== 'none',
            'intensity'  => $cfg['intensity'],
            'speed'      => (float)$cfg['speed'],
            'duration'   => $effectiveDuration,
            'categories' => array_map(fn($v) => $v === '1', $cfg['categories']),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    }

    public static function headAssets(PDO $db): string {
        $cfg = self::load($db);
        $speed = max(0.3, (float)$cfg['speed']);
        $durMs = (int)round(((int)$cfg['duration']) / $speed);
        $enabled = ($cfg['enabled'] === '1' && $cfg['intensity'] !== 'none') ? '1' : '0';
        $intensity = htmlspecialchars($cfg['intensity'], ENT_QUOTES, 'UTF-8');
        return "<style id=\"tm-motion-vars\">:root{--tm-motion-enabled:{$enabled};--tm-motion-dur:{$durMs}ms;--tm-motion-speed:{$speed};}</style>\n"
             . "<script>window.TM_MOTION=" . self::clientConfigJson($db) . ";document.documentElement.setAttribute('data-motion','{$intensity}');</script>\n";
    }
}
