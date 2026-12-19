<?php
// app/Helpers/Runner.php
// "Run" buttons for code (snippets and lab key code). The code always runs in the
// visitor's own browser (sandbox / web worker) – never on the server.

class Runner {
    /** How a language is run: js, html, css, python, sql, output (show the saved result) or null */
    public static function mode($language, $expectedOutput = '') {
        $l = strtolower((string)$language);
        $map = ['javascript' => 'js', 'js' => 'js', 'html' => 'html', 'css' => 'css', 'python' => 'python', 'sql' => 'sql'];
        if (isset($map[$l])) return $map[$l];
        return trim((string)$expectedOutput) !== '' ? 'output' : null;
    }

    /** data-* attributes for the code card */
    public static function attrs($mode, $setup, $output) {
        if (!$mode) return '';
        return ' data-run="' . $mode . '" data-setup-b64="' . base64_encode((string)$setup) . '" data-output-b64="' . base64_encode((string)$output) . '"';
    }

    /** Buttons + output panel (put inside the card, after .snippet-code) */
    public static function controls($mode, callable $t) {
        if (!$mode) return '';
        $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $engines = ['js' => 'JavaScript', 'html' => 'HTML', 'css' => 'CSS', 'python' => 'Python', 'sql' => 'SQL'];
        $note = $mode === 'output' ? $t('run_example_note', 'Example output') : $t('run_engine_note', 'Runs safely in your browser') . ' · ' . $engines[$mode];
        $edit = $mode === 'output' ? '' : '<button type="button" class="run-btn run-edit" data-edit-btn><i class="fas fa-pen"></i> <span>' . $e($t('run_edit', 'Edit')) . '</span></button>'
              . '<button type="button" class="run-btn" data-reset-btn hidden><i class="fas fa-undo"></i> ' . $e($t('run_reset', 'Reset')) . '</button>';
        return '<div class="run-bar">'
             . '<button type="button" class="run-btn run-go" data-run-btn><i class="fas fa-play"></i> <span>' . $e($mode === 'output' ? $t('run_show', 'Show result') : $t('run_run', 'Run')) . '</span></button>'
             . '<button type="button" class="run-btn run-stop" data-stop-btn hidden><i class="fas fa-stop"></i> ' . $e($t('run_stop', 'Stop')) . '</button>'
             . $edit
             . '<span class="run-note"><i class="fas fa-shield-alt"></i> ' . $e($note) . '</span>'
             . '</div>'
             . '<div class="run-output" hidden aria-live="polite">'
             . '<div class="run-head"><span><i class="fas fa-terminal"></i> ' . $e($t('run_output', 'Output')) . '</span><span class="run-status"></span>'
             . '<button type="button" class="run-clear" data-clear-btn aria-label="' . $e($t('run_clear', 'Clear')) . '"><i class="fas fa-times"></i></button></div>'
             . '<div class="run-preview" hidden></div><div class="run-body"></div></div>';
    }

    /** Texts used by runner.js */
    public static function i18n(callable $t) {
        return [
            'run_running' => $t('run_running', 'Running…'),
            'run_loading_py' => $t('run_loading_py', 'Loading Python… (first time only, about 10 MB)'),
            'run_loading_sql' => $t('run_loading_sql', 'Loading the SQL engine…'),
            'run_done' => $t('run_done', 'Finished in %s s'),
            'run_no_output' => $t('run_no_output', '(no output)'),
            'run_timeout' => $t('run_timeout', 'Stopped: it took longer than %d seconds.'),
            'run_stopped' => $t('run_stopped', 'Stopped.'),
            'run_load_fail' => $t('run_load_fail', 'Could not load the engine. Check your internet connection and try again.'),
            'run_sql_note' => $t('run_sql_note', 'Practice database (SQLite) with sample tables: students, orders.'),
            'run_rows' => $t('run_rows', '%d row(s)'),
            'run_changed' => $t('run_changed', '%d row(s) changed'),
            'run_example' => $t('run_example', 'Example output – this language runs on a server, so the result is shown here.'),
            'run_edit' => $t('run_edit', 'Edit'),
            'run_editing' => $t('run_editing', 'Editing'),
            'run_preview' => $t('run_preview', 'Preview'),
            'run_wait' => $t('run_wait', 'Another example is still running. Please wait a moment.'),
        ];
    }
}
