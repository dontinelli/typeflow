<?php

declare(strict_types=1);

namespace OCP {
    interface IConfig
    {
        public function getUserValue(
            string $userId,
            string $appName,
            string $key,
            string $default = '',
        ): string;

        public function setUserValue(string $userId, string $appName, string $key, string $value): void;
    }
}

namespace {
    require_once __DIR__ . '/../lib/Service/UserStateService.php';

    use OCA\TypeFlow\Service\UserStateService;

    final class InMemoryConfig implements \OCP\IConfig
    {
        /**
         * @var array<string, string>
         */
        private array $values = [];

        public function getUserValue(
            string $userId,
            string $appName,
            string $key,
            string $default = '',
        ): string {
            return $this->values[$userId . ':' . $appName . ':' . $key] ?? $default;
        }

        public function setUserValue(string $userId, string $appName, string $key, string $value): void
        {
            $this->values[$userId . ':' . $appName . ':' . $key] = $value;
        }
    }

    $state = new UserStateService(new InMemoryConfig());
    $state->setSelectedLayout('alice', 'de-CH');
    if ($state->getSelectedLayout('alice') !== 'de-CH') {
        throw new RuntimeException('The selected layout was not retained for the user.');
    }

    $state->recordLessonCompletion('alice', 'de-CH', 'de-CH', 1, 'home-row-foundations', 92, 80, null);
    $state->recordLessonCompletion('alice', 'de-CH', 'de-CH', 1, 'home-row-foundations', 96, 88, null);
    $state->recordLessonCompletion('alice', 'de-CH', 'de-CH', 1, 'home-check', 90, 85, false);
    $state->recordLessonCompletion('alice', 'de-CH', 'de-CH', 1, 'home-check', 96, 90, true);
    $passedAfterRetry = $state->recordLessonCompletion('alice', 'de-CH', 'de-CH', 1, 'home-check', 80, 75, false);
    $state->saveLessonCheckpoint('alice', 'de-CH', 'de-CH', 1, 'resume-lesson', [
        'nextBlockIndex' => 2,
        'correctCount' => 12,
        'onBeatCount' => 10,
        'totalCharacters' => 15,
    ]);
    $checkpoint = $state->getLessonProgress('alice', 'de-CH', 'de-CH', 1)['resume-lesson']['checkpoint'] ?? null;
    $state->recordLessonCompletion('alice', 'de-CH', 'de-CH', 1, 'resume-lesson', 80, 70, null);
    $checkpointClearedOnCompletion = !isset(
        $state->getLessonProgress('alice', 'de-CH', 'de-CH', 1)['resume-lesson']['checkpoint'],
    );
    $state->saveLessonCheckpoint('alice', 'de-CH', 'de-CH', 1, 'resume-lesson', [
        'nextBlockIndex' => 1,
        'correctCount' => 3,
        'onBeatCount' => 3,
        'totalCharacters' => 4,
    ]);
    $state->clearLessonCheckpoint('alice', 'de-CH', 'de-CH', 1, 'resume-lesson');
    $checkpointCleared = !isset(
        $state->getLessonProgress('alice', 'de-CH', 'de-CH', 1)['resume-lesson']['checkpoint'],
    );
    $progress = $state->getLessonProgress('alice', 'de-CH', 'de-CH', 1);
    $checkProgress = $state->getLessonProgress('alice', 'de-CH', 'de-CH', 1);
    if (($progress['home-row-foundations']['attempts'] ?? null) !== 2
        || ($progress['home-row-foundations']['accuracy'] ?? null) !== 96
        || ($progress['home-row-foundations']['onBeat'] ?? null) !== 88
        || ($checkProgress['home-check']['attempts'] ?? null) !== 3
        || ($checkProgress['home-check']['passed'] ?? null) !== true
        || $checkpoint !== [
            'nextBlockIndex' => 2,
            'correctCount' => 12,
            'onBeatCount' => 10,
            'totalCharacters' => 15,
        ]
        || !$checkpointClearedOnCompletion
        || !$checkpointCleared
        || $passedAfterRetry !== true
        || ($state->getLessonProgress('bob', 'de-CH', 'de-CH', 1) !== [])
        || ($state->getLessonProgress('alice', 'en-US', 'en-US', 1) !== [])) {
        throw new RuntimeException('Lesson progress was not stored or isolated correctly.');
    }

    echo "User state tests passed.\n";
}
