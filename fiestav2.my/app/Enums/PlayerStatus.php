<?php

namespace App\Enums;

enum PlayerStatus: string
{
    use Transitions;

    case DRAFT = 'DRAFT';
    case PENDING_SYNC = 'PENDING_SYNC';
    case SUBMITTED = 'SUBMITTED';
    case UNDER_REVIEW = 'UNDER_REVIEW';
    case CORRECTION_REQUIRED = 'CORRECTION_REQUIRED';
    case APPROVED = 'APPROVED';
    case REJECTED = 'REJECTED';
    case RELEASED = 'RELEASED';
    case SUSPENDED = 'SUSPENDED';
    case DISQUALIFIED = 'DISQUALIFIED';

    public static function transitions(): array
    {
        return [
            'DRAFT' => [self::PENDING_SYNC, self::RELEASED],
            'PENDING_SYNC' => [self::SUBMITTED, self::RELEASED],
            'SUBMITTED' => [self::UNDER_REVIEW, self::APPROVED, self::REJECTED, self::CORRECTION_REQUIRED, self::RELEASED, self::PENDING_SYNC, self::SUBMITTED],
            'UNDER_REVIEW' => [self::APPROVED, self::REJECTED, self::CORRECTION_REQUIRED, self::RELEASED],
            'CORRECTION_REQUIRED' => [self::PENDING_SYNC, self::RELEASED, self::REJECTED],
            'APPROVED' => [self::SUSPENDED, self::DISQUALIFIED, self::RELEASED, self::PENDING_SYNC, self::CORRECTION_REQUIRED, self::UNDER_REVIEW],
            'SUSPENDED' => [self::APPROVED, self::DISQUALIFIED],
            'REJECTED' => [],
            'RELEASED' => [],
            'DISQUALIFIED' => [],
        ];
    }

    /** Statuses that hold a squad slot, a jersey number and an active identity registration. */
    public static function active(): array
    {
        return [self::DRAFT, self::PENDING_SYNC, self::SUBMITTED, self::UNDER_REVIEW, self::CORRECTION_REQUIRED, self::APPROVED, self::SUSPENDED];
    }

    public static function activeValues(): array
    {
        return array_map(fn ($s) => $s->value, self::active());
    }

    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }

    public function isEditableByCaptain(): bool
    {
        return in_array($this, [self::DRAFT, self::SUBMITTED, self::CORRECTION_REQUIRED], true);
    }
}
