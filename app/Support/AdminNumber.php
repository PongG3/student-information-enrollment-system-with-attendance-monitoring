<?php

namespace App\Support;

use App\Models\User;

/**
 * Admin ID numbers: ADM-0001, ADM-0002, ... Given automatically when an account becomes an administrator, and
 * never changed or reused, so the audit log can always tell administrators apart. An administrator who is later
 * given another role keeps the number (their earlier log entries still carry it).
 */
class AdminNumber
{
    public const PREFIX = 'ADM-';

    public static function next(): string
    {
        $last = User::whereNotNull('admin_number')->orderByDesc('admin_number')->lockForUpdate()->value('admin_number');
        $n = $last ? (int) substr($last, strlen(self::PREFIX)) : 0;

        return self::PREFIX . str_pad((string) ($n + 1), 4, '0', STR_PAD_LEFT);
    }
}
