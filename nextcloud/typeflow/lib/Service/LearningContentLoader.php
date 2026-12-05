<?php

declare(strict_types=1);

namespace OCA\TypeFlow\Service;

use InvalidArgumentException;
use RuntimeException;

final class LearningContentLoader
{
    public function __construct(
        private readonly string $layoutDirectory = __DIR__ . '/../../data/layouts',
        private readonly string $pathDirectory = __DIR__ . '/../../data/paths',
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function loadAll(): array
    {
        $layoutFiles = glob($this->layoutDirectory . '/*.json');
        if ($layoutFiles === false || $layoutFiles === []) {
            throw new RuntimeException('No layout definitions were found.');
        }
        sort($layoutFiles, SORT_STRING);

        $packages = [];
        foreach ($layoutFiles as $layoutFile) {
            $layoutDocument = $this->readJson($layoutFile);
            if (($layoutDocument['schemaVersion'] ?? null) !== 1 || !is_array($layoutDocument['layout'] ?? null)) {
                throw new InvalidArgumentException('Invalid layout document: ' . basename($layoutFile));
            }

            $layout = $layoutDocument['layout'];
            $layoutId = $layout['id'] ?? null;
            if (!is_string($layoutId)
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $layoutId) !== 1
                || basename($layoutFile, '.json') !== $layoutId) {
                throw new InvalidArgumentException('Layout ID must match its filename.');
            }
            $characters = $this->validateLayout($layout, $layoutId);
            $keysByCode = array_column($layout['keys'], null, 'code');

            $manifestPath = $this->pathDirectory . '/' . $layoutId . '/manifest.json';
            $manifest = $this->readJson($manifestPath);
            $phaseIds = $this->validateManifest($manifest, $layoutId);

            $lessons = [];
            foreach ($manifest['lessonOrder'] as $lessonId) {
                $lessonPath = $this->pathDirectory . '/' . $layoutId . '/lessons/' . $lessonId . '.json';
                $lesson = $this->readJson($lessonPath);
                $this->validateLesson(
                    $lesson,
                    $lessonId,
                    $characters,
                    $keysByCode,
                    $layoutId,
                    $manifest['schemaVersion'],
                    $phaseIds,
                );
                $lessons[] = $lesson;
            }

            $packages[] = [
                'schemaVersion' => $manifest['schemaVersion'],
                'layout' => $layout,
                'learningPath' => [
                    'id' => $manifest['id'],
                    'version' => $manifest['version'],
                    'title' => $manifest['title'],
                    'phases' => $manifest['phases'] ?? [],
                    'lessons' => $lessons,
                ],
            ];
        }

        return $packages;
    }

    /**
     * @return array<string, string>
     */
    private function validateLayout(array $layout, string $layoutId): array
    {
        if (($layout['id'] ?? null) !== $layoutId || !is_string($layout['locale'] ?? null)) {
            throw new InvalidArgumentException('Invalid layout metadata: ' . $layoutId);
        }
        $this->validateTranslations($layout['label'] ?? null, 'layout label', $layoutId);

        $keys = $layout['keys'] ?? null;
        $rows = $layout['rows'] ?? null;
        if (!is_array($keys) || $keys === [] || !is_array($rows) || $rows === []) {
            throw new InvalidArgumentException('Keyboard definition is missing: ' . $layoutId);
        }

        $keyCodes = [];
        $characters = [];
        foreach ($keys as $key) {
            if (!is_array($key) || !is_string($key['code'] ?? null)) {
                throw new InvalidArgumentException('Invalid key definition in layout: ' . $layoutId);
            }
            if (isset($keyCodes[$key['code']])) {
                throw new InvalidArgumentException('Duplicate physical key in layout: ' . $layoutId);
            }
            $keyCodes[$key['code']] = true;

            $hasBase = array_key_exists('base', $key);
            $hasShift = array_key_exists('shift', $key);
            if ($hasBase !== $hasShift) {
                throw new InvalidArgumentException('A key must define both base and shift outputs: ' . $layoutId);
            }
            if ($hasBase) {
                if (!is_string($key['finger'] ?? null)) {
                    throw new InvalidArgumentException('Invalid character key definition in layout: ' . $layoutId);
                }
                        foreach (['base', 'shift', 'altgr', 'caps'] as $output) {
                    if (!array_key_exists($output, $key)) {
                        continue;
                    }
                    $character = $key[$output];
                    if (!is_string($character) || $character === '') {
                        throw new InvalidArgumentException(
                            'Invalid character key definition in layout: ' . $layoutId,
                        );
                    }
                    if (isset($characters[$character]) && $characters[$character] !== $key['code']) {
                        throw new InvalidArgumentException(
                            'Duplicate or empty character mapping in layout: ' . $layoutId,
                        );
                    }
                    $characters[$character] = $key['code'];
                }
            } else {
                if (array_key_exists('altgr', $key) || array_key_exists('caps', $key)) {
                    throw new InvalidArgumentException('Invalid character key definition in layout: ' . $layoutId);
                }
                $this->validateTranslations($key['label'] ?? null, 'key label', $layoutId);
            }

            if (isset($key['width'])
                && (!is_numeric($key['width']) || $key['width'] < 1 || $key['width'] > 7)) {
                throw new InvalidArgumentException('Invalid key width in layout: ' . $layoutId);
            }
        }

        foreach ($rows as $row) {
            if (!is_array($row) || $row === []) {
                throw new InvalidArgumentException('Invalid keyboard row in layout: ' . $layoutId);
            }
            foreach ($row as $code) {
                if (!is_string($code) || !isset($keyCodes[$code])) {
                    throw new InvalidArgumentException('Keyboard row references an unknown key: ' . $layoutId);
                }
            }
        }

        return $characters;
    }

    /**
     * @return list<string>
     */
    private function validateManifest(array $manifest, string $layoutId): array
    {
        $schemaVersion = $manifest['schemaVersion'] ?? null;
        if (!in_array($schemaVersion, [1, 2], true)
            || ($manifest['id'] ?? null) !== $layoutId
            || ($manifest['layoutId'] ?? null) !== $layoutId
            || !is_int($manifest['version'] ?? null)
            || $manifest['version'] < 1
            || !is_array($manifest['lessonOrder'] ?? null)
            || $manifest['lessonOrder'] === []) {
            throw new InvalidArgumentException('Invalid learning path manifest: ' . $layoutId);
        }
        $this->validateTranslations($manifest['title'] ?? null, 'learning path title', $layoutId);

        $lessonIds = [];
        foreach ($manifest['lessonOrder'] as $lessonId) {
            if (!is_string($lessonId)
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $lessonId) !== 1
                || isset($lessonIds[$lessonId])) {
                throw new InvalidArgumentException('Invalid or duplicate lesson ID in manifest: ' . $layoutId);
            }
            $lessonIds[$lessonId] = true;
        }

        if ($schemaVersion === 1 && !array_key_exists('phases', $manifest)) {
            return [];
        }

        $phases = $manifest['phases'] ?? [];
        if (!is_array($phases)
            || !array_is_list($phases)
            || ($schemaVersion === 2 && $phases === [])) {
            throw new InvalidArgumentException('Learning path phases are missing: ' . $layoutId);
        }

        $phaseIds = [];
        foreach ($phases as $phase) {
            if (!is_array($phase)
                || !is_string($phase['id'] ?? null)
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $phase['id']) !== 1
                || isset($phaseIds[$phase['id']])) {
                throw new InvalidArgumentException('Invalid or duplicate phase ID: ' . $layoutId);
            }
            $this->validateTranslations($phase['title'] ?? null, 'phase title', $phase['id']);
            $phaseIds[$phase['id']] = true;
        }

        return array_keys($phaseIds);
    }

    /**
     * @param array<string, string> $characters
     * @param array<string, array<string, mixed>> $keysByCode
     */
    private function isValidNewKey(string $newKey, array $characters, array $keysByCode): bool
    {
        if (isset($keysByCode[$newKey])) {
            $key = $keysByCode[$newKey];
            return isset($key['base'])
                || in_array($key['modifier'] ?? null, ['shift', 'altgr', 'caps'], true);
        }

        if (preg_match('/^(Shift|AltGr|Caps)\+([A-Za-z][A-Za-z0-9]*)$/D', $newKey, $matches) !== 1) {
            return false;
        }

        $modifierOutput = [
            'Shift' => 'shift',
            'AltGr' => 'altgr',
            'Caps' => 'caps',
        ][$matches[1]];
        $key = $keysByCode[$matches[2]] ?? null;
        if (!is_array($key) || !is_string($key[$modifierOutput] ?? null)) {
            return false;
        }

        return ($characters[$key[$modifierOutput]] ?? null) === $key['code'];
    }

    /**
     * @param array<string, string> $characters
     * @param array<string, array<string, mixed>> $keysByCode
     * @param list<string> $phaseIds
     */
    private function validateLesson(
        array $lesson,
        string $expectedId,
        array $characters,
        array $keysByCode,
        string $layoutId,
        int $schemaVersion,
        array $phaseIds,
    ): void
    {
        $kind = $lesson['kind'] ?? null;
        $isAdaptive = $kind === 'adaptive';
        $exercises = $lesson['exercises'] ?? null;
        if (($lesson['schemaVersion'] ?? null) !== $schemaVersion
            || ($lesson['id'] ?? null) !== $expectedId
            || !is_int($lesson['defaultTempoBpm'] ?? null)
            || $lesson['defaultTempoBpm'] < 40
            || $lesson['defaultTempoBpm'] > 120
            || $lesson['defaultTempoBpm'] % 5 !== 0
            || ($isAdaptive
                ? !is_array($lesson['adaptive'] ?? null)
                : (!is_array($exercises) || !array_is_list($exercises) || $exercises === []))) {
            throw new InvalidArgumentException('Invalid lesson: ' . $expectedId);
        }
        $this->validateTranslations($lesson['title'] ?? null, 'lesson title', $expectedId);

        if ($schemaVersion === 1 && is_string($exercises[0] ?? null)) {
            $this->validateLegacyExercises($exercises, $characters, $expectedId, $layoutId);
            return;
        }

        if (!is_string($lesson['phase'] ?? null)
            || !in_array($lesson['phase'], $phaseIds, true)
            || !in_array($kind, ['lesson', 'review', 'practice', 'adaptive', 'check'], true)
            || !is_array($lesson['newKeys'] ?? null)
            || !array_is_list($lesson['newKeys'])) {
            throw new InvalidArgumentException('Invalid lesson metadata: ' . $expectedId);
        }
        if (isset($lesson['intro'])) {
            $this->validateTranslations($lesson['intro'], 'lesson introduction', $expectedId);
        }

        $newKeys = [];
        foreach ($lesson['newKeys'] as $keyCode) {
            if (!is_string($keyCode)
                || !$this->isValidNewKey($keyCode, $characters, $keysByCode)
                || isset($newKeys[$keyCode])) {
                throw new InvalidArgumentException('Invalid new key in lesson: ' . $expectedId);
            }
            $newKeys[$keyCode] = true;
        }

        if (($kind === 'lesson' && $newKeys === [])
            || ($kind !== 'lesson' && $newKeys !== [])) {
            throw new InvalidArgumentException('Invalid new keys for lesson kind: ' . $expectedId);
        }

        if ($isAdaptive) {
            if (array_key_exists('pass', $lesson)) {
                throw new InvalidArgumentException('Only learning checks may define pass criteria: ' . $expectedId);
            }
            $this->validateAdaptiveLesson($lesson['adaptive'], $characters, $expectedId, $layoutId);
            return;
        }

        if ($kind === 'check') {
            $pass = $lesson['pass'] ?? null;
            if (!is_array($pass)
                || (!is_int($pass['minAccuracy'] ?? null) && !is_float($pass['minAccuracy'] ?? null))
                || $pass['minAccuracy'] <= 0
                || $pass['minAccuracy'] > 1
                || (!is_int($pass['minOnBeat'] ?? null) && !is_float($pass['minOnBeat'] ?? null))
                || $pass['minOnBeat'] <= 0
                || $pass['minOnBeat'] > 1) {
                throw new InvalidArgumentException('Invalid learning check criteria: ' . $expectedId);
            }
        } elseif (array_key_exists('pass', $lesson)) {
            throw new InvalidArgumentException('Only learning checks may define pass criteria: ' . $expectedId);
        }

        $exerciseTypes = [];
        foreach ($exercises as $exercise) {
            if (!is_array($exercise)
                || !is_string($exercise['type'] ?? null)
                || !in_array(
                    $exercise['type'],
                    ['new', 'sequence', 'mix', 'words', 'sentences', 'ngrams', 'text', 'test'],
                    true,
                )
                || !is_array($exercise['lines'] ?? null)
                || !array_is_list($exercise['lines'])
                || $exercise['lines'] === []) {
                throw new InvalidArgumentException('Invalid exercise in lesson: ' . $expectedId);
            }
            $exerciseTypes[] = $exercise['type'];

            if ($exercise['type'] === 'new') {
                $focusKeys = $exercise['keys'] ?? null;
                if (!is_array($focusKeys)
                    || !array_is_list($focusKeys)
                    || $focusKeys === []) {
                    throw new InvalidArgumentException('New-key exercise is missing its keys: ' . $expectedId);
                }
                foreach ($focusKeys as $keyCode) {
                    if (!is_string($keyCode) || !isset($newKeys[$keyCode])) {
                        throw new InvalidArgumentException('New-key exercise references an unknown key: ' . $expectedId);
                    }
                }
            }

            foreach ($exercise['lines'] as $line) {
                if (!is_string($line) || $line === '') {
                    throw new InvalidArgumentException('Exercise lines must be non-empty strings: ' . $expectedId);
                }
                $this->validateExerciseCharacters($line, $characters, $expectedId, $layoutId);
            }
        }

        if ($kind === 'check' && $exerciseTypes !== ['test']) {
            throw new InvalidArgumentException('A learning check must contain only one test exercise: ' . $expectedId);
        }
    }

    /**
     * @param array<string, mixed> $adaptive
     * @param array<string, string> $characters
     */
    private function validateAdaptiveLesson(
        array $adaptive,
        array $characters,
        string $expectedId,
        string $layoutId,
    ): void {
        if (!is_int($adaptive['lines'] ?? null)
            || $adaptive['lines'] < 1
            || $adaptive['lines'] > 100
            || !is_array($adaptive['pool'] ?? null)) {
            throw new InvalidArgumentException('Invalid adaptive lesson configuration: ' . $expectedId);
        }

        $itemCount = 0;
        foreach (['words', 'sentences', 'numbers'] as $poolName) {
            if (!array_key_exists($poolName, $adaptive['pool'])) {
                continue;
            }
            $items = $adaptive['pool'][$poolName];
            if (!is_array($items) || !array_is_list($items)) {
                throw new InvalidArgumentException('Invalid adaptive lesson pool: ' . $expectedId);
            }
            foreach ($items as $item) {
                if (!is_string($item) || $item === '') {
                    throw new InvalidArgumentException('Invalid adaptive lesson pool: ' . $expectedId);
                }
                $this->validateExerciseCharacters($item, $characters, $expectedId, $layoutId);
                $itemCount++;
            }
        }

        if ($itemCount === 0) {
            throw new InvalidArgumentException('Adaptive lesson pool is empty: ' . $expectedId);
        }
    }

    /**
     * @param array<string, string> $characters
     * @param list<mixed> $exercises
     */
    private function validateLegacyExercises(
        array $exercises,
        array $characters,
        string $expectedId,
        string $layoutId,
    ): void {
        foreach ($exercises as $exercise) {
            if (!is_string($exercise) || $exercise === '') {
                throw new InvalidArgumentException('Lesson exercises must be non-empty strings: ' . $expectedId);
            }
            $this->validateExerciseCharacters($exercise, $characters, $expectedId, $layoutId);
        }
    }

    /**
     * @param array<string, string> $characters
     */
    private function validateExerciseCharacters(
        string $exercise,
        array $characters,
        string $expectedId,
        string $layoutId,
    ): void {
        $exerciseCharacters = preg_split('//u', $exercise, -1, PREG_SPLIT_NO_EMPTY);
        if ($exerciseCharacters === false || $exerciseCharacters === []) {
            throw new InvalidArgumentException('Exercise contains invalid UTF-8: ' . $expectedId);
        }
        foreach ($exerciseCharacters as $character) {
            if (!isset($characters[$character])) {
                throw new InvalidArgumentException(
                    sprintf('Lesson "%s" uses a character without a key in layout "%s".', $expectedId, $layoutId),
                );
            }
        }
    }

    private function validateTranslations(mixed $translations, string $field, string $id): void
    {
        if (!is_array($translations)
            || !is_string($translations['en'] ?? null)
            || !is_string($translations['de'] ?? null)) {
            throw new InvalidArgumentException(
                sprintf('The %s must have English and German values: %s', $field, $id),
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $path): array
    {
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Unable to read learning content: ' . $path);
        }

        try {
            $document = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('Invalid JSON in learning content: ' . $path, 0, $exception);
        }

        if (!is_array($document) || array_is_list($document)) {
            throw new RuntimeException('Learning content must be a JSON object: ' . $path);
        }

        return $document;
    }
}
