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
$lockedPhaseIds = [];
$phaseBlocked = false;
foreach ($learningPath['phases'] ?? [] as $phase) {
    if ($phaseBlocked) {
        $lockedPhaseIds[$phase['id']] = true;
    }
    foreach ($learningPath['lessons'] as $candidateLesson) {
        if (($candidateLesson['phase'] ?? null) === $phase['id'] && ($candidateLesson['kind'] ?? null) === 'check') {
            $checkProgress = $progress[$candidateLesson['id']] ?? [];
            if (($checkProgress['passed'] ?? false) !== true) {
                $phaseBlocked = true;
            }
            break;
        }
    }
}
$phaseTitles = array_column($learningPath['phases'] ?? [], 'title', 'id');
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
        data-message-check-criteria="<?php p($l->t(
            'Pass with at least %1$s percent accuracy and %2$s percent on-beat entries. Early entries count as on beat; up to 20 percent late is tolerated.',
            ['%1$s', '%2$s'],
        )); ?>"
        data-message-progress="<?php p($l->t(
            'Lesson %1$s of %2$s, line %3$s of %4$s',
            ['%1$s', '%2$s', '%3$s', '%4$s'],
        )); ?>"
        data-label-accuracy="<?php p($l->t('Accuracy')); ?>"
        data-label-on-beat="<?php p($l->t('On beat')); ?>"
        data-label-start="<?php p($l->t('Start practice')); ?>"
        data-label-back="<?php p($l->t('Back to lessons')); ?>"
        data-label-retry="<?php p($l->t('Retry saving progress')); ?>"
        data-label-retry-check="<?php p($l->t('Retry learning check')); ?>"
        data-label-completed="<?php p($l->t('Completed')); ?>"
        data-label-in-progress="<?php p($l->t('In progress')); ?>"
        data-label-not-started="<?php p($l->t('Not started')); ?>"
        data-label-blocks="<?php p($l->t('blocks')); ?>"
        data-label-check-passed="<?php p($l->t('Passed')); ?>"
        data-label-check-failed="<?php p($l->t('Not passed')); ?>"
        data-label-locked="<?php p($l->t('Locked')); ?>"
        data-label-exercise-new="<?php p($l->t('New keys')); ?>"
        data-label-exercise-sequence="<?php p($l->t('Finger sequences')); ?>"
        data-label-exercise-mix="<?php p($l->t('Mixed practice')); ?>"
        data-label-exercise-words="<?php p($l->t('Words')); ?>"
        data-label-exercise-sentences="<?php p($l->t('Sentences')); ?>"
        data-label-exercise-numbers="<?php p($l->t('Numbers')); ?>"
        data-label-exercise-ngrams="<?php p($l->t('N-grams')); ?>"
        data-label-exercise-text="<?php p($l->t('Text')); ?>"
        data-label-exercise-test="<?php p($l->t('Learning check')); ?>"
        data-label-continue="<?php p($l->t('Continue')); ?>"
        data-label-block-complete="<?php p($l->t('Block %1$s of %2$s complete.', ['%1$s', '%2$s'])); ?>"
        data-label-this-block="<?php p($l->t('This block')); ?>"
        data-label-overall="<?php p($l->t('Overall')); ?>"
        data-message-check-passed="<?php p($l->t('Learning check passed. The next phase is now unlocked.')); ?>"
        data-message-check-failed="<?php p($l->t('Learning check not passed. You can try it again.')); ?>">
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
                        <p><?php p($layoutLabel); ?> · <?php p($learningPath['title'][$language] ?? $learningPath['title']['en']); ?></p>
                    </div>
                    <a class="button" href="<?php p($_['settingsUrl']); ?>">
                        <?php p($l->t('Change keyboard layout')); ?>
                    </a>
                </div>
                <ol class="typeflow-lesson-list">
                    <?php foreach ($learningPath['lessons'] as $index => $lesson) { ?>
                        <?php
                        $lessonProgress = $progress[$lesson['id']] ?? null;
                        $completed = is_array($lessonProgress) && ($lessonProgress['completed'] ?? false);
                        $exerciseCount = count($lesson['exercises'] ?? []);
                        $checkpoint = is_array($lessonProgress['checkpoint'] ?? null)
                            ? $lessonProgress['checkpoint']
                            : null;
                        $locked = isset($lockedPhaseIds[$lesson['phase'] ?? '']);
                        $checkpointIsValid = !$completed
                            && $checkpoint !== null
                            && is_int($checkpoint['nextBlockIndex'] ?? null)
                            && $checkpoint['nextBlockIndex'] > 0
                            && $checkpoint['nextBlockIndex'] < $exerciseCount
                            && is_int($checkpoint['correctCount'] ?? null)
                            && is_int($checkpoint['onBeatCount'] ?? null)
                            && is_int($checkpoint['totalCharacters'] ?? null)
                            && $checkpoint['totalCharacters'] > 0
                            && $checkpoint['correctCount'] >= 0
                            && $checkpoint['correctCount'] <= $checkpoint['totalCharacters']
                            && $checkpoint['onBeatCount'] >= 0
                            && $checkpoint['onBeatCount'] <= $checkpoint['totalCharacters'];
                        $hasCheckpoint = $checkpointIsValid && !$locked;
                        $checkpointProgress = $hasCheckpoint
                            ? (int)round($checkpoint['nextBlockIndex'] / $exerciseCount * 100)
                            : 0;
                        $blockProgressText = $hasCheckpoint
                            ? $checkpoint['nextBlockIndex'] . '/' . $exerciseCount . ' '
                                . $l->t('blocks')
                            : '';
                        $checkpointAccuracy = $hasCheckpoint
                            ? (int)round($checkpoint['correctCount'] / $checkpoint['totalCharacters'] * 100)
                            : 0;
                        $checkpointOnBeat = $hasCheckpoint
                            ? (int)round($checkpoint['onBeatCount'] / $checkpoint['totalCharacters'] * 100)
                            : 0;
                        $isCheck = ($lesson['kind'] ?? null) === 'check';
                        $passed = is_array($lessonProgress) ? ($lessonProgress['passed'] ?? null) : null;
                        $phaseTitle = $phaseTitles[$lesson['phase'] ?? ''][$language]
                            ?? $phaseTitles[$lesson['phase'] ?? '']['en']
                            ?? null;
                        ?>
                        <li class="typeflow-lesson-card<?php p($locked ? ' is-locked' : ''); ?>"
                            data-lesson-id="<?php p($lesson['id']); ?>"
                            data-phase-id="<?php p($lesson['phase'] ?? ''); ?>">
                            <div class="typeflow-lesson-copy">
                                <span class="typeflow-lesson-number"><?php p($l->t('Lesson %d', [$index + 1])); ?></span>
                                <?php if ($phaseTitle !== null) { ?>
                                    <span class="typeflow-lesson-phase"><?php p($phaseTitle); ?></span>
                                <?php } ?>
                                <h3><?php p($lesson['title'][$language] ?? $lesson['title']['en']); ?></h3>
                                <p class="typeflow-lesson-state"<?php if ($hasCheckpoint) { ?> hidden<?php } ?>>
                                    <?php
                                    if ($locked) {
                                        p($l->t('Locked'));
                                    } elseif ($isCheck && is_bool($passed)) {
                                        p($passed ? $l->t('Passed') : $l->t('Not passed'));
                                    } elseif ($checkpointIsValid) {
                                        p($l->t('In progress'));
                                    } else {
                                        p($completed ? $l->t('Completed') : $l->t('Not started'));
                                    }
                                    ?>
                                </p>
                                <p class="typeflow-lesson-score"<?php if ($hasCheckpoint) { ?> hidden<?php } ?>>
                                    <?php if ($completed) { ?>
                                        <?php p($l->t('Accuracy')); ?>: <?php p($lessonProgress['accuracy']); ?>%
                                        · <?php p($l->t('On beat')); ?>: <?php p($lessonProgress['onBeat']); ?>%
                                    <?php } elseif ($checkpointIsValid) { ?>
                                        <?php p($checkpoint['nextBlockIndex']); ?>/<?php p($exerciseCount); ?>
                                        <?php p($l->t('blocks')); ?>
                                        · <?php p($l->t('Accuracy')); ?>:
                                        <?php p((int)round($checkpoint['correctCount'] / $checkpoint['totalCharacters'] * 100)); ?>%
                                        · <?php p($l->t('On beat')); ?>:
                                        <?php p((int)round($checkpoint['onBeatCount'] / $checkpoint['totalCharacters'] * 100)); ?>%
                                    <?php } ?>
                                </p>
                                <div class="typeflow-lesson-progress-row"<?php if (!$hasCheckpoint) { ?> hidden<?php } ?>>
                                    <span class="typeflow-lesson-progress-status"><?php p($l->t('In progress')); ?></span>
                                    <div class="typeflow-lesson-progress" role="progressbar"
                                        aria-label="<?php p($l->t('Block progress')); ?>"
                                        aria-valuemin="0"
                                        aria-valuemax="<?php p($exerciseCount); ?>"
                                        aria-valuenow="<?php p($hasCheckpoint ? $checkpoint['nextBlockIndex'] : 0); ?>"
                                        aria-valuetext="<?php p($blockProgressText); ?>">
                                        <span class="typeflow-lesson-progress-fill"
                                            style="width: <?php p($checkpointProgress); ?>%;"></span>
                                        <span class="typeflow-lesson-progress-text"><?php p($blockProgressText); ?></span>
                                    </div>
                                    <span class="typeflow-lesson-progress-accuracy">
                                        <?php p($l->t('Accuracy')); ?>: <?php p($checkpointAccuracy); ?>%
                                    </span>
                                    <span class="typeflow-lesson-progress-on-beat">
                                        <?php p($l->t('On beat')); ?>: <?php p($checkpointOnBeat); ?>%
                                    </span>
                                </div>
                            </div>
                            <button type="button" class="typeflow-start-lesson" data-lesson-id="<?php p($lesson['id']); ?>"
                                <?php if ($locked) { ?>disabled<?php } ?>>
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
                <div class="typeflow-setup-info">
                    <h2 id="typeflow-setup-title"></h2>
                    <p id="typeflow-lesson-intro" class="typeflow-lesson-intro" hidden></p>
                    <p id="typeflow-check-criteria" hidden></p>
                </div>
                <div class="typeflow-setup-options">
                    <h3 id="typeflow-settings-title"><?php p($l->t('Practice settings')); ?></h3>
                    <p id="typeflow-setup-description">
                        <?php p($l->t('Adjust the tempo and start the practice.')); ?>
                    </p>
                    <fieldset id="typeflow-resume-options" class="typeflow-resume-options" hidden>
                        <legend><?php p($l->t('Saved progress found')); ?></legend>
                        <label>
                            <input type="radio" name="typeflow-resume-choice" value="resume" checked>
                            <?php p($l->t('Continue from the last stop')); ?>
                        </label>
                        <label>
                            <input type="radio" name="typeflow-resume-choice" value="restart">
                            <?php p($l->t('Start this lesson over')); ?>
                        </label>
                    </fieldset>
                    <p id="typeflow-setup-status" role="status" aria-live="polite"></p>
                    <div id="typeflow-metronome-controls" class="typeflow-controls">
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
                </div>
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
                        <h2 id="typeflow-result-title"><?php p($l->t('Lesson complete.')); ?></h2>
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
                    <p id="typeflow-exercise-type" class="typeflow-exercise-type" hidden></p>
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
