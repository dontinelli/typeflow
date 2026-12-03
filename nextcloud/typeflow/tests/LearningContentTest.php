<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/Service/LearningContentLoader.php';

use OCA\TypeFlow\Service\LearningContentLoader;

$packages = (new LearningContentLoader())->loadAll();
$actualIds = array_map(static fn (array $package): string => $package['layout']['id'], $packages);
$expectedIds = ['de-CH', 'de-DE', 'en-US'];

if ($actualIds !== $expectedIds) {
    throw new RuntimeException('Unexpected layout IDs: ' . implode(', ', $actualIds));
}

foreach ($packages as $package) {
    $keyCodes = array_column($package['layout']['keys'], 'code');
    foreach (['Digit1', 'KeyA', 'ShiftLeft', 'Space'] as $requiredKey) {
        if (!in_array($requiredKey, $keyCodes, true)) {
            throw new RuntimeException(
                sprintf('Layout "%s" is missing required keyboard key "%s".', $package['layout']['id'], $requiredKey),
            );
        }
    }

    $lessonIds = array_column($package['learningPath']['lessons'], 'id');
    if ($lessonIds !== ['home-row-foundations', 'home-row-patterns']) {
        throw new RuntimeException('Lessons are not loaded in manifest order for ' . $package['layout']['id']);
    }
    foreach ($package['learningPath']['lessons'] as $lesson) {
        if ($lesson['defaultTempoBpm'] !== 60) {
            throw new RuntimeException('Starter lesson default tempo must be 60 BPM.');
        }
    }
    if ($package['learningPath']['version'] !== 1) {
        throw new RuntimeException('Learning path version is missing.');
    }
}

echo "Learning content tests passed.\n";
