<?php

namespace App\Enums;

enum SquadStatus: string
{
    use Transitions;

    case NOT_STARTED = 'NOT_STARTED';
    case IN_PROGRESS = 'IN_PROGRESS';
    case INCOMPLETE = 'INCOMPLETE';
    case SUBMITTED = 'SUBMITTED';
    case UNDER_REVIEW = 'UNDER_REVIEW';
    case CORRECTION_REQUIRED = 'CORRECTION_REQUIRED';
    case APPROVED = 'APPROVED';
    case LOCKED = 'LOCKED';

    public static function transitions(): array
    {
        return [
            'NOT_STARTED' => [self::IN_PROGRESS, self::INCOMPLETE],
            'IN_PROGRESS' => [self::INCOMPLETE, self::SUBMITTED, self::IN_PROGRESS],
            'INCOMPLETE' => [self::IN_PROGRESS, self::SUBMITTED, self::INCOMPLETE],
            'SUBMITTED' => [self::UNDER_REVIEW, self::APPROVED, self::CORRECTION_REQUIRED],
            'UNDER_REVIEW' => [self::APPROVED, self::CORRECTION_REQUIRED],
            'CORRECTION_REQUIRED' => [self::IN_PROGRESS, self::INCOMPLETE, self::SUBMITTED],
            'APPROVED' => [self::LOCKED, self::CORRECTION_REQUIRED],
            'LOCKED' => [],
        ];
    }

    public function allowsCaptainEdits(): bool
    {
        return in_array($this, [self::NOT_STARTED, self::IN_PROGRESS, self::INCOMPLETE, self::CORRECTION_REQUIRED], true);
    }
}
