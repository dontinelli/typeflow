<?php

declare(strict_types=1);

namespace OCA\TypeFlow\Controller;

use OCA\TypeFlow\Service\LearningContentLoader;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\Util;

class PageController extends Controller
{
    public function __construct(
        string $appName,
        IRequest $request,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(): TemplateResponse
    {
        Util::addScript($this->appName, 'key-matching');
        Util::addScript($this->appName, 'app');
        Util::addStyle($this->appName, 'app');

        return new TemplateResponse(
            $this->appName,
            'index',
            ['packages' => (new LearningContentLoader())->loadAll()],
        );
    }
}
