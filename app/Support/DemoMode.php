<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Demo mode, switched on and off by the Technical Admin.
 *
 * While it is on, the Project Manager can record a consultation outcome or an
 * ocular visit's site assessment before the booked start time. Every other
 * rule stays in force. Off by default.
 */
class DemoMode
{
    private const KEY = 'settings.demo_mode';

    public static function isOn(): bool
    {
        return (bool) Cache::get(self::KEY, false);
    }

    public static function set(bool $on): void
    {
        $on ? Cache::forever(self::KEY, true) : Cache::forget(self::KEY);
    }
}
