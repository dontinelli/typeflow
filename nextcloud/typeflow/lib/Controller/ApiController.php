<?php

declare(strict_types=1);

namespace OCA\TypeFlow\Controller;

use OCA\TypeFlow\Service\LearningContentLoader;
use OCA\TypeFlow\Service\UserStateService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUserSession;

class ApiController extends Controller
{
    public function __construct(
        string $appName,
        IRequest $request,
        private readonly IConfig $config,
        private readonly IUserSession $userSession,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    public function setLayout(): JSONResponse
    {
        $user = $this->userSession->getUser();
        $layoutId = $this->request->getParam('layoutId');
        if ($user === null) {
            return new JSONResponse(['error' => 'Authentication required.'], 401);
        }
        if (!is_string($layoutId)) {
            return new JSONResponse(['error' => 'A layout ID is required.'], 400);
        }

        $packages = (new LearningContentLoader())->loadAll();
        foreach ($packages as $package) {
            if ($package['layout']['id'] === $layoutId) {
                (new UserStateService($this->config))->setSelectedLayout($user->getUID(), $layoutId);
                return new JSONResponse(['ok' => true]);
            }
        }

        return new JSONResponse(['error' => 'The selected layout is not available.'], 400);
    }

    #[NoAdminRequired]
    public function completeLesson(): JSONResponse
    {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new JSONResponse(['error' => 'Authentication required.'], 401);
        }

        $layoutId = $this->request->getParam('layoutId');
        $pathId = $this->request->getParam('pathId');
        $pathVersion = $this->request->getParam('pathVersion');
        $lessonId = $this->request->getParam('lessonId');
        $accuracy = $this->request->getParam('accuracy');
        $onBeat = $this->request->getParam('onBeat');
        $correctCount = $this->request->getParam('correctCount');
        $onBeatCount = $this->request->getParam('onBeatCount');
        $totalCharacters = $this->request->getParam('totalCharacters');
        if (!is_string($layoutId)
            || !is_string($pathId)
            || !is_int($pathVersion)
            || !is_string($lessonId)
            || !is_int($accuracy)
            || !is_int($onBeat)
            || !is_int($correctCount)
            || !is_int($onBeatCount)
            || !is_int($totalCharacters)
            || $accuracy < 0
            || $accuracy > 100
            || $onBeat < 0
            || $onBeat > 100
            || $correctCount < 0
            || $onBeatCount < 0
            || $totalCharacters <= 0
            || $correctCount > $totalCharacters
            || $onBeatCount > $totalCharacters
            || $accuracy !== (int)round(($correctCount / $totalCharacters) * 100)
            || $onBeat !== (int)round(($onBeatCount / $totalCharacters) * 100)) {
            return new JSONResponse(['error' => 'The lesson result is invalid.'], 400);
        }

        $stateService = new UserStateService($this->config);
        if ($stateService->getSelectedLayout($user->getUID()) !== $layoutId) {
            return new JSONResponse(['error' => 'The selected layout has changed.'], 409);
        }

        $package = null;
        foreach ((new LearningContentLoader())->loadAll() as $candidate) {
            if ($candidate['layout']['id'] === $layoutId) {
                $package = $candidate;
                break;
            }
        }
        $path = $package['learningPath'] ?? null;
        if (!is_array($path)
            || $path['id'] !== $pathId
            || $path['version'] !== $pathVersion) {
            return new JSONResponse(['error' => 'The learning path is not available.'], 400);
        }

        $lesson = null;
        foreach ($path['lessons'] as $candidateLesson) {
            if ($candidateLesson['id'] === $lessonId) {
                $lesson = $candidateLesson;
                break;
            }
        }
        if (!is_array($lesson)) {
            return new JSONResponse(['error' => 'The lesson is not available.'], 400);
        }

        $passed = null;
        if (($lesson['kind'] ?? null) === 'check') {
            $passCriteria = $lesson['pass'];
            $passed = ($correctCount / $totalCharacters) >= $passCriteria['minAccuracy']
                && ($onBeatCount / $totalCharacters) >= $passCriteria['minOnBeat'];
        }

        $passed = $stateService->recordLessonCompletion(
            $user->getUID(),
            $layoutId,
            $pathId,
            $pathVersion,
            $lessonId,
            $accuracy,
            $onBeat,
            $passed,
        );

        return new JSONResponse(['ok' => true, 'passed' => $passed]);
    }

    #[NoAdminRequired]
    #[FrontpageRoute(verb: 'POST', url: '/api/checkpoint')]
    public function saveCheckpoint(): JSONResponse
    {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new JSONResponse(['error' => 'Authentication required.'], 401);
        }

        $layoutId = $this->request->getParam('layoutId');
        $pathId = $this->request->getParam('pathId');
        $pathVersion = $this->request->getParam('pathVersion');
        $lessonId = $this->request->getParam('lessonId');
        $clear = $this->request->getParam('clear', false);
        if (!is_string($layoutId)
            || !is_string($pathId)
            || !is_int($pathVersion)
            || !is_string($lessonId)
            || !is_bool($clear)) {
            return new JSONResponse(['error' => 'The lesson checkpoint is invalid.'], 400);
        }

        $stateService = new UserStateService($this->config);
        if ($stateService->getSelectedLayout($user->getUID()) !== $layoutId) {
            return new JSONResponse(['error' => 'The selected layout has changed.'], 409);
        }

        $package = null;
        foreach ((new LearningContentLoader())->loadAll() as $candidate) {
            if ($candidate['layout']['id'] === $layoutId) {
                $package = $candidate;
                break;
            }
        }
        $path = $package['learningPath'] ?? null;
        if (!is_array($path) || $path['id'] !== $pathId || $path['version'] !== $pathVersion) {
            return new JSONResponse(['error' => 'The learning path is not available.'], 400);
        }

        $lesson = null;
        foreach ($path['lessons'] as $candidateLesson) {
            if ($candidateLesson['id'] === $lessonId) {
                $lesson = $candidateLesson;
                break;
            }
        }
        if (!is_array($lesson) || ($lesson['kind'] ?? null) === 'check') {
            return new JSONResponse(['error' => 'The lesson checkpoint is not available.'], 400);
        }

        if ($clear) {
            $stateService->clearLessonCheckpoint(
                $user->getUID(),
                $layoutId,
                $pathId,
                $pathVersion,
                $lessonId,
            );
            return new JSONResponse(['ok' => true]);
        }

        $nextBlockIndex = $this->request->getParam('nextBlockIndex');
        $correctCount = $this->request->getParam('correctCount');
        $onBeatCount = $this->request->getParam('onBeatCount');
        $totalCharacters = $this->request->getParam('totalCharacters');
        if (!is_int($nextBlockIndex)
            || !is_int($correctCount)
            || !is_int($onBeatCount)
            || !is_int($totalCharacters)
            || $nextBlockIndex <= 0
            || $nextBlockIndex >= count($lesson['exercises'])
            || $correctCount < 0
            || $onBeatCount < 0
            || $totalCharacters <= 0
            || $correctCount > $totalCharacters
            || $onBeatCount > $totalCharacters) {
            return new JSONResponse(['error' => 'The lesson checkpoint is invalid.'], 400);
        }

        $stateService->saveLessonCheckpoint(
            $user->getUID(),
            $layoutId,
            $pathId,
            $pathVersion,
            $lessonId,
            [
                'nextBlockIndex' => $nextBlockIndex,
                'correctCount' => $correctCount,
                'onBeatCount' => $onBeatCount,
                'totalCharacters' => $totalCharacters,
            ],
        );

        return new JSONResponse(['ok' => true]);
    }
}
