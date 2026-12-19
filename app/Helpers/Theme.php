<?php
// app/Helpers/Theme.php
// Centralized 10-theme + layout design system backed by tp_theme_settings.
// Generates CSS variables dynamically so administrators never need to edit CSS files.

class Theme {
    public const DEFAULT_THEME = 'midnight_purple';

    public const COLOR_KEYS = [
        'bg_main', 'bg_secondary', 'card_bg', 'card_elevated',
        'accent_primary', 'accent_secondary', 'accent_highlight',
        'text_main', 'text_secondary', 'border',
        'success', 'warning', 'error',
    ];

    public static function presets(): array {
        return [
            'midnight_purple' => [
                'name' => 'Midnight Purple',
                'desc' => 'Default Premium Midnight Technology theme',
                'mode' => 'dark',
                'colors' => [
                    'bg_main'          => '#0B1020',
                    'bg_secondary'     => '#111827',
                    'card_bg'          => '#151E32',
                    'card_elevated'    => '#1B2740',
                    'accent_primary'   => '#7C3AED',
                    'accent_secondary' => '#06B6D4',
                    'accent_highlight' => '#A78BFA',
                    'text_main'        => '#F8FAFC',
                    'text_secondary'   => '#94A3B8',
                    'border'           => '#26344D',
                    'success'          => '#22C55E',
                    'warning'          => '#F59E0B',
                    'error'            => '#EF4444',
                ],
            ],
            'deep_ocean' => [
                'name' => 'Deep Ocean',
                'desc' => 'Navy blue and crisp cyan',
                'mode' => 'dark',
                'colors' => [
                    'bg_main'          => '#06111F',
                    'bg_secondary'     => '#0B1C30',
                    'card_bg'          => '#0F2540',
                    'card_elevated'    => '#153154',
                    'accent_primary'   => '#0EA5E9',
                    'accent_secondary' => '#22D3EE',
                    'accent_highlight' => '#7DD3FC',
                    'text_main'        => '#F0F9FF',
                    'text_secondary'   => '#93B4D4',
                    'border'           => '#1E3A5F',
                    'success'          => '#10B981',
                    'warning'          => '#F59E0B',
                    'error'            => '#F43F5E',
                ],
            ],
            'cyber_neon' => [
                'name' => 'Cyber Neon',
                'desc' => 'Dark background with neon green and electric blue',
                'mode' => 'dark',
                'colors' => [
                    'bg_main'          => '#070B12',
                    'bg_secondary'     => '#0D131F',
                    'card_bg'          => '#111A2B',
                    'card_elevated'    => '#172338',
                    'accent_primary'   => '#00F59B',
                    'accent_secondary' => '#00C2FF',
                    'accent_highlight' => '#66FFD1',
                    'text_main'        => '#ECFDF5',
                    'text_secondary'   => '#8BA3B8',
                    'border'           => '#1F3147',
                    'success'          => '#00E676',
                    'warning'          => '#FFD600',
                    'error'            => '#FF5252',
                ],
            ],
            'royal_blue' => [
                'name' => 'Royal Blue',
                'desc' => 'Professional blue and crisp white',
                'mode' => 'light',
                'colors' => [
                    'bg_main'          => '#F4F7FC',
                    'bg_secondary'     => '#FFFFFF',
                    'card_bg'          => '#FFFFFF',
                    'card_elevated'    => '#F8FAFF',
                    'accent_primary'   => '#1D4ED8',
                    'accent_secondary' => '#0284C7',
                    'accent_highlight' => '#3B82F6',
                    'text_main'        => '#0F172A',
                    'text_secondary'   => '#475569',
                    'border'           => '#CBD5E1',
                    'success'          => '#16A34A',
                    'warning'          => '#D97706',
                    'error'            => '#DC2626',
                ],
            ],
            'minimal_light' => [
                'name' => 'Minimal Light',
                'desc' => 'Clean white and subtle neutral grey',
                'mode' => 'light',
                'colors' => [
                    'bg_main'          => '#FAFAFA',
                    'bg_secondary'     => '#FFFFFF',
                    'card_bg'          => '#FFFFFF',
                    'card_elevated'    => '#F4F4F5',
                    'accent_primary'   => '#18181B',
                    'accent_secondary' => '#4F46E5',
                    'accent_highlight' => '#52525B',
                    'text_main'        => '#18181B',
                    'text_secondary'   => '#52525B',
                    'border'           => '#E4E4E7',
                    'success'          => '#15803D',
                    'warning'          => '#B45309',
                    'error'            => '#B91C1C',
                ],
            ],
            'graphite_black' => [
                'name' => 'Graphite Black',
                'desc' => 'Black, charcoal and refined silver',
                'mode' => 'dark',
                'colors' => [
                    'bg_main'          => '#09090B',
                    'bg_secondary'     => '#121215',
                    'card_bg'          => '#18181C',
                    'card_elevated'    => '#222228',
                    'accent_primary'   => '#E4E4E7',
                    'accent_secondary' => '#A1A1AA',
                    'accent_highlight' => '#F4F4F5',
                    'text_main'        => '#FAFAFA',
                    'text_secondary'   => '#A1A1AA',
                    'border'           => '#2E2E36',
                    'success'          => '#22C55E',
                    'warning'          => '#F59E0B',
                    'error'            => '#EF4444',
                ],
            ],
            'emerald_tech' => [
                'name' => 'Emerald Technology',
                'desc' => 'Deep forest green and vibrant emerald',
                'mode' => 'dark',
                'colors' => [
                    'bg_main'          => '#061510',
                    'bg_secondary'     => '#0A2018',
                    'card_bg'          => '#0E2A20',
                    'card_elevated'    => '#14382B',
                    'accent_primary'   => '#10B981',
                    'accent_secondary' => '#2DD4BF',
                    'accent_highlight' => '#6EE7B7',
                    'text_main'        => '#ECFDF5',
                    'text_secondary'   => '#8EB5A4',
                    'border'           => '#1E4638',
                    'success'          => '#34D399',
                    'warning'          => '#FBBF24',
                    'error'            => '#F87171',
                ],
            ],
            'sunset_gradient' => [
                'name' => 'Sunset Gradient',
                'desc' => 'Rich purple, warm orange and pink',
                'mode' => 'dark',
                'colors' => [
                    'bg_main'          => '#140C1E',
                    'bg_secondary'     => '#1C112B',
                    'card_bg'          => '#241636',
                    'card_elevated'    => '#2E1C44',
                    'accent_primary'   => '#F97316',
                    'accent_secondary' => '#EC4899',
                    'accent_highlight' => '#C084FC',
                    'text_main'        => '#FDF4FF',
                    'text_secondary'   => '#C4A8D1',
                    'border'           => '#3E2759',
                    'success'          => '#22C55E',
                    'warning'          => '#FACC15',
                    'error'            => '#FB7185',
                ],
            ],
            'aurora' => [
                'name' => 'Aurora',
                'desc' => 'Midnight canvas with blue, violet and turquoise',
                'mode' => 'dark',
                'colors' => [
                    'bg_main'          => '#080D1A',
                    'bg_secondary'     => '#0E1629',
                    'card_bg'          => '#131D36',
                    'card_elevated'    => '#192647',
                    'accent_primary'   => '#6366F1',
                    'accent_secondary' => '#14B8A6',
                    'accent_highlight' => '#A855F7',
                    'text_main'        => '#F1F5F9',
                    'text_secondary'   => '#94A3B8',
                    'border'           => '#233256',
                    'success'          => '#10B981',
                    'warning'          => '#F59E0B',
                    'error'            => '#EF4444',
                ],
            ],
            'custom' => [
                'name' => 'Custom Theme',
                'desc' => 'Administrator-defined palette',
                'mode' => 'dark',
                'colors' => [
                    'bg_main'          => '#0B1020',
                    'bg_secondary'     => '#111827',
                    'card_bg'          => '#151E32',
                    'card_elevated'    => '#1B2740',
                    'accent_primary'   => '#7C3AED',
                    'accent_secondary' => '#06B6D4',
                    'accent_highlight' => '#A78BFA',
                    'text_main'        => '#F8FAFC',
                    'text_secondary'   => '#94A3B8',
                    'border'           => '#26344D',
                    'success'          => '#22C55E',
                    'warning'          => '#F59E0B',
                    'error'            => '#EF4444',
                ],
            ],
        ];
    }

    public static function layoutPresets(): array {
        return [
            'modern_developer' => ['name' => 'Modern Developer Portfolio', 'font' => 'Inter', 'radius' => '14px', 'card_style' => 'glass', 'btn_style' => 'gradient', 'hero_style' => 'split', 'page_width' => '1280px', 'spacing' => 'normal', 'theme' => 'midnight_purple'],
            'premium_engineer' => ['name' => 'Premium Software Engineer', 'font' => 'Plus Jakarta Sans', 'radius' => '12px', 'card_style' => 'elevated', 'btn_style' => 'gradient', 'hero_style' => 'split', 'page_width' => '1280px', 'spacing' => 'airy', 'theme' => 'aurora'],
            'minimal_pro'      => ['name' => 'Minimal Professional', 'font' => 'Inter', 'radius' => '8px', 'card_style' => 'bordered', 'btn_style' => 'solid', 'hero_style' => 'centered', 'page_width' => '1140px', 'spacing' => 'normal', 'theme' => 'minimal_light'],
            'creative_tech'    => ['name' => 'Creative Technology', 'font' => 'Space Grotesk', 'radius' => '18px', 'card_style' => 'glass', 'btn_style' => 'pill', 'hero_style' => 'editorial', 'page_width' => '1360px', 'spacing' => 'airy', 'theme' => 'sunset_gradient'],
            'cybersecurity'    => ['name' => 'Cybersecurity Inspired', 'font' => 'JetBrains Mono', 'radius' => '6px', 'card_style' => 'bordered', 'btn_style' => 'outline', 'hero_style' => 'split', 'page_width' => '1280px', 'spacing' => 'compact', 'theme' => 'cyber_neon'],
            'digital_agency'   => ['name' => 'Digital Agency', 'font' => 'Plus Jakarta Sans', 'radius' => '16px', 'card_style' => 'elevated', 'btn_style' => 'gradient', 'hero_style' => 'centered', 'page_width' => '1400px', 'spacing' => 'airy', 'theme' => 'deep_ocean'],
            'corporate_it'     => ['name' => 'Corporate IT', 'font' => 'Inter', 'radius' => '10px', 'card_style' => 'solid', 'btn_style' => 'solid', 'hero_style' => 'split', 'page_width' => '1240px', 'spacing' => 'normal', 'theme' => 'royal_blue'],
        ];
    }

    public static function defaults(): array {
        $presets = self::presets();
        return [
            'active_theme'          => self::DEFAULT_THEME,
            'admin_theme'           => 'royal_blue',
            'allow_visitor_switch'  => '1',
            'enabled_themes'        => array_keys($presets),
            'custom_colors'         => $presets['midnight_purple']['colors'],
            'layout_preset'         => 'modern_developer',
            'font_family'           => 'Inter',
            'font_size'             => '16px',
            'border_radius'         => '14px',
            'card_style'            => 'glass',      // glass | solid | bordered | elevated
            'btn_style'             => 'gradient',   // gradient | solid | pill | outline
            'header_style'          => 'glass',      // glass | solid | minimal
            'nav_layout'            => 'standard',   // standard | centered | compact
            'footer_layout'         => 'columns',    // columns | minimal | centered
            'hero_style'            => 'split',      // split | centered | editorial
            'page_width'            => '1280px',
            'section_spacing'       => 'normal',     // compact | normal | airy
        ];
    }

    public static function sanitizeHex(?string $value, string $fallback): string {
        $v = trim((string)$value);
        return preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtoupper($v) : $fallback;
    }

    public static function load(PDO $db): array {
        static $cache = null;
        if ($cache !== null) return $cache;
        $cfg = self::defaults();
        try {
            $rows = $db->query("SELECT setting_key, setting_value FROM tp_theme_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach ($rows as $k => $v) {
                if ($k === 'enabled_themes' || $k === 'custom_colors') {
                    $decoded = json_decode((string)$v, true);
                    if (is_array($decoded)) $cfg[$k] = $decoded;
                } elseif (array_key_exists($k, $cfg)) {
                    $cfg[$k] = $v;
                }
            }
        } catch (Throwable $e) {
            // Table may not exist on first boot before migration
        }
        $presets = self::presets();
        if (!isset($presets[$cfg['active_theme']])) $cfg['active_theme'] = self::DEFAULT_THEME;
        if (!isset($presets[$cfg['admin_theme']])) $cfg['admin_theme'] = 'royal_blue';
        $cache = $cfg;
        return $cfg;
    }

    public static function save(PDO $db, array $values): void {
        $stmt = $db->prepare("INSERT INTO tp_theme_settings (setting_key, setting_value) VALUES (?, ?)
                              ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        foreach ($values as $k => $v) {
            if (is_array($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE);
            $stmt->execute([$k, (string)$v]);
        }
    }

    /** Resolves which theme slug should render right now (respects visitor cookie only if allowed). */
    public static function resolveActive(array $cfg, string $scope = 'public'): string {
        if ($scope === 'admin') return $cfg['admin_theme'];
        $presets = self::presets();
        $enabled = array_values(array_filter((array)$cfg['enabled_themes'], fn($id) => isset($presets[$id])));
        if (!$enabled) $enabled = [self::DEFAULT_THEME];
        if (($cfg['allow_visitor_switch'] ?? '1') === '1' && !empty($_COOKIE['tm_theme'])) {
            $req = preg_replace('/[^a-z0-9_]/', '', strtolower((string)$_COOKIE['tm_theme']));
            if (in_array($req, $enabled, true)) return $req;
        }
        return $cfg['active_theme'];
    }

    public static function colorsFor(array $cfg, string $slug): array {
        $presets = self::presets();
        if ($slug === 'custom') {
            $base = $presets['midnight_purple']['colors'];
            $custom = (array)($cfg['custom_colors'] ?? []);
            foreach (self::COLOR_KEYS as $k) {
                $base[$k] = self::sanitizeHex($custom[$k] ?? '', $base[$k]);
            }
            return $base;
        }
        return $presets[$slug]['colors'] ?? $presets[self::DEFAULT_THEME]['colors'];
    }

    public static function modeFor(array $cfg, string $slug): string {
        $presets = self::presets();
        if ($slug === 'custom') {
            $bg = self::colorsFor($cfg, 'custom')['bg_main'];
            $r = hexdec(substr($bg, 1, 2));
            $g = hexdec(substr($bg, 3, 2));
            $b = hexdec(substr($bg, 5, 2));
            return (($r * 299 + $g * 587 + $b * 114) / 1000) > 140 ? 'light' : 'dark';
        }
        return $presets[$slug]['mode'] ?? 'dark';
    }

    /** Generates safe inline CSS variables mapping both new --tm-* and legacy variables. */
    public static function renderStyleTag(PDO $db, string $scope = 'public', ?string $overrideSlug = null): string {
        $cfg = self::load($db);
        $slug = $overrideSlug && isset(self::presets()[$overrideSlug]) ? $overrideSlug : self::resolveActive($cfg, $scope);
        $c = self::colorsFor($cfg, $slug);
        $mode = self::modeFor($cfg, $slug);

        $spacingMap = ['compact' => '64px', 'normal' => '90px', 'airy' => '120px'];
        $spacing = $spacingMap[$cfg['section_spacing'] ?? 'normal'] ?? '90px';
        $radius = preg_match('/^\d{1,2}px$/', $cfg['border_radius'] ?? '') ? $cfg['border_radius'] : '14px';
        $pageWidth = preg_match('/^\d{3,4}px$/', $cfg['page_width'] ?? '') ? $cfg['page_width'] : '1280px';
        $fontSize = preg_match('/^\d{2}px$/', $cfg['font_size'] ?? '') ? $cfg['font_size'] : '16px';
        $allowedFonts = ['Inter', 'Plus Jakarta Sans', 'Space Grotesk', 'JetBrains Mono', 'Poppins', 'DM Sans'];
        $font = in_array($cfg['font_family'] ?? 'Inter', $allowedFonts, true) ? $cfg['font_family'] : 'Inter';

        // Pick readable text on accent buttons for light/neon themes
        $ar = hexdec(substr($c['accent_primary'], 1, 2));
        $ag = hexdec(substr($c['accent_primary'], 3, 2));
        $ab = hexdec(substr($c['accent_primary'], 5, 2));
        $onAccent = (($ar * 299 + $ag * 587 + $ab * 114) / 1000) > 175 ? '#0B1020' : '#FFFFFF';

        $css = ":root, html[data-tm-theme], html[data-theme=\"dark\"], html[data-theme=\"light\"] {\n";
        $css .= "  --tm-bg-main: {$c['bg_main']};\n";
        $css .= "  --tm-bg-secondary: {$c['bg_secondary']};\n";
        $css .= "  --tm-card-bg: {$c['card_bg']};\n";
        $css .= "  --tm-card-elevated: {$c['card_elevated']};\n";
        $css .= "  --tm-accent-primary: {$c['accent_primary']};\n";
        $css .= "  --tm-accent-secondary: {$c['accent_secondary']};\n";
        $css .= "  --tm-accent-highlight: {$c['accent_highlight']};\n";
        $css .= "  --tm-on-accent: {$onAccent};\n";
        $css .= "  --tm-text-main: {$c['text_main']};\n";
        $css .= "  --tm-text-secondary: {$c['text_secondary']};\n";
        $css .= "  --tm-border: {$c['border']};\n";
        $css .= "  --tm-success: {$c['success']};\n";
        $css .= "  --tm-warning: {$c['warning']};\n";
        $css .= "  --tm-error: {$c['error']};\n";
        $css .= "  --tm-radius: {$radius};\n";
        $css .= "  --tm-page-width: {$pageWidth};\n";
        $css .= "  --tm-section-space: {$spacing};\n";
        $css .= "  --tm-font-size: {$fontSize};\n";
        $css .= "  --tm-font-main: '{$font}', 'Inter', system-ui, -apple-system, sans-serif;\n";
        // Seamless mapping onto legacy portfolio/admin CSS variables
        $css .= "  --bg-color: {$c['bg_main']};\n";
        $css .= "  --bg: {$c['bg_main']};\n";
        $css .= "  --card-bg: {$c['card_bg']};\n";
        $css .= "  --primary-navy: " . ($mode === 'dark' ? $c['text_main'] : '#0B1F3A') . ";\n";
        $css .= "  --primary-blue: {$c['accent_primary']};\n";
        $css .= "  --accent-cyan: {$c['accent_secondary']};\n";
        $css .= "  --text-main: {$c['text_main']};\n";
        $css .= "  --text-secondary: {$c['text_secondary']};\n";
        $css .= "  --border: {$c['border']};\n";
        $css .= "  --font-main: '{$font}', 'Inter', system-ui, -apple-system, sans-serif;\n";
        $css .= "  --radius: {$radius};\n";
        $css .= "}\n";
        return '<style id="tm-theme-vars">' . "\n" . $css . '</style>' . "\n";
    }

    /** HTML attributes for <html> so CSS applies card/btn/header/hero styles cleanly. */
    public static function htmlAttrs(PDO $db, string $scope = 'public'): string {
        $cfg = self::load($db);
        $slug = self::resolveActive($cfg, $scope);
        $mode = self::modeFor($cfg, $slug);
        $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        return 'data-theme="' . $e($mode) . '"'
             . ' data-tm-theme="' . $e($slug) . '"'
             . ' data-tm-card="' . $e($cfg['card_style'] ?? 'glass') . '"'
             . ' data-tm-btn="' . $e($cfg['btn_style'] ?? 'gradient') . '"'
             . ' data-tm-header="' . $e($cfg['header_style'] ?? 'glass') . '"'
             . ' data-tm-hero="' . $e($cfg['hero_style'] ?? 'split') . '"'
             . ' data-tm-nav="' . $e($cfg['nav_layout'] ?? 'standard') . '"'
             . ' data-tm-footer="' . $e($cfg['footer_layout'] ?? 'columns') . '"';
    }

    /** Compact public theme switcher dropdown (shown only when visitors are allowed to switch). */
    public static function switcherHtml(PDO $db): string {
        $cfg = self::load($db);
        if (($cfg['allow_visitor_switch'] ?? '1') !== '1') return '';
        $presets = self::presets();
        $enabled = array_values(array_filter((array)$cfg['enabled_themes'], fn($id) => isset($presets[$id])));
        if (count($enabled) < 2) return '';
        $active = self::resolveActive($cfg, 'public');
        $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $html = '<div class="tm-theme-picker" title="Switch Theme">';
        $html .= '<select id="tm-theme-select" class="tm-theme-select" aria-label="Select website theme">';
        foreach ($enabled as $id) {
            $sel = $id === $active ? ' selected' : '';
            $html .= '<option value="' . $e($id) . '"' . $sel . '>' . $e($presets[$id]['name']) . '</option>';
        }
        $html .= '</select></div>';
        return $html;
    }
}
