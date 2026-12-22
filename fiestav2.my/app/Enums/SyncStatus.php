<?php

namespace App\Enums;

enum SyncStatus: string
{
    case PENDING = 'PENDING';
    case SYNCED = 'SYNCED';
    case FAILED = 'FAILED';
}
