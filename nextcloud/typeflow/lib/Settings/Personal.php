<?php

declare(strict_types=1);

namespace OCA\TypeFlow\Settings;

use OCA\TypeFlow\Service\LearningContentLoader;
use OCA\TypeFlow\Service\UserStateService;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IConfig;
use OCP\IUserSession;
use OCP\Settings\ISettings;
use OCP\Util;

class Personal implements ISettings
{
    public function __construct(
        private readonly IConfig $config,
        private readonly IUserSession $userSession,
    ) {
    }

    public function getForm(): TemplateResponse
    {
        $user = $this->userSession->getUser();
        $selectedLayout = $user === null
            ? ''
            : (new UserStateService($this->config))->getSelectedLayout($user->getUID());
        $packages = (new LearningContentLoader())->loadAll();
        $layouts = array_map(static fn (array $package): array => $package['layout'], $packages);

        Util::addScript('typeflow', 'keyboard');
        Util::addScript('typeflow', 'settings');
        Util::addStyle('typeflow', 'app');

        return new TemplateResponse('typeflow', 'settings-personal', [
            'layouts' => $layouts,
            'selectedLayout' => $selectedLayout,
        ]);
    }

    public function getSection(): string
    {
        return 'typeflow';
    }

    public function getPriority(): int
    {
        return 50;
    }
}
