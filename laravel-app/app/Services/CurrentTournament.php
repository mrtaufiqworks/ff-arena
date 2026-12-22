<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Tournament;

/** Resolves the active tournament edition (configured in the Admin Portal, never hardcoded). */
class CurrentTournament
{
    private ?Tournament $cached = null;

    public function get(): ?Tournament
    {
        return $this->cached ??= Tournament::active()?->load(['windows', 'settings']);
    }

    public function require(): Tournament
    {
        return $this->get() ?? throw new BusinessRuleException(__('errors.no_active_tournament'));
    }

    public function forget(): void
    {
        $this->cached = null;
    }
}
