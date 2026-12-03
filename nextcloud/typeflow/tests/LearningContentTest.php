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
    if ($package['layout']['id'] === 'de-CH') {
        if (count($lessonIds) !== 23 || $lessonIds[0] !== 'home-f-j' || end($lessonIds) !== 'bottom-check') {
            throw new RuntimeException('The de-CH lessons are not loaded in manifest order.');
        }
        if ($package['schemaVersion'] !== 1
            || $package['learningPath']['version'] !== 1
            || array_column($package['learningPath']['phases'], 'id') !== ['home-row', 'top-row', 'bottom-row']) {
            throw new RuntimeException('The de-CH version or phases are invalid.');
        }

        $checks = array_values(array_filter(
            $package['learningPath']['lessons'],
            static fn (array $lesson): bool => ($lesson['kind'] ?? null) === 'check',
        ));
        if (array_column($checks, 'id') !== ['home-check', 'top-check', 'bottom-check']
            || array_column(array_column($checks, 'pass'), 'minOnBeat') !== [0.95, 0.95, 0.95]) {
            throw new RuntimeException('The de-CH learning check criteria are invalid.');
        }
    } else {
        if ($lessonIds !== ['home-row-foundations', 'home-row-patterns']) {
            throw new RuntimeException('Legacy lessons are not loaded in manifest order.');
        }
        foreach ($package['learningPath']['lessons'] as $lesson) {
            if ($lesson['defaultTempoBpm'] !== 60) {
                throw new RuntimeException('Legacy starter lesson default tempo must be 60 BPM.');
            }
        }
        if ($package['schemaVersion'] !== 1 || $package['learningPath']['version'] !== 1) {
            throw new RuntimeException('Legacy learning path schema or version changed.');
        }
    }
}

echo "Learning content tests passed.\n";
