<?php
// app/Helpers/Labs.php - shared lab card (Labs page + homepage strip)
require_once __DIR__ . '/Text.php';

class Labs {
    const STATUSES = ['stable' => 'Stable', 'wip' => 'Work in progress', 'experiment' => 'Experiment'];
    const DIFFICULTIES = ['beginner' => 'Beginner-friendly', 'intermediate' => 'Intermediate', 'advanced' => 'Advanced'];

    public static function techs(array $lab) {
        return array_values(array_filter(array_map('trim', explode(',', (string)($lab['technologies'] ?? '')))));
    }

    public static function statusLabel($key, $t) {
        return $t('lab_st_' . $key, self::STATUSES[$key] ?? self::STATUSES['stable']);
    }

    public static function diffLabel($key, $t) {
        return isset(self::DIFFICULTIES[$key]) ? $t('lab_df_' . $key, self::DIFFICULTIES[$key]) : '';
    }

    /** One lab card. $likes = [count, likedByMe] */
    public static function card(array $lab, callable $t, array $likes = [0, false], $extraClass = '') {
        $e = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
        $techs = self::techs($lab);
        $status = isset(self::STATUSES[$lab['status'] ?? '']) ? $lab['status'] : 'stable';
        $url = Text::labUrl($lab);
        $demo = trim((string)$lab['demo_url']);
        $hasDemo = $demo !== '' && $demo !== '#' && preg_match('~^https?://~i', $demo);
        $hasGit = !empty($lab['github_url']) && $lab['github_url'] !== '#';
        [$likeN, $liked] = $likes;
        ob_start(); ?>
        <article class="lab-card <?= $e($extraClass) ?>" data-category="<?= $e($lab['category']) ?>" data-search="<?= $e(mb_strtolower($lab['title'] . ' ' . $lab['description'] . ' ' . implode(' ', $techs) . ' ' . $lab['category'])) ?>">
            <a href="<?= $e($url) ?>" class="lab-img-wrapper" tabindex="-1" aria-hidden="true">
                <?php if (!empty($lab['image_path'])): ?><img src="<?= $e($lab['image_path']) ?>" alt="" loading="lazy">
                <?php else: ?><div class="lab-img-placeholder"><i class="fas fa-flask"></i></div><?php endif; ?>
                <span class="lab-status st-<?= $status ?>"><?= $e(self::statusLabel($status, $t)) ?></span>
                <?php if (!empty($lab['is_featured'])): ?><span class="lab-featured"><i class="fas fa-star"></i></span><?php endif; ?>
            </a>
            <div class="lab-info">
                <div class="lab-top">
                    <span class="lab-category"><?= $e($lab['category']) ?></span>
                    <?php if ($d = self::diffLabel($lab['difficulty'] ?? '', $t)): ?><span class="lab-diff df-<?= $e($lab['difficulty']) ?>"><?= $e($d) ?></span><?php endif; ?>
                </div>
                <h3><a href="<?= $e($url) ?>"><?= $e($lab['title']) ?></a></h3>
                <p><?= $e($lab['description']) ?></p>
                <?php if ($techs): ?><div class="tech-chips-small"><?php foreach (array_slice($techs, 0, 5) as $tc): ?><span><?= $e($tc) ?></span><?php endforeach; ?></div><?php endif; ?>
                <div class="engage-row">
                    <span class="engage-views"><i class="far fa-eye"></i> <?= number_format((int)($lab['views'] ?? 0)) ?></span>
                    <button type="button" class="like-btn<?= $liked ? ' liked' : '' ?>" data-like="lab" data-id="<?= (int)$lab['id'] ?>" aria-pressed="<?= $liked ? 'true' : 'false' ?>" aria-label="<?= $e($t('like', 'Like')) ?>"><i class="<?= $liked ? 'fas' : 'far' ?> fa-heart"></i> <span class="like-count"><?= (int)$likeN ?></span></button>
                </div>
                <div class="lab-actions">
                    <?php if ($hasDemo): ?><button type="button" class="btn-project-live" data-lab-try="<?= $e($demo) ?>" data-lab-id="<?= (int)$lab['id'] ?>" data-lab-title="<?= $e($lab['title']) ?>"><i class="fas fa-play"></i> <?= $e($t('lab_try', 'Try it here')) ?></button><?php endif; ?>
                    <a href="<?= $e($url) ?>" class="btn-project-git"><i class="fas fa-info-circle"></i> <?= $e($t('proj_details', 'Details')) ?></a>
                    <?php if ($hasGit): ?><a href="<?= $e($lab['github_url']) ?>" class="btn-project-git" target="_blank" rel="noopener" data-lab-code="<?= (int)$lab['id'] ?>" aria-label="GitHub"><i class="fab fa-github"></i></a><?php endif; ?>
                </div>
            </div>
        </article>
        <?php return ob_get_clean();
    }

    /** Pop-up used by "Try it here" (put once per page) */
    public static function modal(callable $t) {
        $e = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
        return '<div class="modal-overlay lab-modal" id="lab-modal" role="dialog" aria-modal="true" aria-hidden="true">'
             . '<div class="lab-modal-box"><div class="lab-modal-bar"><strong id="lab-modal-title"></strong>'
             . '<a href="#" id="lab-modal-newtab" target="_blank" rel="noopener" class="btn-project-git"><i class="fas fa-external-link-alt"></i> ' . $e($t('lab_new_tab', 'Open in new tab')) . '</a>'
             . '<button type="button" class="modal-close" data-close-lab aria-label="' . $e($t('close', 'Close')) . '"><i class="fas fa-times"></i></button></div>'
             . '<div class="lab-modal-frame" id="lab-modal-frame"></div>'
             . '<p class="lab-modal-note">' . $e($t('lab_frame_note', 'Demo not showing? Some websites refuse to open inside another page – use "Open in new tab".')) . '</p></div></div>';
    }
}
