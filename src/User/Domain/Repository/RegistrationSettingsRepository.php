<?php

declare(strict_types=1);

namespace App\User\Domain\Repository;

use App\User\Domain\Entity\RegistrationSettings;

interface RegistrationSettingsRepository
{
    /** The stored row, or defaults when nothing was saved yet. */
    public function get(): RegistrationSettings;

    public function save(RegistrationSettings $settings): void;
}
