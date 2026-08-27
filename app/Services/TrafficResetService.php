<?php

namespace App\Services;

use App\Models\User;
use App\Models\Plan;
use Carbon\Carbon;

/**
 * Read-only traffic reset calculator for subscribe placeholders.
 */
class TrafficResetService
{
    public function calculateNextResetTime(User $user): ?Carbon
    {
        if (
            !$user->plan
            || $user->plan->reset_traffic_method === Plan::RESET_TRAFFIC_NEVER
            || ($user->plan->reset_traffic_method === Plan::RESET_TRAFFIC_FOLLOW_SYSTEM
                && (int) admin_setting('reset_traffic_method', Plan::RESET_TRAFFIC_MONTHLY) === Plan::RESET_TRAFFIC_NEVER)
            || $user->expired_at === null
        ) {
            return null;
        }

        $resetMethod = $user->plan->reset_traffic_method;

        if ($resetMethod === Plan::RESET_TRAFFIC_FOLLOW_SYSTEM) {
            $resetMethod = (int) admin_setting('reset_traffic_method', Plan::RESET_TRAFFIC_MONTHLY);
        }

        $now = Carbon::now(config('app.timezone'));

        return match ($resetMethod) {
            Plan::RESET_TRAFFIC_FIRST_DAY_MONTH => $this->getNextMonthFirstDay($now),
            Plan::RESET_TRAFFIC_MONTHLY => $this->getNextMonthlyReset($user, $now),
            Plan::RESET_TRAFFIC_FIRST_DAY_YEAR => $this->getNextYearFirstDay($now),
            Plan::RESET_TRAFFIC_YEARLY => $this->getNextYearlyReset($user, $now),
            default => null,
        };
    }

    private function getNextMonthFirstDay(Carbon $from): Carbon
    {
        return $from->copy()->addMonth()->startOfMonth();
    }

    private function getNextMonthlyReset(User $user, Carbon $from): Carbon
    {
        $expiredAt = Carbon::createFromTimestamp($user->expired_at, config('app.timezone'));
        $resetDay = $expiredAt->day;
        $resetTime = [$expiredAt->hour, $expiredAt->minute, $expiredAt->second];

        $currentMonthTarget = $from->copy()->day($resetDay)->setTime(...$resetTime);
        if ($currentMonthTarget->timestamp > $from->timestamp) {
            return $currentMonthTarget;
        }

        $nextMonthTarget = $from->copy()->startOfMonth()->addMonths(1)->day($resetDay)->setTime(...$resetTime);

        if ($nextMonthTarget->month !== ($from->month % 12) + 1) {
            $nextMonth = ($from->month % 12) + 1;
            $nextYear = $from->year + ($from->month === 12 ? 1 : 0);
            $lastDayOfNextMonth = Carbon::create($nextYear, $nextMonth, 1)->endOfMonth()->day;
            $targetDay = min($resetDay, $lastDayOfNextMonth);
            $nextMonthTarget = Carbon::create($nextYear, $nextMonth, $targetDay)->setTime(...$resetTime);
        }

        return $nextMonthTarget;
    }

    private function getNextYearFirstDay(Carbon $from): Carbon
    {
        return $from->copy()->addYear()->startOfYear();
    }

    private function getNextYearlyReset(User $user, Carbon $from): Carbon
    {
        $expiredAt = Carbon::createFromTimestamp($user->expired_at, config('app.timezone'));
        $resetMonth = $expiredAt->month;
        $resetDay = $expiredAt->day;
        $resetTime = [$expiredAt->hour, $expiredAt->minute, $expiredAt->second];

        $currentYearTarget = $from->copy()->month($resetMonth)->day($resetDay)->setTime(...$resetTime);
        if ($currentYearTarget->timestamp > $from->timestamp) {
            return $currentYearTarget;
        }

        $nextYearTarget = $from->copy()->startOfYear()->addYears(1)->month($resetMonth)->day($resetDay)->setTime(...$resetTime);

        if ($nextYearTarget->month !== $resetMonth) {
            $nextYear = $from->year + 1;
            $lastDayOfMonth = Carbon::create($nextYear, $resetMonth, 1)->endOfMonth()->day;
            $targetDay = min($resetDay, $lastDayOfMonth);
            $nextYearTarget = Carbon::create($nextYear, $resetMonth, $targetDay)->setTime(...$resetTime);
        }

        return $nextYearTarget;
    }
}
