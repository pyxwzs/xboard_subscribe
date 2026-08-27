<?php

namespace App\Services;

use App\Models\User;
use App\Services\TrafficResetService;

class UserService
{
    public function getResetDay(User $user): ?int
    {
        $trafficResetService = app(TrafficResetService::class);
        $nextResetTime = $trafficResetService->calculateNextResetTime($user);

        if (!$nextResetTime) {
            return null;
        }

        $now = time();
        $resetTimestamp = $nextResetTime->timestamp;

        if ($resetTimestamp <= $now) {
            return 0;
        }

        return (int) ceil(($resetTimestamp - $now) / 86400);
    }

    public function isAvailable(User $user): bool
    {
        if (!$user->banned && $user->transfer_enable && ($user->expired_at > time() || $user->expired_at === null)) {
            return true;
        }
        return false;
    }
}
