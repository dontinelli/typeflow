<?php

declare(strict_types=1);

$language = substr($l->getLanguageCode(), 0, 2);
$layoutsJson = json_encode(
    $_['layouts'],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR,
);
?>
<div class="section typeflow-card typeflow-settings" id="typeflow-personal-settings"
    data-language="<?php p($language); ?>"
    data-layouts="<?php p($layoutsJson); ?>">
    <h2><?php p($l->t('TypeFlow')); ?></h2>
    <form id="typeflow-layout-settings"
        data-saved-message="<?php p($l->t('Keyboard layout saved.')); ?>"
        data-error-message="<?php p($l->t('Unable to save the keyboard layout. Please try again.')); ?>">
        <div class="typeflow-settings-fields">
            <label for="typeflow-layout-setting"><?php p($l->t('Keyboard layout')); ?>
                <select id="typeflow-layout-setting" name="layoutId" required>
                    <option value=""><?php p($l->t('Select a layout')); ?></option>
                    <?php foreach ($_['layouts'] as $layout) { ?>
                        <?php $label = $layout['label'][$language] ?? $layout['label']['en']; ?>
                        <option value="<?php p($layout['id']); ?>" <?php if ($layout['id'] === $_['selectedLayout']) { ?>selected<?php } ?>>
                            <?php p($label); ?>
                        </option>
                    <?php } ?>
                </select>
            </label>
            <button type="submit" class="primary"><?php p($l->t('Save')); ?></button>
        </div>
        <p id="typeflow-settings-status" role="status" aria-live="polite"></p>
    </form>

    <section id="typeflow-layout-preview" class="typeflow-layout-preview" hidden
        aria-labelledby="typeflow-layout-preview-title">
        <h3><?php p($l->t('Keyboard layout preview')); ?></h3>
        <p id="typeflow-layout-preview-title" class="typeflow-layout-name"></p>
        <div id="typeflow-settings-keyboard" class="typeflow-keyboard"
            role="group" aria-label="<?php p($l->t('Full keyboard')); ?>"></div>
        <label for="typeflow-layout-test"><?php p($l->t('Test your keyboard layout')); ?>
            <input id="typeflow-layout-test" type="text" autocomplete="off" autocapitalize="off"
                spellcheck="false" placeholder="<?php p($l->t('Type here to test your keyboard layout')); ?>" disabled>
        </label>
    </section>
    <p id="typeflow-layout-empty" class="typeflow-layout-empty"><?php p($l->t('Select a layout to preview it.')); ?></p>
</div>
