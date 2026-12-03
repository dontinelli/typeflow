<?php

declare(strict_types=1);

namespace OCA\TypeFlow\Settings;

use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Settings\IIconSection;

class PersonalSection implements IIconSection
{
    public function __construct(
        private readonly IL10N $l10n,
        private readonly IURLGenerator $urlGenerator,
    ) {
    }

    public function getID(): string
    {
        return 'typeflow';
    }

    public function getName(): string
    {
        return $this->l10n->t('TypeFlow');
    }

    public function getPriority(): int
    {
        return 95;
    }

    public function getIcon(): string
    {
        return $this->urlGenerator->imagePath('core', 'actions/settings-dark.svg');
    }
}
