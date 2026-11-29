<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\SchoolSetting;

class SchoolFeatures
{
    private ?bool $usesRegistrationNumbers = null;

    private ?bool $allowsAccessWithoutPayment = null;

    public function usesRegistrationNumbers(): bool
    {
        return $this->usesRegistrationNumbers ??= (bool) SchoolSetting::query()->value('uses_registration_numbers');
    }

    public function allowsAccessWithoutPayment(): bool
    {
        return $this->allowsAccessWithoutPayment ??= (bool) SchoolSetting::query()->value('allow_access_without_payment');
    }

    public function refresh(): void
    {
        $this->usesRegistrationNumbers = null;
        $this->allowsAccessWithoutPayment = null;
    }
}
