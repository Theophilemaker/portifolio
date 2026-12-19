<?php
// app/Helpers/Skills.php
// Links each skill to the projects that use it (so a skill shows real proof).

class Skills {
    const LEVELS = ['Beginner' => 1, 'Intermediate' => 2, 'Advanced' => 3, 'Expert' => 4];

    /** "Vue.js" -> "vue", "HTML5" -> "html", "Node JS" -> "node", "JS" -> "javascript" */
    public static function norm($s) {
        $s = mb_strtolower(trim((string)$s));
        if ($s === 'js') return 'javascript';
        $s = preg_replace('/(.)\.?\s?js$/', '$1', $s);        // vue.js, node js -> vue, node
        $s = preg_replace('/[^a-z0-9+#]+/', '', $s);
        $s = preg_replace('/\d+$/', '', $s) ?: $s;            // html5, css3 -> html, css
        $alias = ['ecmascript' => 'javascript', 'postgres' => 'postgresql', 'mariadb' => 'mysql', 'golang' => 'go', 'ts' => 'typescript', 'py' => 'python'];
        return $alias[$s] ?? $s;
    }

    /** Words that identify a skill: parts of its name ("PHP & MySQL" -> php, mysql) + its extra keywords */
    public static function tokens(array $skill) {
        $parts = preg_split('/\s*(?:&|,|\/|\band\b|\(|\))\s*/i', (string)$skill['name']);
        $parts = array_merge($parts, explode(',', (string)($skill['keywords'] ?? '')));
        $out = [];
        foreach ($parts as $p) {
            $n = self::norm($p);
            if ($n !== '') $out[$n] = true;
        }
        return array_keys($out);
    }

    /** Projects whose technologies include one of the skill's words */
    public static function projectsFor(array $skill, array $projects) {
        $tokens = self::tokens($skill);
        if (!$tokens) return [];
        $found = [];
        foreach ($projects as $p) {
            foreach (explode(',', (string)$p['technologies']) as $tech) {
                if (in_array(self::norm($tech), $tokens, true)) { $found[] = $p; break; }
            }
        }
        return $found;
    }

    public static function level($label) { return self::LEVELS[$label] ?? 2; }
}
