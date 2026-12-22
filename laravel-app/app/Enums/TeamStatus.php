<?php

namespace App\Enums;

enum TeamStatus: string
{
    use Transitions;

    case DRAFT = 'DRAFT';
    case SUBMITTED = 'SUBMITTED';
    case UNDER_REVIEW = 'UNDER_REVIEW';
    case CORRECTION_REQUIRED = 'CORRECTION_REQUIRED';
    case APPROVED = 'APPROVED';
    case REJECTED = 'REJECTED';
    case WAITLISTED = 'WAITLISTED';
    case WITHDRAWN = 'WITHDRAWN';
    case DISQUALIFIED = 'DISQUALIFIED';

    public static function transitions(): array
    {
        return [
            'DRAFT' => [self::SUBMITTED, self::WAITLISTED, self::WITHDRAWN],
            'WAITLISTED' => [self::SUBMITTED, self::WITHDRAWN],
            'SUBMITTED' => [self::UNDER_REVIEW, self::CORRECTION_REQUIRED, self::APPROVED, self::REJECTED, self::WITHDRAWN],
            'UNDER_REVIEW' => [self::CORRECTION_REQUIRED, self::APPROVED, self::REJECTED, self::WITHDRAWN],
            'CORRECTION_REQUIRED' => [self::SUBMITTED, self::WITHDRAWN, self::REJECTED],
            'APPROVED' => [self::DISQUALIFIED, self::WITHDRAWN],
            'REJECTED' => [],
            'WITHDRAWN' => [],
            'DISQUALIFIED' => [],
        ];
    }

    /** Statuses that occupy a tournament slot for capacity purposes. */
    public static function occupyingSlot(): array
    {
        return [self::SUBMITTED->value, self::UNDER_REVIEW->value, self::CORRECTION_REQUIRED->value, self::APPROVED->value];
    }

    public function isEditableByCaptain(): bool
    {
        return in_array($this, [self::DRAFT, self::CORRECTION_REQUIRED, self::WAITLISTED], true);
    }
}
