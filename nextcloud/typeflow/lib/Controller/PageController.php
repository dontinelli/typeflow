<?php

declare(strict_types=1);

namespace OCA\TypeFlow\Controller;

use OCA\TypeFlow\Service\LearningContentLoader;
use OCA\TypeFlow\Service\UserStateService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Util;

class PageController extends Controller
{
    public function __construct(
        string $appName,
        IRequest $request,
        private readonly IConfig $config,
        private readonly IUserSession $userSession,
        private readonly IURLGenerator $urlGenerator,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(): TemplateResponse
    {
        Util::addScript($this->appName, 'keyboard');
        Util::addScript($this->appName, 'key-matching');
        Util::addScript($this->appName, 'learning-path');
        Util::addScript($this->appName, 'app');
        Util::addStyle($this->appName, 'app');

        $layout = null;
        $learningPath = null;
        $progress = [];
        $user = $this->userSession->getUser();
        if ($user !== null) {
            $state = new UserStateService($this->config);
            $selectedLayoutId = $state->getSelectedLayout($user->getUID());
            foreach ((new LearningContentLoader())->loadAll() as $package) {
                if ($package['layout']['id'] === $selectedLayoutId) {
                    $layout = $package['layout'];
                    $learningPath = $package['learningPath'];
                    $progress = $state->getLessonProgress(
                        $user->getUID(),
                        $selectedLayoutId,
                        $learningPath['id'],
                        $learningPath['version'],
                    );
                    break;
                }
            }
        }

        return new TemplateResponse(
            $this->appName,
            'index',
            [
                'layout' => $layout,
                'learningPath' => $learningPath,
                'progress' => $progress,
                'settingsUrl' => $this->urlGenerator->linkToRoute(
                    'settings.PersonalSettings.index',
                    ['section' => 'typeflow'],
                ),
            ],
            TemplateResponse::RENDER_AS_USER,
        );
    }
}
