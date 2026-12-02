<?php

declare(strict_types=1);

$language = substr($l->getLanguageCode(), 0, 2);
$packagesJson = json_encode(
    $_['packages'],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR,
);
?>
<div id="typeflow-app" tabindex="-1"
    data-language="<?php p($language); ?>"
    data-packages="<?php p($packagesJson); ?>"
    data-message-choose="<?php p($l->t('Choose a layout to begin.')); ?>"
    data-message-ready="<?php p($l->t('Ready. Type the highlighted key.')); ?>"
    data-message-correct="<?php p($l->t('Correct.')); ?>"
    data-message-wrong="<?php p($l->t('Wrong key or position.')); ?>"
    data-message-complete="<?php p($l->t('Learning path complete.')); ?>"
    data-message-progress="<?php p($l->t(
        'Lesson %1$s of %2$s, exercise %3$s of %4$s',
        ['%1$s', '%2$s', '%3$s', '%4$s'],
    )); ?>">
    <header class="typeflow-header">
        <h1><?php p($l->t('TypeFlow')); ?></h1>
    </header>

    <main class="typeflow-main">
        <label for="typeflow-layout"><?php p($l->t('Keyboard layout')); ?></label>
        <select id="typeflow-layout">
            <option value=""><?php p($l->t('Select a layout')); ?></option>
            <?php foreach ($_['packages'] as $package) { ?>
                <?php $label = $package['layout']['label'][$language] ?? $package['layout']['label']['en']; ?>
                <option value="<?php p($package['layout']['id']); ?>"><?php p($label); ?></option>
            <?php } ?>
        </select>

        <section class="typeflow-lesson" aria-labelledby="typeflow-lesson-title">
            <h2 id="typeflow-lesson-title"></h2>
            <p id="typeflow-progress" aria-live="polite"></p>
            <p id="typeflow-exercise" class="typeflow-exercise" aria-label="<?php p($l->t('Current exercise')); ?>"></p>
            <p id="typeflow-status" role="status" aria-live="polite"><?php p($l->t('Choose a layout to begin.')); ?></p>
            <div id="typeflow-keyboard" class="typeflow-keyboard"
                role="group" aria-label="<?php p($l->t('Home-row keyboard')); ?>"></div>
            <button id="typeflow-restart" type="button" class="primary" hidden>
                <?php p($l->t('Restart learning path')); ?>
            </button>
        </section>
    </main>
</div>
