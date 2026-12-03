<?php

declare(strict_types=1);

namespace OCA\TypeFlow\Controller;

use OCA\TypeFlow\Service\LearningContentLoader;
use OCA\TypeFlow\Service\UserStateService;
use OCP\AppFramework\Controller;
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
        if (!is_string($layoutId)
            || !is_string($pathId)
            || !is_int($pathVersion)
            || !is_string($lessonId)
            || !is_int($accuracy)
            || !is_int($onBeat)
            || $accuracy < 0
            || $accuracy > 100
            || $onBeat < 0
            || $onBeat > 100) {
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

        $lessonExists = false;
        foreach ($path['lessons'] as $lesson) {
            if ($lesson['id'] === $lessonId) {
                $lessonExists = true;
                break;
            }
        }
        if (!$lessonExists) {
            return new JSONResponse(['error' => 'The lesson is not available.'], 400);
        }

        $stateService->recordLessonCompletion(
            $user->getUID(),
            $layoutId,
            $pathId,
            $pathVersion,
            $lessonId,
            $accuracy,
            $onBeat,
        );

        return new JSONResponse(['ok' => true]);
    }
}
