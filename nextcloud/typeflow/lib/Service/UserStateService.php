<?php

declare(strict_types=1);

namespace OCA\TypeFlow\Service;

use JsonException;
use OCP\IConfig;
use RuntimeException;

final class UserStateService
{
    private const APP_ID = 'typeflow';
    private const LAYOUT_KEY = 'layoutId';
    private const PROGRESS_KEY = 'progress';

    public function __construct(
        private readonly IConfig $config,
    ) {
    }

    public function getSelectedLayout(string $userId): string
    {
        return $this->config->getUserValue($userId, self::APP_ID, self::LAYOUT_KEY, '');
    }

    public function setSelectedLayout(string $userId, string $layoutId): void
    {
        $this->config->setUserValue($userId, self::APP_ID, self::LAYOUT_KEY, $layoutId);
    }

    /**
     * @return array<string, array{
     *     completed: bool,
     *     attempts: int,
     *     accuracy: int,
     *     onBeat: int,
     *     passed?: bool|null,
     *     updatedAt: int
     * }>
     */
    public function getLessonProgress(
        string $userId,
        string $layoutId,
        string $pathId,
        int $pathVersion,
    ): array {
        $state = $this->readProgress($userId);
        $lessons = $state[$layoutId][$pathId][(string)$pathVersion] ?? [];
        if (!is_array($lessons)) {
            throw new RuntimeException('Stored lesson progress has an invalid structure.');
        }

        return $lessons;
    }

    public function recordLessonCompletion(
        string $userId,
        string $layoutId,
        string $pathId,
        int $pathVersion,
        string $lessonId,
        int $accuracy,
        int $onBeat,
        ?bool $passed,
    ): ?bool {
        $state = $this->readProgress($userId);
        $existing = $state[$layoutId][$pathId][(string)$pathVersion][$lessonId] ?? [];
        if (!is_array($existing)) {
            throw new RuntimeException('Stored lesson progress has an invalid structure.');
        }

        if ($passed === false && ($existing['passed'] ?? false) === true) {
            $passed = true;
        }
        unset($existing['checkpoint']);
        $state[$layoutId][$pathId][(string)$pathVersion][$lessonId] = [
            'completed' => true,
            'attempts' => (int)($existing['attempts'] ?? 0) + 1,
            'accuracy' => $accuracy,
            'onBeat' => $onBeat,
            'passed' => $passed,
            'updatedAt' => time(),
        ];

        $this->writeProgress($userId, $state);

        return $passed;
    }

    /**
     * @param array{nextBlockIndex: int, correctCount: int, onBeatCount: int, totalCharacters: int} $checkpoint
     */
    public function saveLessonCheckpoint(
        string $userId,
        string $layoutId,
        string $pathId,
        int $pathVersion,
        string $lessonId,
        array $checkpoint,
    ): void {
        $state = $this->readProgress($userId);
        $existing = $state[$layoutId][$pathId][(string)$pathVersion][$lessonId] ?? [];
        if (!is_array($existing)) {
            throw new RuntimeException('Stored lesson progress has an invalid structure.');
        }

        $existing['completed'] = $existing['completed'] ?? false;
        $existing['attempts'] = $existing['attempts'] ?? 0;
        $existing['accuracy'] = $existing['accuracy'] ?? 0;
        $existing['onBeat'] = $existing['onBeat'] ?? 0;
        $existing['passed'] = $existing['passed'] ?? null;
        $existing['checkpoint'] = $checkpoint;
        $existing['updatedAt'] = time();
        $state[$layoutId][$pathId][(string)$pathVersion][$lessonId] = $existing;

        $this->writeProgress($userId, $state);
    }

    public function clearLessonCheckpoint(
        string $userId,
        string $layoutId,
        string $pathId,
        int $pathVersion,
        string $lessonId,
    ): void {
        $state = $this->readProgress($userId);
        $existing = $state[$layoutId][$pathId][(string)$pathVersion][$lessonId] ?? null;
        if (!is_array($existing) || !array_key_exists('checkpoint', $existing)) {
            return;
        }

        unset($existing['checkpoint']);
        if (($existing['completed'] ?? false) === false
            && ($existing['attempts'] ?? 0) === 0) {
            unset($state[$layoutId][$pathId][(string)$pathVersion][$lessonId]);
        } else {
            $existing['updatedAt'] = time();
            $state[$layoutId][$pathId][(string)$pathVersion][$lessonId] = $existing;
        }

        $this->writeProgress($userId, $state);
    }

    /**
     * @return array<string, mixed>
     */
    private function readProgress(string $userId): array
    {
        $json = $this->config->getUserValue($userId, self::APP_ID, self::PROGRESS_KEY, '{}');
        try {
            $state = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Stored lesson progress is invalid JSON.', 0, $exception);
        }
        if (!is_array($state)) {
            throw new RuntimeException('Stored lesson progress has an invalid structure.');
        }

        return $state;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function writeProgress(string $userId, array $state): void
    {
        try {
            $encoded = json_encode($state, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Unable to encode lesson progress.', 0, $exception);
        }
        $this->config->setUserValue($userId, self::APP_ID, self::PROGRESS_KEY, $encoded);
    }
}
