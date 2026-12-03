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

            $manifestPath = $this->pathDirectory . '/' . $layoutId . '/manifest.json';
            $manifest = $this->readJson($manifestPath);
            $this->validateManifest($manifest, $layoutId);

            $lessons = [];
            foreach ($manifest['lessonOrder'] as $lessonId) {
                $lessonPath = $this->pathDirectory . '/' . $layoutId . '/lessons/' . $lessonId . '.json';
                $lesson = $this->readJson($lessonPath);
                $this->validateLesson($lesson, $lessonId, $characters, $layoutId);
                $lessons[] = $lesson;
            }

            $packages[] = [
                'schemaVersion' => 1,
                'layout' => $layout,
                'learningPath' => [
                    'id' => $manifest['id'],
                    'version' => $manifest['version'],
                    'title' => $manifest['title'],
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
                if (!is_string($key['base']) || !is_string($key['shift']) || !is_string($key['finger'] ?? null)) {
                    throw new InvalidArgumentException('Invalid character key definition in layout: ' . $layoutId);
                }
                foreach ([$key['base'], $key['shift']] as $character) {
                    if ($character === ''
                        || (isset($characters[$character]) && $characters[$character] !== $key['code'])) {
                        throw new InvalidArgumentException(
                            'Duplicate or empty character mapping in layout: ' . $layoutId,
                        );
                    }
                    $characters[$character] = $key['code'];
                }
            } else {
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

    private function validateManifest(array $manifest, string $layoutId): void
    {
        if (($manifest['schemaVersion'] ?? null) !== 1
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
    }

    /**
     * @param array<string, string> $characters
     */
    private function validateLesson(array $lesson, string $expectedId, array $characters, string $layoutId): void
    {
        if (($lesson['schemaVersion'] ?? null) !== 1
            || ($lesson['id'] ?? null) !== $expectedId
            || !is_int($lesson['defaultTempoBpm'] ?? null)
            || $lesson['defaultTempoBpm'] < 40
            || $lesson['defaultTempoBpm'] > 120
            || $lesson['defaultTempoBpm'] % 5 !== 0
            || !is_array($lesson['exercises'] ?? null)
            || $lesson['exercises'] === []) {
            throw new InvalidArgumentException('Invalid lesson: ' . $expectedId);
        }
        $this->validateTranslations($lesson['title'] ?? null, 'lesson title', $expectedId);

        foreach ($lesson['exercises'] as $exercise) {
            if (!is_string($exercise) || $exercise === '') {
                throw new InvalidArgumentException('Lesson exercises must be non-empty strings: ' . $expectedId);
            }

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
