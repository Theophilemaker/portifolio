<?php
// app/Helpers/Visibility.php
// Dedicated Website Visibility & Feature Controls.
// IMPORTANT: UI visibility (vis_*) is ALWAYS separated from server-side functional policy (feat_*).
// Hiding a button NEVER deletes accounts or replaces server-side authorization checks.

class Visibility {
    public static function uiControls(): array {
        return [
            'auth' => [
                'label' => 'Authentication & Navigation Controls',
                'items' => [
                    'login_btn'           => ['Login button', 'Show or hide the public Login button in navigation'],
                    'register_btn'        => ['Register button', 'Show or hide the public Register button'],
                    'pwa_install_btn'     => ['PWA Install button', 'Show or hide the Install App button'],
                    'client_portal_link'  => ['Client portal link', 'Show or hide the Client Portal link in nav/footer'],
                    'admin_login_link'    => ['Admin login link', 'Show or hide the Admin login shortcut link'],
                    'user_profile_link'   => ['User profile link', 'Show or hide profile dropdown link when logged in'],
                    'account_nav'         => ['Account navigation', 'Show or hide account menu area'],
                    'newsletter_box'      => ['Newsletter subscription', 'Show or hide newsletter signup boxes'],
                    'ai_assistant_btn'    => ['AI assistant button', 'Show or hide the floating AI chat button'],
                    'voice_assistant_btn' => ['Voice assistant button', 'Show or hide the microphone button in AI assistant'],
                    'contact_btn'         => ['Contact button', 'Show or hide the primary Hire Me / Contact button'],
                    'social_links'        => ['Social media links', 'Show or hide social media icons'],
                ],
            ],
            'sections' => [
                'label' => 'Public Page Sections & Tools',
                'items' => [
                    'hero_section'       => ['Hero section', 'Main introduction banner'],
                    'profile_photo'      => ['Profile photograph', 'Hero avatar photograph'],
                    'statistics'         => ['Statistics counters', 'Animated portfolio metrics'],
                    'skills_section'     => ['Skills section', 'Categorized technical skills'],
                    'projects_section'   => ['Projects section', 'Project showcase gallery'],
                    'services_section'   => ['Services section', 'IT services & offerings'],
                    'experience_section' => ['Experience timeline', 'Work experience history'],
                    'education_section'  => ['Education section', 'Academic background'],
                    'certificates'       => ['Certificates section', 'Certificates & verification'],
                    'articles_section'   => ['Blog / Articles', 'Published technical articles'],
                    'testimonials'       => ['Testimonials', 'Client reviews and ratings'],
                    'developer_lab'      => ['Developer Lab', 'Interactive labs & code runner'],
                    'api_docs_link'      => ['API documentation', 'Public API docs link'],
                    'knowledge_base'     => ['Knowledge base', 'FAQs & tutorials link'],
                    'footer_sections'    => ['Footer sections', 'Footer links and tools'],
                    'floating_widgets'   => ['Floating widgets', 'WhatsApp, back-to-top, and floating helpers'],
                    'achievements_link'  => ['Achievements', 'Developer achievements badge page link'],
                    'business_card_link' => ['Digital business card', 'QR digital contact card link'],
                ],
            ],
        ];
    }

    public static function policyControls(): array {
        return [
            'allow_client_registration' => ['Allow client registration', 'When OFF, registration endpoints reject new accounts on the server (HTTP 403).'],
            'allow_client_login'        => ['Allow client login', 'When OFF, client sign-in is paused without deleting existing client records.'],
            'allow_pwa_install'         => ['Allow PWA installation prompt', 'When OFF, hides the install prompt (PWA manifest/SW remain intact).'],
            'allow_ai_assistant'        => ['Enable AI assistant backend', 'When OFF, api/ai-chat.php refuses chat requests server-side.'],
            'allow_voice_assistant'     => ['Enable voice assistant (Web Speech)', 'When OFF, microphone/TTS controls are disabled.'],
        ];
    }

    public static function defaultOrder(): array {
        return [
            'hero', 'about', 'journey', 'skills', 'bring', 'services', 'pricing', 'quote',
            'booking', 'projects', 'github', 'labs-home', 'snippets', 'experience',
            'education', 'certificates', 'articles', 'testimonials', 'faq', 'guestbook', 'contact',
        ];
    }

    public static function defaultUi(): array {
        return [
            'login_btn'           => '0',
            'register_btn'        => '0',
            'pwa_install_btn'     => '1',
            'client_portal_link'  => '1',
            'admin_login_link'    => '0',
            'user_profile_link'   => '1',
            'account_nav'         => '1',
            'newsletter_box'      => '1',
            'ai_assistant_btn'    => '1',
            'voice_assistant_btn' => '1',
            'contact_btn'         => '1',
            'social_links'        => '1',
            'hero_section'        => '1',
            'profile_photo'       => '1',
            'statistics'          => '1',
            'skills_section'      => '1',
            'projects_section'    => '1',
            'services_section'    => '1',
            'experience_section'  => '1',
            'education_section'   => '1',
            'certificates'        => '1',
            'articles_section'    => '1',
            'testimonials'        => '1',
            'developer_lab'       => '1',
            'api_docs_link'       => '1',
            'knowledge_base'      => '1',
            'footer_sections'     => '1',
            'floating_widgets'    => '1',
            'achievements_link'   => '1',
            'business_card_link'  => '1',
        ];
    }

    public static function defaultPolicy(): array {
        return [
            'allow_client_registration' => '1',
            'allow_client_login'        => '1',
            'allow_pwa_install'         => '1',
            'allow_ai_assistant'        => '1',
            'allow_voice_assistant'     => '1',
        ];
    }

    public static function all(PDO $db): array {
        static $cache = null;
        if ($cache !== null) return $cache;
        $ui = self::defaultUi();
        $policy = self::defaultPolicy();
        $order = self::defaultOrder();
        try {
            $rows = $db->query("SELECT setting_key, setting_value FROM tp_visibility_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach ($rows as $k => $v) {
                if (array_key_exists($k, $ui)) $ui[$k] = $v === '1' ? '1' : '0';
                elseif (array_key_exists($k, $policy)) $policy[$k] = $v === '1' ? '1' : '0';
                elseif ($k === 'section_order') {
                    $dec = json_decode((string)$v, true);
                    if (is_array($dec) && $dec) $order = array_values(array_intersect($dec, self::defaultOrder()));
                }
            }
        } catch (Throwable $e) {
            // Safe defaults before migration
        }
        // Keep legacy tp_site_settings show_stats consistent if explicitly disabled
        $cache = ['ui' => $ui, 'policy' => $policy, 'order' => $order];
        return $cache;
    }

    public static function show(PDO $db, string $key): bool {
        $all = self::all($db);
        return ($all['ui'][$key] ?? '1') === '1';
    }

    public static function allowed(PDO $db, string $policyKey): bool {
        $all = self::all($db);
        return ($all['policy'][$policyKey] ?? '1') === '1';
    }

    public static function save(PDO $db, array $uiValues, array $policyValues, ?array $order = null): void {
        $stmt = $db->prepare("INSERT INTO tp_visibility_settings (setting_key, setting_value) VALUES (?, ?)
                              ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        foreach (array_keys(self::defaultUi()) as $k) {
            $stmt->execute([$k, !empty($uiValues[$k]) ? '1' : '0']);
        }
        foreach (array_keys(self::defaultPolicy()) as $k) {
            $stmt->execute([$k, !empty($policyValues[$k]) ? '1' : '0']);
        }
        if ($order !== null) {
            $clean = array_values(array_intersect($order, self::defaultOrder()));
            foreach (self::defaultOrder() as $sec) {
                if (!in_array($sec, $clean, true)) $clean[] = $sec;
            }
            $stmt->execute(['section_order', json_encode($clean)]);
        }
    }

    /** Generates safe CSS visibility rules + section order payload for public/index.php */
    public static function renderPublicRules(PDO $db): string {
        $all = self::all($db);
        $ui = $all['ui'];
        $map = [
            'hero_section'       => '#home',
            'profile_photo'      => '.hero-image, .profile-img',
            'statistics'         => '#journey',
            'skills_section'     => '#skills',
            'projects_section'   => '#projects',
            'services_section'   => '#services',
            'experience_section' => '#experience',
            'education_section'  => '#education',
            'certificates'       => '#certificates',
            'articles_section'   => '#articles',
            'testimonials'       => '#testimonials',
            'developer_lab'      => '#labs-home',
            'knowledge_base'     => '#faq',
            'floating_widgets'   => '.wa-float, #back-to-top',
            'social_links'       => '.hero-socials, .social-links-grid',
            'footer_sections'    => '.footer',
        ];
        $hideSelectors = [];
        foreach ($map as $key => $sel) {
            if (($ui[$key] ?? '1') !== '1') $hideSelectors[] = $sel;
        }
        $out = '';
        if ($hideSelectors) {
            $out .= '<style id="tm-vis-rules">' . implode(', ', $hideSelectors) . " { display: none !important; }</style>\n";
        }
        $orderJson = json_encode($all['order'], JSON_HEX_TAG | JSON_HEX_AMP);
        $out .= "<script>window.TM_SECTION_ORDER={$orderJson};</script>\n";
        return $out;
    }
}
