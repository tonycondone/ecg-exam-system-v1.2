<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditDescriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Everything on the IT admin dashboard: account figures, sign-in activity
 * per day, recent account events and setup progress. Built from the users
 * table and the audit log only - it never touches question data.
 */
class DashboardController extends Controller
{
    private const RANGES = [7, 14, 30, 90];

    public function __invoke(Request $request): JsonResponse
    {
        $days = in_array($request->integer('days'), self::RANGES, true) ? $request->integer('days') : 7;
        $from = today()->subDays($days - 1);

        // Sign-in attempts in range, grouped by day in PHP so the result is
        // the same on SQLite and MySQL (no DATE() / timezone differences).
        $attempts = AuditLog::query()
            ->whereIn('action', AuditDescriber::SIGN_IN_ACTIONS)
            ->where('created_at', '>=', today()->subDays(max($days, 2) - 1))
            ->get(['user_id', 'action', 'created_at']);

        $byDay = $attempts->groupBy(fn (AuditLog $a) => $a->created_at->toDateString());

        $series = collect(range(0, $days - 1))->map(function (int $i) use ($from, $byDay) {
            $day = $from->copy()->addDays($i)->toDateString();
            $rows = $byDay->get($day, collect());

            return [
                'date' => $day,
                'sign_ins' => $rows->where('action', 'auth.login')->pluck('user_id')->unique()->count(),
                'failed' => $rows->where('action', 'auth.login.failed')->count(),
            ];
        })->values();

        $signedIn = fn (Carbon $day) => ($byDay->get($day->toDateString(), collect()))
            ->where('action', 'auth.login')->pluck('user_id')->unique()->count();
        $signedToday = $signedIn(today());

        $people = User::query()->where('status', 'active');
        $total = (clone $people)->count();
        $pending = (clone $people)->withAccountStatus('pending')->count();
        $locked = (clone $people)->withAccountStatus('locked')->count();
        $notStarted = (clone $people)->withAccountStatus('pending')->whereNull('two_factor_secret')->count();

        $recent = AuditLog::query()
            ->whereIn('entity_type', AuditDescriber::ACCOUNT_ENTITIES)
            ->whereNotIn('action', [...AuditDescriber::SIGN_IN_ACTIONS, ...AuditDescriber::CANDIDATE_SESSION_ACTIONS, 'auth.logout'])
            ->latest('created_at')->latest('id')
            ->limit(6)
            ->get();

        return $this->success([
            'days' => $days,
            'totals' => [
                'total' => $total,
                'active' => (clone $people)->withAccountStatus('active')->count(),
                'pending' => $pending,
                'locked' => $locked,
            ],
            'sign_ins' => [
                'signed_in' => $signedToday,
                'total' => $total,
                'change_from_yesterday' => $signedToday - $signedIn(today()->subDay()),
            ],
            'series' => $series,
            'setup' => [
                'finished' => max($total - $pending, 0),
                'in_progress' => $pending - $notStarted,
                'not_started' => $notStarted,
            ],
            'locked_users' => User::query()->withAccountStatus('locked')->orderByDesc('locked_at')
                ->limit(5)->pluck('id'),
            'recent_activity' => AuditDescriber::activity($recent),
        ]);
    }
}
