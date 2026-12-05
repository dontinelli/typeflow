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
        if (count($lessonIds) !== 70 || $lessonIds[0] !== 'home-f-j' || end($lessonIds) !== 'flow-final') {
            throw new RuntimeException('The de-CH lessons are not loaded in manifest order.');
        }
        if ($package['schemaVersion'] !== 1
            || $package['learningPath']['version'] !== 4
            || array_column($package['learningPath']['phases'], 'id') !== [
                'home-row', 'top-row', 'bottom-row', 'shift', 'punctuation',
                'numbers', 'symbols', 'altgr', 'flow',
            ]) {
            throw new RuntimeException('The de-CH version or phases are invalid.');
        }

        $checks = array_values(array_filter(
            $package['learningPath']['lessons'],
            static fn (array $lesson): bool => ($lesson['kind'] ?? null) === 'check',
        ));
        if (array_column($checks, 'id') !== [
            'home-check', 'top-check', 'bottom-check', 'shift-check', 'punct-check',
            'num-check', 'symbols-check', 'altgr-check', 'flow-final',
        ]) {
            throw new RuntimeException('The de-CH learning check criteria are invalid.');
        }
        foreach ($checks as $check) {
            foreach (['minAccuracy', 'minOnBeat'] as $criterion) {
                if (!isset($check['pass'][$criterion])
                    || $check['pass'][$criterion] < 0
                    || $check['pass'][$criterion] > 1) {
                    throw new RuntimeException('A de-CH learning check has invalid criteria.');
                }
            }
        }

        $shiftLesson = $package['learningPath']['lessons'][array_search('shift-hjkl', $lessonIds, true)];
        if (!in_array('ShiftLeft', $shiftLesson['newKeys'], true)
            || !in_array('Shift+KeyH', $shiftLesson['newKeys'], true)) {
            throw new RuntimeException('Shift key combinations are not loaded.');
        }
        $exerciseTypes = [];
        $hasPractice = false;
        $adaptiveLesson = null;
        foreach ($package['learningPath']['lessons'] as $lesson) {
            if (($lesson['kind'] ?? null) === 'practice') {
                $hasPractice = true;
            }
            if (($lesson['kind'] ?? null) === 'adaptive') {
                $adaptiveLesson = $lesson;
            }
            foreach ($lesson['exercises'] ?? [] as $exercise) {
                $exerciseTypes[] = $exercise['type'] ?? null;
            }
        }
        if (!$hasPractice
            || !in_array('ngrams', $exerciseTypes, true)
            || !in_array('text', $exerciseTypes, true)
            || $adaptiveLesson === null
            || $adaptiveLesson['adaptive']['lines'] < 1
            || empty($adaptiveLesson['adaptive']['pool']['words'])
            || empty($adaptiveLesson['adaptive']['pool']['sentences'])
            || empty($adaptiveLesson['adaptive']['pool']['numbers'])) {
            throw new RuntimeException('The de-CH practice formats are not loaded.');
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
