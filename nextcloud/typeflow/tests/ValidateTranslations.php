<?php

declare(strict_types=1);

$directory = __DIR__ . '/../l10n';
$catalogs = [];
foreach (['en', 'de'] as $language) {
    $contents = file_get_contents($directory . '/' . $language . '.json');
    if ($contents === false) {
        throw new RuntimeException('Missing translation catalog: ' . $language);
    }
    $catalog = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($catalog['translations'] ?? null)) {
        throw new RuntimeException('Invalid translation catalog: ' . $language);
    }
    $catalogs[$language] = $catalog['translations'];
}

$englishKeys = array_keys($catalogs['en']);
$germanKeys = array_keys($catalogs['de']);
sort($englishKeys);
sort($germanKeys);

if ($englishKeys !== $germanKeys) {
    throw new RuntimeException('English and German translation catalogs have different keys.');
}

foreach ($catalogs as $language => $translations) {
    foreach ($translations as $key => $translation) {
        if (!is_string($translation) || $translation === '') {
            throw new RuntimeException(sprintf('Empty translation for "%s" in %s.', $key, $language));
        }
    }
}

echo "Translation catalog tests passed.\n";
