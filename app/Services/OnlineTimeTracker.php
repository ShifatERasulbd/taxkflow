<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserSession;
use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * How long each user is online per day (table_user_session).
 *
 * While the app is open and in use, the browser sends a heartbeat every HEARTBEAT_SECONDS
 * (OnlineTimeContext.jsx); each one adds the time since the previous heartbeat to the running session.
 * A longer gap than IDLE_GAP_SECONDS (tab closed, computer asleep, user idle, network down) is not
 * counted: the running session ends at its last heartbeat and the next heartbeat starts a new one.
 * Several tabs or devices share the one running session, so the same minute never counts twice.
 *
 * Days are the user's local days (the browser's timezone); a session that runs past midnight is
 * split there, so each part counts toward its own day.
 */
class OnlineTimeTracker
{
    public const HEARTBEAT_SECONDS = 60;

    /** Background tabs may run their timer late (Chrome: at most once a minute), so allow a few missed beats */
    public const IDLE_GAP_SECONDS = 180;

    /** The user is online now: extend their running session, or start one. */
    public function heartbeat(User $user, ?string $timezone): void
    {
        $timezone = self::timezone($timezone);

        DB::transaction(function () use ($user, $timezone) {
            $this->lockUser($user);
            $now = Carbon::now();
            $open = $this->openSession($user);

            if ($open && $this->isLive($open, $now)) {
                $this->advance($open, $now);

                return;
            }

            $this->closeStale($user);
            $this->start($user->id, $now, $now, $timezone);
        });
    }

    /** Logout: count the time up to now and end the running session. */
    public function end(User $user): void
    {
        DB::transaction(function () use ($user) {
            $this->lockUser($user);
            $now = Carbon::now();
            $open = $this->openSession($user);

            if ($open && $this->isLive($open, $now)) {
                $this->advance($open, $now)->forceFill(['logged_out_at' => $now])->save();
            }

            $this->closeStale($user);
        });
    }

    /** The running session when the user is online now, else null */
    public function liveSession(User $user): ?UserSession
    {
        $open = $this->openSession($user);

        return $open && $this->isLive($open, Carbon::now()) ? $open : null;
    }

    /** Which of these users are online now (a live running session) */
    public function onlineAmong(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return UserSession::query()
            ->whereIn('user_id', $userIds)
            ->whereNull('logged_out_at')
            ->where('last_seen_at', '>=', Carbon::now()->subSeconds(self::IDLE_GAP_SECONDS))
            ->distinct()
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** The timezone of the user's latest session (where they work from), else the given one */
    public function timezoneOf(User $user, ?string $fallback): string
    {
        $latest = UserSession::query()->where('user_id', $user->id)->latest('last_seen_at')->value('timezone');

        return self::timezone($latest ?: $fallback);
    }

    /**
     * The user's online time for the last $days days (today first, days without time included as 0),
     * in the given timezone. `current` is the running session, null when they're not online now.
     * $withSessions adds each day's sessions (login → last activity), oldest first.
     */
    public function summary(User $user, ?string $timezone, int $days = 7, bool $withSessions = false): array
    {
        $timezone = self::timezone($timezone);
        $now = Carbon::now();
        $today = $now->copy()->setTimezone($timezone)->startOfDay();
        $dates = array_map(fn (int $i) => $today->copy()->subDays($i)->toDateString(), range(0, $days - 1));

        $totals = DB::table('table_user_session')
            ->where('user_id', $user->id)
            ->whereBetween('work_date', [end($dates), $dates[0]])
            ->groupBy('work_date')
            ->get([
                'work_date',
                DB::raw('SUM(duration_seconds) AS seconds'),
                DB::raw('COUNT(*) AS sessions'),
                DB::raw('MIN(logged_in_at) AS first_login_at'),
                DB::raw('MAX(last_seen_at) AS last_seen_at'),
            ])
            ->keyBy('work_date');

        $open = $this->openSession($user);
        $live = $open && $this->isLive($open, $now);

        $sessions = $withSessions
            ? UserSession::query()
                ->where('user_id', $user->id)
                ->whereBetween('work_date', [end($dates), $dates[0]])
                ->orderBy('logged_in_at')
                ->get()
                ->groupBy(fn (UserSession $s) => $s->work_date->format('Y-m-d'))
            : collect();

        $daysList = array_map(function (string $date) use ($totals, $sessions, $withSessions, $live, $open) {
            $row = $totals->get($date);
            $day = [
                'date' => $date,
                'seconds' => (int) ($row->seconds ?? 0),
                'sessions' => (int) ($row->sessions ?? 0),
                'first_login_at' => self::iso($row->first_login_at ?? null),
                'last_seen_at' => self::iso($row->last_seen_at ?? null),
            ];

            if ($withSessions) {
                $day['sessions_list'] = $sessions->get($date, collect())->map(fn (UserSession $s) => [
                    'logged_in_at' => $s->logged_in_at->toIso8601String(),
                    'last_seen_at' => $s->last_seen_at->toIso8601String(),
                    'seconds' => $s->duration_seconds,
                    'live' => $live && $s->is($open),
                ])->values()->all();
            }

            return $day;
        }, $dates);

        $lastSeen = DB::table('table_user_session')->where('user_id', $user->id)->max('last_seen_at');

        return [
            'timezone' => $timezone,
            'today' => $dates[0],
            'heartbeat_seconds' => self::HEARTBEAT_SECONDS,
            'idle_gap_seconds' => self::IDLE_GAP_SECONDS,
            'current' => $live ? [
                'online_since' => $open->logged_in_at->toIso8601String(),
                'last_seen_at' => $open->last_seen_at->toIso8601String(),
            ] : null,
            // Last activity ever, also when it's older than the days shown
            'last_seen_at' => self::iso($lastSeen),
            'total_seconds' => array_sum(array_column($daysList, 'seconds')),
            'days' => $daysList,
        ];
    }

    /** A timezone PHP knows (browsers may still send old names such as Asia/Calcutta), else the app's */
    public static function timezone(?string $timezone): string
    {
        return $timezone && in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            ? $timezone
            : config('app.timezone');
    }

    /** Adds the time since the last heartbeat; past midnight, the day's session ends there and the next day's begins */
    private function advance(UserSession $open, Carbon $now): UserSession
    {
        while ($now->greaterThan($midnight = $this->endOfDay($open))) {
            $open->forceFill([
                'duration_seconds' => $open->duration_seconds + self::seconds($open->last_seen_at, $midnight),
                'last_seen_at' => $midnight,
                'logged_out_at' => $midnight,
            ])->save();

            $open = $this->start($open->user_id, $midnight, $midnight, self::timezone($open->timezone));
        }

        $open->forceFill([
            'duration_seconds' => $open->duration_seconds + self::seconds($open->last_seen_at, $now),
            'last_seen_at' => $now,
        ])->save();

        return $open;
    }

    private function start(int $userId, Carbon $from, Carbon $lastSeen, string $timezone): UserSession
    {
        return UserSession::query()->create([
            'user_id' => $userId,
            'work_date' => $from->copy()->setTimezone($timezone)->toDateString(),
            'logged_in_at' => $from,
            'last_seen_at' => $lastSeen,
            'duration_seconds' => self::seconds($from, $lastSeen),
            'timezone' => $timezone,
        ]);
    }

    /** The midnight that ends the session's day, in the app timezone (the one datetimes are stored in) */
    private function endOfDay(UserSession $session): Carbon
    {
        return Carbon::parse($session->work_date->format('Y-m-d'), self::timezone($session->timezone))
            ->addDay()
            ->setTimezone(config('app.timezone'));
    }

    private function openSession(User $user): ?UserSession
    {
        return UserSession::query()
            ->where('user_id', $user->id)
            ->whereNull('logged_out_at')
            ->latest('last_seen_at')
            ->first();
    }

    private function isLive(UserSession $session, Carbon $now): bool
    {
        return self::seconds($session->last_seen_at, $now) <= self::IDLE_GAP_SECONDS;
    }

    /** Sessions left open by a closed tab or a sleeping computer end at their last heartbeat */
    private function closeStale(User $user): void
    {
        UserSession::query()
            ->where('user_id', $user->id)
            ->whereNull('logged_out_at')
            ->update(['logged_out_at' => DB::raw('last_seen_at')]);
    }

    /** One heartbeat at a time per user (several tabs), so none adds the same seconds twice */
    private function lockUser(User $user): void
    {
        DB::table('users')->where('id', $user->id)->lockForUpdate()->value('id');
    }

    private static function seconds(Carbon $from, Carbon $to): int
    {
        return max(0, $to->getTimestamp() - $from->getTimestamp());
    }

    private static function iso(?string $stored): ?string
    {
        return $stored ? Carbon::parse($stored, config('app.timezone'))->toIso8601String() : null;
    }
}
