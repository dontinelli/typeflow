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
        $state[$layoutId][$pathId][(string)$pathVersion][$lessonId] = [
            'completed' => true,
            'attempts' => (int)($existing['attempts'] ?? 0) + 1,
            'accuracy' => $accuracy,
            'onBeat' => $onBeat,
            'passed' => $passed,
            'updatedAt' => time(),
        ];

        try {
            $encoded = json_encode($state, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Unable to encode lesson progress.', 0, $exception);
        }
        $this->config->setUserValue($userId, self::APP_ID, self::PROGRESS_KEY, $encoded);

        return $passed;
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
}
