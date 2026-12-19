<?php
// app/Helpers/PageExtras.php - shared bits for every public page (app install, accessibility, search texts)

class PageExtras {
    /** Put inside <head> */
    public static function head() {
        // Apply accessibility choices before the page is drawn (no flash)
        return '<link rel="manifest" href="manifest.php">' . "\n"
             . '    <meta name="theme-color" content="#0b1220">' . "\n"
             . '    <link rel="apple-touch-icon" href="assets/icons/icon-192.png">' . "\n"
             . '    <script>try{var p=JSON.parse(localStorage.getItem("a11y")||"{}"),h=document.documentElement;if(p.text)h.classList.add("a11y-text-"+p.text);["contrast","motion","links","readable"].forEach(function(k){if(p[k])h.classList.add("a11y-"+k)})}catch(e){}</script>';
    }

    /** Texts for palette.js (search, accessibility) */
    public static function i18n(callable $t) {
        $keys = [
            'search_title' => 'Search', 'search_ph' => 'Search projects, skills, articles…', 'search_quick' => 'Quick actions', 'search_none' => 'Nothing found. Try another word.',
            'search_move' => 'move', 'search_open' => 'open', 'search_projects' => 'Projects', 'search_articles' => 'Articles', 'search_labs' => 'Labs', 'search_skills' => 'Skills',
            'search_certs' => 'Certificates', 'search_services' => 'Services', 'search_faq' => 'Questions', 'search_uses' => 'Tools I use',
            'act_projects' => 'See my projects', 'act_book' => 'Book a call', 'act_quote' => 'Get a price estimate', 'act_contact' => 'Contact me', 'act_cv' => 'Open my CV',
            'act_terminal' => 'Open the developer terminal', 'act_a11y' => 'Accessibility options', 'act_theme' => 'Switch light / dark theme', 'act_uses' => 'Tools I use',
            'a11y_title' => 'Accessibility', 'a11y_text' => 'Text size', 'a11y_contrast' => 'High contrast', 'a11y_motion' => 'Stop animations', 'a11y_links' => 'Underline links',
            'a11y_readable' => 'Easy-to-read text', 'a11y_reset' => 'Reset all', 'close' => 'Close',
        ];
        $out = [];
        foreach ($keys as $k => $f) $out[$k] = $t($k, $f);
        return $out;
    }
}
