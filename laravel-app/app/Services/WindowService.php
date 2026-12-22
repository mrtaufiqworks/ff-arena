<?php

namespace App\Services;

use App\Enums\WindowType;
use App\Exceptions\BusinessRuleException;
use App\Models\Tournament;

/** Registration windows enforced with server timestamps (spec §14). */
class WindowService
{
    public function isOpen(Tournament $t, WindowType $type): bool
    {
        $w = $t->windows()->where('window', $type->value)->first();

        return $w !== null && $w->isOpen(now());
    }

    public function anyOpen(Tournament $t, WindowType ...$types): bool
    {
        foreach ($types as $type) {
            if ($this->isOpen($t, $type)) {
                return true;
            }
        }

        return false;
    }

    public function assertOpen(Tournament $t, WindowType ...$types): void
    {
        if (! $this->anyOpen($t, ...$types)) {
            throw new BusinessRuleException(__('errors.window_closed', ['window' => implode(' / ', array_map(fn ($w) => $w->label(), $types))]));
        }
    }

    /** @return array<string, array{open:bool, opens_at:?string, closes_at:?string}> */
    public function summary(Tournament $t): array
    {
        $out = [];
        $windows = $t->windows()->get()->keyBy('window');
        foreach (WindowType::cases() as $type) {
            $w = $windows->get($type->value);
            $out[$type->value] = [
                'open' => $w?->isOpen(now()) ?? false,
                'opens_at' => $w?->opens_at,
                'closes_at' => $w?->closes_at,
            ];
        }

        return $out;
    }
}
