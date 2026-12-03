<?php

declare(strict_types=1);

$language = substr($l->getLanguageCode(), 0, 2);
$layout = $_['layout'];
$learningPath = $_['learningPath'];
$progress = $_['progress'];
$layoutJson = json_encode(
    $layout,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR,
);
$learningPathJson = json_encode(
    $learningPath,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR,
);
$progressJson = json_encode(
    $progress,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR,
);
?>
<div id="app-content">
    <main id="typeflow-app" class="typeflow-app" tabindex="-1"
        data-language="<?php p($language); ?>"
        data-layout="<?php p($layoutJson); ?>"
        data-learning-path="<?php p($learningPathJson); ?>"
        data-progress="<?php p($progressJson); ?>"
        data-message-ready="<?php p($l->t('Ready. Type the highlighted key.')); ?>"
        data-message-correct="<?php p($l->t('Correct.')); ?>"
        data-message-wrong="<?php p($l->t('Wrong key or position.')); ?>"
        data-message-complete="<?php p($l->t('Lesson complete.')); ?>"
        data-message-saving="<?php p($l->t('Saving progress…')); ?>"
        data-message-saved="<?php p($l->t('Progress saved.')); ?>"
        data-message-save-failed="<?php p($l->t('Progress could not be saved. Try again.')); ?>"
        data-message-audio-unavailable="<?php p($l->t('Audio unavailable; visual metronome remains active.')); ?>"
        data-message-progress="<?php p($l->t(
            'Lesson %1$s of %2$s, exercise %3$s of %4$s',
            ['%1$s', '%2$s', '%3$s', '%4$s'],
        )); ?>"
        data-label-accuracy="<?php p($l->t('Accuracy')); ?>"
        data-label-on-beat="<?php p($l->t('On beat')); ?>"
        data-label-start="<?php p($l->t('Start practice')); ?>"
        data-label-back="<?php p($l->t('Back to lessons')); ?>"
        data-label-retry="<?php p($l->t('Retry saving progress')); ?>"
        data-label-completed="<?php p($l->t('Completed')); ?>"
        data-label-not-started="<?php p($l->t('Not started')); ?>">
        <div class="typeflow-page">
            <header class="typeflow-header">
                <h1><?php p($l->t('TypeFlow')); ?></h1>
            </header>

            <div class="typeflow-main">
        <?php if ($layout === null || $learningPath === null) { ?>
            <section class="typeflow-card typeflow-empty-state">
                <h2><?php p($l->t('Choose a keyboard layout')); ?></h2>
                <p><?php p($l->t('Choose your keyboard layout in your personal settings to see your lessons.')); ?></p>
                <a class="button" href="<?php p($_['settingsUrl']); ?>">
                    <?php p($l->t('Open personal settings')); ?>
                </a>
            </section>
        <?php } else { ?>
            <?php $layoutLabel = $layout['label'][$language] ?? $layout['label']['en']; ?>
            <section id="typeflow-overview" class="typeflow-overview" aria-labelledby="typeflow-overview-title">
                <div class="typeflow-overview-heading">
                    <div>
                        <h2 id="typeflow-overview-title"><?php p($l->t('Your lessons')); ?></h2>
                        <p><?php p($layoutLabel); ?> · <?php p($l->t($learningPath['title'][$language] ?? $learningPath['title']['en'])); ?></p>
                    </div>
                    <a href="<?php p($_['settingsUrl']); ?>">
                        <?php p($l->t('Change keyboard layout')); ?>
                    </a>
                </div>
                <ol class="typeflow-lesson-list">
                    <?php foreach ($learningPath['lessons'] as $index => $lesson) { ?>
                        <?php
                        $lessonProgress = $progress[$lesson['id']] ?? null;
                        $completed = is_array($lessonProgress) && ($lessonProgress['completed'] ?? false);
                        ?>
                        <li class="typeflow-lesson-card" data-lesson-id="<?php p($lesson['id']); ?>">
                            <div class="typeflow-lesson-copy">
                                <span class="typeflow-lesson-number"><?php p($l->t('Lesson %d', [$index + 1])); ?></span>
                                <h3><?php p($l->t($lesson['title'][$language] ?? $lesson['title']['en'])); ?></h3>
                                <p class="typeflow-lesson-state">
                                    <?php p($completed ? $l->t('Completed') : $l->t('Not started')); ?>
                                </p>
                                <p class="typeflow-lesson-score">
                                    <?php if ($completed) { ?>
                                        <?php p($l->t('Accuracy')); ?>: <?php p($lessonProgress['accuracy']); ?>%
                                        · <?php p($l->t('On beat')); ?>: <?php p($lessonProgress['onBeat']); ?>%
                                    <?php } ?>
                                </p>
                            </div>
                            <button type="button" class="typeflow-start-lesson" data-lesson-id="<?php p($lesson['id']); ?>">
                                <?php p($l->t('Start practice')); ?>
                            </button>
                        </li>
                    <?php } ?>
                </ol>
            </section>

            <section id="typeflow-setup" class="typeflow-card typeflow-setup-screen" tabindex="-1" hidden
                aria-labelledby="typeflow-setup-title">
                <button id="typeflow-setup-back" type="button" class="typeflow-back-button">
                    <?php p($l->t('Back to lessons')); ?>
                </button>
                <h2 id="typeflow-setup-title"><?php p($l->t('Practice settings')); ?></h2>
                <p><?php p($l->t('Adjust the tempo and start the practice.')); ?></p>
                <p id="typeflow-setup-status" role="status" aria-live="polite"></p>
                <div class="typeflow-controls">
                    <div class="typeflow-tempo-control">
                        <label for="typeflow-tempo"><?php p($l->t('Tempo')); ?></label>
                        <output id="typeflow-tempo-value" for="typeflow-tempo">60 BPM</output>
                        <input id="typeflow-tempo" type="range" min="40" max="120" step="5" value="60">
                    </div>
                    <label class="typeflow-sound-control" for="typeflow-sound">
                        <input id="typeflow-sound" type="checkbox" checked>
                        <?php p($l->t('Metronome sound')); ?>
                    </label>
                </div>
                <button id="typeflow-confirm-start" type="button" class="primary">
                    <?php p($l->t('Confirm and start')); ?>
                </button>
            </section>

            <section id="typeflow-practice" class="typeflow-card typeflow-practice-screen" hidden
                aria-labelledby="typeflow-lesson-title">
                <button id="typeflow-back-overview" type="button" class="typeflow-back-button">
                    <?php p($l->t('Back to lessons')); ?>
                </button>
                <div id="typeflow-countdown-overlay" class="typeflow-countdown-overlay" hidden>
                    <div id="typeflow-countdown-content">
                        <p class="typeflow-countdown-label"><?php p($l->t('Get ready!')); ?></p>
                        <p id="typeflow-countdown" class="typeflow-countdown" tabindex="-1"
                            role="status" aria-live="polite">5</p>
                    </div>
                    <div id="typeflow-result-content" class="typeflow-result-content" hidden>
                        <h2><?php p($l->t('Lesson complete.')); ?></h2>
                        <p id="typeflow-result-score" class="typeflow-result-score"></p>
                        <p id="typeflow-result-status" role="status" aria-live="polite"></p>
                        <button id="typeflow-finish-action" type="button" class="primary" hidden></button>
                    </div>
                </div>
                <div id="typeflow-practice-content" hidden>
                    <div id="typeflow-keyboard" class="typeflow-keyboard"
                        role="group" aria-label="<?php p($l->t('Full keyboard')); ?>"></div>

                    <div class="typeflow-practice">
                        <h2 id="typeflow-lesson-title"></h2>
                        <p id="typeflow-progress" class="typeflow-progress" aria-live="polite"></p>
                        <p id="typeflow-exercise" class="typeflow-exercise"
                            aria-label="<?php p($l->t('Current exercise')); ?>"></p>
                        <div class="typeflow-metronome">
                            <span id="typeflow-beat" class="typeflow-beat" aria-hidden="true"></span>
                            <span><?php p($l->t('Metronome')); ?></span>
                        </div>
                        <p id="typeflow-score" class="typeflow-score" aria-live="polite"></p>
                        <p id="typeflow-status" class="typeflow-status" role="status" aria-live="polite">
                            <?php p($l->t('Ready. Type the highlighted key.')); ?>
                        </p>
                    </div>
                </div>
            </section>
        <?php } ?>
            </div>
        </div>
    </main>
</div>
