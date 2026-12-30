<?php

namespace App\Services\Writing;

use Illuminate\Support\Carbon;

/**
 * Finds when a topic is about and takes it out of the text, so what is left says what the message is about:
 * dates ("tomorrow", "next Friday", "25 Nov", "from 23 to 25 November", "eod"), times ("at 3pm", "2-4 pm",
 * "this morning"), how long ("for 2 days", "half day") and deadlines ("by Friday", "within 2 days").
 * Dates come back written out ("tomorrow (Monday, 23 November)"), so the person can check them.
 */
final class WhenFinder
{
    private const MONTH = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    private const WEEKDAY = 'monday|tuesday|wednesday|thursday|friday|saturday|sunday';

    private const WEEKDAY_SHORT = 'mon|tues?|wed|thu(?:rs?)?|fri|sat|sun';

    private const DAYS = ['sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6];

    private const NUM = '\d{1,3}(?:\.\d)?|an?|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|(?:a\s+)?couple(?:\s+of)?|(?:a\s+)?few';

    private const NUMBERS = [
        'a' => 1, 'an' => 1, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7,
        'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12,
    ];

    /** Words after "at 5" that make it a number, not a time */
    private const NOT_TIME = '(?:[:.\/-]\d|%|st\b|nd\b|rd\b|th\b|(?:days?|weeks?|months?|years?|hours?|hrs?|minutes?|mins?|pcs|pieces?|units?|items?|people|persons?|orders?|kg|tk|taka|usd|dollars?|percent|times?)\b)';

    /** @var list<array{date: ?Carbon, np: string, adv: string, by: ?string, today: bool, deadline: bool}> */
    private array $tokens = [];

    private array $found = [];

    public function __construct(private readonly Carbon $now)
    {
    }

    /**
     * @return array{rest: string, when: ?string, when_np: ?string, start: ?Carbon, end: ?Carbon, today: bool,
     *     until: bool, deadline: ?string, deadline_np: ?string, time: ?string, time_np: ?string, time_pre: ?string,
     *     time_period: bool, duration: ?string, span: ?string, days: ?float, delay_by: ?string}
     */
    public function find(string $text): array
    {
        $this->tokens = [];
        $this->found = [
            'when' => null, 'when_np' => null, 'start' => null, 'end' => null, 'today' => false, 'until' => false,
            'deadline' => null, 'deadline_np' => null, 'time' => null, 'time_np' => null, 'time_pre' => null,
            'time_period' => false, 'duration' => null, 'span' => null, 'days' => null, 'delay_by' => null,
        ];

        $s = ' '.$text.' ';
        $s = $this->times($s);
        $s = $this->dates($s);
        $s = $this->durations($s);
        $s = $this->roles($s);
        $this->joinTimeToDeadline();

        $this->found['rest'] = trim(preg_replace('/\s+/u', ' ', $s));

        return $this->found;
    }

    /* ---------------- times ---------------- */

    private function times(string $s): string
    {
        // "2-4pm", "from 10am to 12pm", "between 2 and 4 pm"
        $s = preg_replace_callback(
            '/(?:\b(?:from|between)\s+)?\b(?<h1>\d{1,2})(?:[:.](?<m1>[0-5]\d))?\s*(?:(?<a1>[ap])\.?\s?m\.?)?\s*(?:-|–|to|till|until|and)\s*(?<h2>\d{1,2})(?:[:.](?<m2>[0-5]\d))?\s*(?<a2>[ap])\.?\s?m\.?(?![a-z])/iu',
            function (array $m) {
                $h1 = (int) $m['h1'];
                $h2 = (int) $m['h2'];
                if ($h1 < 1 || $h1 > 12 || $h2 < 1 || $h2 > 12) {
                    return $m[0];
                }
                $a2 = strtolower($m['a2']);
                $a1 = strtolower($m['a1'] ?? '');
                if ($a1 === '') {
                    $a1 = ($h1 === 12 || ($h1 < $h2 && $h2 !== 12)) ? $a2 : ($a2 === 'pm' ? 'am' : 'pm');
                    if ($h2 === 12 && $h1 < 12) {
                        $a1 = 'am';
                    }
                }
                $from = self::clock($h1, (int) ($m['m1'] ?? 0), $a1);
                $to = self::clock($h2, (int) ($m['m2'] ?? 0), $a2);

                return $this->setTime("from {$from} to {$to}", "{$from} to {$to}", 'from');
            },
            $s,
        ) ?? $s;

        // "14:00-15:30"
        $s = preg_replace_callback(
            '/(?:\b(?:from|between)\s+)?\b(?<h1>[01]?\d|2[0-3]):(?<m1>[0-5]\d)\s*(?:-|–|to|till|until|and)\s*(?<h2>[01]?\d|2[0-3]):(?<m2>[0-5]\d)\b/u',
            function (array $m) {
                $from = self::clock24((int) $m['h1'], (int) $m['m1']);
                $to = self::clock24((int) $m['h2'], (int) $m['m2']);

                return $this->setTime("from {$from} to {$to}", "{$from} to {$to}", 'from');
            },
            $s,
        ) ?? $s;

        $pre = '(?:\b(?<pre>at|around|by|before|after|from|until|till)\s+|@\s*)?';

        // "3pm", "at 3:30 p.m.", "by 5 pm"
        $s = preg_replace_callback(
            '/'.$pre.'\b(?<h>\d{1,2})(?:[:.](?<m>[0-5]\d))?\s*(?<a>[ap])\.?\s?m\.?(?![a-z])/iu',
            function (array $m) {
                $h = (int) $m['h'];
                if ($h < 1 || $h > 12) {
                    return $m[0];
                }
                $clock = self::clock($h, (int) ($m['m'] ?? 0), strtolower($m['a']));

                return $this->setTime(self::timeAdverb($m['pre'] ?? '', $clock), $clock, $m['pre'] ?? '');
            },
            $s,
        ) ?? $s;

        // "at 15:30", "10:30"
        $s = preg_replace_callback(
            '/'.$pre.'\b(?<h>[01]?\d|2[0-3]):(?<m>[0-5]\d)\b/u',
            function (array $m) {
                $clock = self::clock24((int) $m['h'], (int) $m['m']);

                return $this->setTime(self::timeAdverb($m['pre'] ?? '', $clock), $clock, $m['pre'] ?? '');
            },
            $s,
        ) ?? $s;

        // "at 5 o'clock"
        $s = preg_replace_callback(
            '/'.$pre.'\b(?<h>\d{1,2})\s*o[\'’]?\s?clock\b/iu',
            function (array $m) {
                $h = (int) $m['h'];
                if ($h < 1 || $h > 12) {
                    return $m[0];
                }
                $clock = self::guessClock($h);

                return $this->setTime(self::timeAdverb($m['pre'] ?? '', $clock), $clock, $m['pre'] ?? '');
            },
            $s,
        ) ?? $s;

        // "at 3", "@ 10" (work hours: 8-11 in the morning, 12-7 after noon)
        $s = preg_replace_callback(
            '/(?:\b(?<pre>at|around)\s+|@\s*)(?<h>\d{1,2})\b(?!\s*'.self::NOT_TIME.')/iu',
            function (array $m) {
                $h = (int) $m['h'];
                if ($h > 23) {
                    return $m[0];
                }
                $clock = $h === 0 || $h > 12 ? self::clock24($h, 0) : self::guessClock($h);

                return $this->setTime(self::timeAdverb($m['pre'] ?? '', $clock), $clock, $m['pre'] ?? '');
            },
            $s,
        ) ?? $s;

        // "at noon", "by midday"
        $s = preg_replace_callback(
            '/(?:\b(?<pre>at|around|by|before|after|until|till)\s+)?\b(?:12\s*)?(?<w>noon|midday|midnight)\b/iu',
            function (array $m) {
                $w = strtolower($m['w']) === 'midnight' ? 'midnight' : 'noon';
                $pre = strtolower($m['pre'] ?? '');

                return $this->setTime(($pre === '' ? 'at' : ($pre === 'around' ? 'at around' : $pre)).' '.$w, $w, $pre);
            },
            $s,
        ) ?? $s;

        // "after lunch", "at lunchtime"
        $s = preg_replace_callback(
            '/\b(?<pre>after|before|during|at)\s+lunch(?:\s*(?:time|break))?\b|\blunch\s*time\b/iu',
            function (array $m) {
                $pre = strtolower($m['pre'] ?? '') ?: 'at';
                $phrase = $pre === 'at' ? 'at lunchtime' : "{$pre} lunch";

                return $this->setTime($phrase, $phrase, $pre, true);
            },
            $s,
        ) ?? $s;

        // "this morning", "in the afternoon", "tomorrow evening" (the "tomorrow" stays for the dates)
        $s = preg_replace_callback(
            '/\b(?:(?<pre>in\s+the|this|during\s+the)\s+)?(?<w>morning|afternoon|evening)\b/iu',
            function (array $m) {
                $w = strtolower($m['w']);
                $phrase = strtolower($m['pre'] ?? '') === 'this' ? "this {$w}" : "in the {$w}";

                return $this->setTime($phrase, $phrase, '', true);
            },
            $s,
        ) ?? $s;

        return preg_replace_callback('/\btonight\b/iu', fn () => $this->setTime('tonight', 'tonight', '', true), $s) ?? $s;
    }

    /** Keeps the first time found; later ones are only taken out of the text */
    private function setTime(string $adverb, string $np, string $pre, bool $period = false): string
    {
        if ($this->found['time'] === null) {
            $this->found['time'] = $adverb;
            $this->found['time_np'] = $np;
            $this->found['time_pre'] = strtolower($pre) ?: null;
            $this->found['time_period'] = $period;
        }

        return ' ';
    }

    private static function timeAdverb(string $pre, string $clock): string
    {
        return match (strtolower($pre)) {
            'around' => "at around {$clock}",
            'by' => "by {$clock}",
            'before' => "before {$clock}",
            'after' => "after {$clock}",
            'from' => "from {$clock}",
            'until', 'till' => "until {$clock}",
            default => "at {$clock}",
        };
    }

    private static function clock(int $h, int $m, string $ampm): string
    {
        return sprintf('%d:%02d %s', $h, $m, str_starts_with($ampm, 'p') ? 'PM' : 'AM');
    }

    private static function clock24(int $h, int $m): string
    {
        if ($h >= 1 && $h <= 11 && $h < 8) {
            // "2:30" with no am/pm is most likely in the afternoon
            return self::clock($h, $m, 'pm');
        }

        return match (true) {
            $h === 0 => self::clock(12, $m, 'am'),
            $h === 12 => self::clock(12, $m, 'pm'),
            $h > 12 => self::clock($h - 12, $m, 'pm'),
            default => self::clock($h, $m, 'am'),
        };
    }

    /** "at 3" → 3:00 PM, "at 10" → 10:00 AM: the hours people work */
    private static function guessClock(int $h): string
    {
        return self::clock($h, 0, $h >= 8 && $h <= 11 ? 'am' : 'pm');
    }

    /* ---------------- dates ---------------- */

    private function dates(string $s): string
    {
        $M = self::MONTH;

        // "23-25 November", "23 to 25 Nov 2026"
        $s = preg_replace_callback(
            "/\b(?<d1>\d{1,2})(?:st|nd|rd|th)?\s*(?:-|–|to|till|until|and)\s*(?<d2>\d{1,2})(?:st|nd|rd|th)?\s+(?:of\s+)?(?<mon>{$M})\.?(?:,?\s+(?<y>\d{4}))?\b/iu",
            fn (array $m) => $this->datePair((int) $m['d1'], (int) $m['d2'], $m['mon'], $m['y'] ?? '', $m[0]),
            $s,
        ) ?? $s;
        // "November 23-25"
        $s = preg_replace_callback(
            "/\b(?<mon>{$M})\.?\s+(?<d1>\d{1,2})(?:st|nd|rd|th)?\s*(?:-|–|to|till|until|and)\s*(?<d2>\d{1,2})(?:st|nd|rd|th)?(?:,?\s+(?<y>\d{4}))?\b/iu",
            fn (array $m) => $this->datePair((int) $m['d1'], (int) $m['d2'], $m['mon'], $m['y'] ?? '', $m[0]),
            $s,
        ) ?? $s;
        // "2026-11-25"
        $s = preg_replace_callback(
            '/\b(?<y>\d{4})-(?<m>\d{1,2})-(?<d>\d{1,2})\b/u',
            fn (array $m) => $this->dateToken((int) $m['d'], (int) $m['m'], (int) $m['y'], $m[0]),
            $s,
        ) ?? $s;
        // "25 November", "25th of Nov 2026"
        $s = preg_replace_callback(
            "/\b(?<d>\d{1,2})(?:st|nd|rd|th)?(?:\s+of)?\s+(?<mon>{$M})\.?(?:,?\s+(?<y>\d{4}))?\b/iu",
            fn (array $m) => $this->dateToken((int) $m['d'], self::month($m['mon']), (int) ($m['y'] ?? 0), $m[0]),
            $s,
        ) ?? $s;
        // "November 25th", "Nov 25, 2026"
        $s = preg_replace_callback(
            "/\b(?<mon>{$M})\.?\s+(?<d>\d{1,2})(?:st|nd|rd|th)?\b(?!\s*(?:[ap]\.?\s?m\b|:|%))(?:,?\s+(?<y>\d{4}))?/iu",
            fn (array $m) => $this->dateToken((int) $m['d'], self::month($m['mon']), (int) ($m['y'] ?? 0), $m[0]),
            $s,
        ) ?? $s;
        // "25/11", "25/11/2026", "25.11.2026", "25-11-26": day first, unless the first number can't be a month's day
        $numeric = function (array $m) {
            [$a, $b] = [(int) $m['a'], (int) $m['b']];
            [$day, $month] = $a <= 12 && $b > 12 ? [$b, $a] : [$a, $b];

            return $this->dateToken($day, $month, (int) ($m['y'] ?? 0), $m[0]);
        };
        $s = preg_replace_callback('/\b(?<a>\d{1,2})\/(?<b>\d{1,2})(?:\/(?<y>\d{2,4}))?\b/u', $numeric, $s) ?? $s;
        $s = preg_replace_callback('/\b(?<a>\d{1,2})[.-](?<b>\d{1,2})[.-](?<y>\d{2,4})\b/u', $numeric, $s) ?? $s;

        $today = $this->now->copy()->startOfDay();
        $s = preg_replace_callback('/\b(?:the\s+)?day\s+after\s+tomorrow\b/iu', fn () => $this->token($today->copy()->addDays(2)), $s) ?? $s;
        $s = preg_replace_callback('/\btomorrow\b/iu', function () use ($today) {
            $d = $today->copy()->addDay();
            $np = 'tomorrow ('.$this->dateLabel($d).')';

            return $this->token($d, $np, $np);
        }, $s) ?? $s;
        $s = preg_replace_callback('/\btoday\b/iu', fn () => $this->token($today->copy(), 'today', 'today', ['today' => true]), $s) ?? $s;
        $s = preg_replace_callback('/\byesterday\b/iu', fn () => $this->token($today->copy()->subDay(), 'yesterday', 'yesterday'), $s) ?? $s;

        // "this week", "next month", "the coming weekend", "over the weekend"
        $s = preg_replace_callback(
            '/\b(?<mod>this|next|coming|the\s+coming|last|the\s+next)\s+(?<p>weekend|week|month|year)\b/iu',
            function (array $m) use ($today) {
                $mod = str_contains(strtolower($m['mod']), 'coming') || str_contains(strtolower($m['mod']), 'next') ? 'next' : strtolower($m['mod']);
                $p = strtolower($m['p']);
                $np = "{$mod} {$p}";
                $date = match ($np) {
                    'next week' => $today->copy()->next(Carbon::MONDAY),
                    'next month' => $today->copy()->addMonthNoOverflow()->startOfMonth(),
                    'this weekend', 'next weekend' => $today->copy()->next(Carbon::SATURDAY),
                    default => null,
                };
                $by = $np === 'this week' ? 'the end of this week' : ($np === 'this month' ? 'the end of this month' : $np);

                return $this->token($date, $np, $np, ['by' => $by]);
            },
            $s,
        ) ?? $s;
        $s = preg_replace_callback('/\b(?:over|on|during)\s+the\s+weekend\b/iu', fn () => $this->token($today->copy()->next(Carbon::SATURDAY), 'this weekend', 'this weekend'), $s) ?? $s;

        // "end of the day", "end of week", "close of business"
        $s = preg_replace_callback(
            '/\b(?:the\s+)?(?:end|close)\s+of\s+(?:the\s+)?(?<p>day|week|month|business)\b/iu',
            function (array $m) {
                $p = strtolower($m['p']);
                $np = $p === 'business' ? 'the close of business' : "the end of the {$p}";

                return $this->token(null, $np, "by {$np}", ['by' => $np, 'deadline' => true]);
            },
            $s,
        ) ?? $s;

        // "next Friday", "this Monday", "on Fri"
        $weekday = function (string $mod, string $name) use ($today) {
            $dow = self::DAYS[substr(strtolower($name), 0, 3)];
            $date = match ($mod) {
                'last' => $today->copy()->previous($dow),
                'this' => $today->dayOfWeek === $dow ? $today->copy() : $today->copy()->next($dow),
                default => $today->copy()->next($dow),
            };

            return $this->token($date);
        };
        $s = preg_replace_callback(
            '/\b(?:(?<mod>this|next|coming|the\s+coming|last)\s+)?(?<d>'.self::WEEKDAY.')\b/iu',
            fn (array $m) => $weekday(str_contains(strtolower($m['mod'] ?? ''), 'coming') ? 'next' : strtolower($m['mod'] ?? ''), $m['d']),
            $s,
        ) ?? $s;
        $s = preg_replace_callback(
            '/\b(?<pre>on|by|until|till|from|before|this|next|coming|last)\s+(?<d>'.self::WEEKDAY_SHORT.')\b\.?/iu',
            function (array $m) use ($weekday) {
                $pre = strtolower($m['pre']);
                $isMod = in_array($pre, ['this', 'next', 'coming', 'last'], true);

                return ($isMod ? '' : " {$pre}").$weekday($isMod ? ($pre === 'coming' ? 'next' : $pre) : '', $m['d']);
            },
            $s,
        ) ?? $s;

        // "in 3 days", "after two weeks"
        return preg_replace_callback(
            '/\b(?:in|after)\s+(?<n>'.self::NUM.')\s+(?<u>days?|weeks?)\b(?!\s+ago)/iu',
            function (array $m) use ($today) {
                $n = (int) round(self::count($m['n']));
                $date = str_starts_with(strtolower($m['u']), 'week') ? $today->copy()->addWeeks($n) : $today->copy()->addDays($n);

                return $this->token($date);
            },
            $s,
        ) ?? $s;
    }

    private function datePair(int $d1, int $d2, string $month, string $year, string $original): string
    {
        $first = $this->dateToken($d1, self::month($month), (int) $year, '');
        $second = $this->dateToken($d2, self::month($month), (int) $year, '');
        if (trim($first) === '' || trim($second) === '') {
            return $original;
        }

        return " {$first} to {$second} ";
    }

    private function dateToken(int $day, int $month, int $year, string $original): string
    {
        if ($year > 0 && $year < 100) {
            $year += 2000;
        }
        $y = $year ?: $this->now->year;
        if ($month < 1 || $month > 12 || ! checkdate($month, $day, $y)) {
            return $original;
        }
        $date = Carbon::create($y, $month, $day, 0, 0, 0, $this->now->getTimezone());
        // "5 January" said in November is next January (a date long past is most likely next year's)
        if (! $year && $date->lt($this->now->copy()->startOfDay()->subDays(60))) {
            $date->addYear();
        }

        return $this->token($date);
    }

    /** A date found: kept in the list, and marked in the text so phrases like "from … to …" can be read */
    private function token(?Carbon $date, ?string $np = null, ?string $adv = null, array $extra = []): string
    {
        $np ??= $date ? $this->dateLabel($date) : '';
        $sameDay = $date && $date->isSameDay($this->now);
        $this->tokens[] = [
            'date' => $date,
            'np' => $np,
            'adv' => $adv ?? ($sameDay ? 'today' : "on {$np}"),
            'by' => $extra['by'] ?? null,
            'today' => $extra['today'] ?? $sameDay,
            'deadline' => $extra['deadline'] ?? false,
        ];

        return ' §'.(count($this->tokens) - 1).'§ ';
    }

    /** "Friday, 27 November" (and the year when it isn't this one) */
    private function dateLabel(Carbon $date): string
    {
        return $date->format('l, j F').($date->year !== $this->now->year ? ' '.$date->year : '');
    }

    private static function month(string $name): int
    {
        return self::MONTHS[substr(strtolower($name), 0, 3)] ?? 0;
    }

    private static function count(string $n): float
    {
        $n = strtolower(preg_replace('/\s+/', ' ', trim($n)));
        if (is_numeric($n)) {
            return (float) $n;
        }
        if (str_contains($n, 'couple')) {
            return 2;
        }
        if (str_contains($n, 'few')) {
            return 3;
        }

        return self::NUMBERS[$n] ?? 1;
    }

    /* ---------------- how long ---------------- */

    private function durations(string $s): string
    {
        // Before "a day" below, which would read "half a day" as one day
        $s = preg_replace_callback('/(?:\bfor\s+)?\b(?:a\s+)?half(?:\s+a)?[\s-]?day\b/iu', fn () => $this->setDuration('for half a day', 'half a day', 0.5), $s) ?? $s;
        $s = preg_replace_callback(
            '/(?:\bfor\s+)?\b(?:a\s+|the\s+)?(?:full|whole|entire|all)[\s-]?day\b/iu',
            fn () => $this->setDuration('for the whole day', 'the whole day', 1),
            $s,
        ) ?? $s;

        return preg_replace_callback(
            '/(?:\b(?<pre>for|by|within|about|around|approximately|nearly|almost|another)\s+)?\b(?<n>'.self::NUM.')\s*(?<more>more\s+|extra\s+|additional\s+)?(?:-\s*)?(?<u>days?|weeks?|months?|hours?|hrs?|minutes?|mins?)\b(?!\s+ago)/iu',
            function (array $m) {
                if ($this->found['duration'] !== null || $this->found['delay_by'] !== null) {
                    return ' ';
                }
                $raw = strtolower(preg_replace('/\s+/', ' ', trim($m['n'])));
                $n = self::count($raw);
                $unit = self::unit($m['u'], $n);
                $words = str_contains($raw, 'couple') ? 'a couple of' : (str_contains($raw, 'few') ? 'a few' : Wording::number($n));
                $more = trim(strtolower($m['more'] ?? ''));
                $span = trim("{$words} ".($more ? "{$more} " : '').$unit);
                $days = match (true) {
                    str_starts_with($unit, 'day') => $n,
                    str_starts_with($unit, 'week') => $n * 7,
                    str_starts_with($unit, 'month') => $n * 30,
                    default => null,
                };

                $pre = strtolower($m['pre'] ?? '');
                if ($pre === 'by') {
                    $this->found['delay_by'] = "by {$span}";
                } elseif ($pre === 'within') {
                    $this->found['deadline'] ??= "within {$span}";
                    $this->found['deadline_np'] ??= $span;
                } else {
                    $about = in_array($pre, ['about', 'around', 'approximately', 'nearly', 'almost'], true) ? 'about ' : '';
                    $this->found['duration'] = "for {$about}{$span}";
                    $this->found['span'] = $about.$span;
                    $this->found['days'] = $days;
                }

                return ' ';
            },
            $s,
        ) ?? $s;
    }

    private function setDuration(string $duration, string $span, float $days): string
    {
        if ($this->found['duration'] === null) {
            $this->found['duration'] = $duration;
            $this->found['span'] = $span;
            $this->found['days'] = $days;
        }

        return ' ';
    }

    private static function unit(string $unit, float $n): string
    {
        $u = strtolower($unit);
        $base = match (true) {
            str_starts_with($u, 'd') => 'day',
            str_starts_with($u, 'w') => 'week',
            str_starts_with($u, 'mo') => 'month',
            str_starts_with($u, 'h') => 'hour',
            default => 'minute',
        };

        return $n == 1 ? $base : $base.'s';
    }

    /* ---------------- what each date is for ---------------- */

    private function roles(string $s): string
    {
        $t = fn (string $i) => $this->tokens[(int) $i];

        // "from 23 Nov to 25 Nov", "§1§ - §2§", "between … and …"
        $s = preg_replace_callback(
            '/(?:\b(?:from|between)\s+)?§(?<a>\d+)§\s*(?:-|–|to|till|until|through|thru|and)\s*§(?<b>\d+)§/u',
            function (array $m) use ($t) {
                if ($this->found['when'] === null) {
                    [$a, $b] = [$t($m['a']), $t($m['b'])];
                    $this->found['when'] = "from {$a['np']} to {$b['np']}";
                    $this->found['when_np'] = "{$a['np']} to {$b['np']}";
                    $this->found['start'] = $a['date'];
                    $this->found['end'] = $b['date'];
                    if ($a['date'] && $b['date'] && $b['date']->gte($a['date'])) {
                        $this->found['days'] ??= (float) ($a['date']->diffInDays($b['date']) + 1);
                    }
                }

                return ' ';
            },
            $s,
        ) ?? $s;

        // "by Friday", "before 25 Nov", "no later than tomorrow"
        $s = preg_replace_callback(
            '/\b(?<pre>by|before|no\s+later\s+than|latest\s+by|on\s+or\s+before)\s+§(?<i>\d+)§/u',
            function (array $m) use ($t) {
                $token = $t($m['i']);
                if ($this->found['deadline'] === null || str_starts_with($this->found['deadline'], 'within')) {
                    $np = $token['by'] ?? $token['np'];
                    $this->found['deadline'] = (strtolower($m['pre']) === 'before' ? 'before ' : 'by ').$np;
                    $this->found['deadline_np'] = $np;
                }

                return ' ';
            },
            $s,
        ) ?? $s;

        // "until Friday"
        $s = preg_replace_callback(
            '/\b(?:until|till|up\s+to)\s+§(?<i>\d+)§/u',
            function (array $m) use ($t) {
                $token = $t($m['i']);
                if ($this->found['when'] === null) {
                    $this->found['when'] = "until {$token['np']}";
                    $this->found['when_np'] = $token['np'];
                    $this->found['end'] = $token['date'];
                    $this->found['until'] = true;
                }

                return ' ';
            },
            $s,
        ) ?? $s;

        // "from Monday", "starting tomorrow", "effective 1 December"
        $s = preg_replace_callback(
            '/\b(?:from|starting(?:\s+from|\s+on)?|beginning(?:\s+on)?|effective(?:\s+from)?|as\s+of|commencing)\s+§(?<i>\d+)§/u',
            function (array $m) use ($t) {
                $token = $t($m['i']);
                if ($this->found['when'] === null) {
                    $this->found['when'] = "starting {$token['np']}";
                    $this->found['when_np'] = $token['np'];
                    $this->found['start'] = $token['date'];
                    $this->found['today'] = $token['today'];
                }

                return ' ';
            },
            $s,
        ) ?? $s;

        // Any other date: the first one says when ("on Friday", "tomorrow"); "eod" on its own is a deadline
        return preg_replace_callback(
            '/(?:\b(?:on|for|at|in)\s+)?§(?<i>\d+)§/u',
            function (array $m) use ($t) {
                $token = $t($m['i']);
                if ($token['deadline']) {
                    if ($this->found['deadline'] === null) {
                        $this->found['deadline'] = $token['adv'];
                        $this->found['deadline_np'] = $token['np'];
                    }
                } elseif ($this->found['when'] === null) {
                    $this->found['when'] = $token['adv'];
                    $this->found['when_np'] = $token['np'];
                    $this->found['start'] = $token['date'];
                    $this->found['today'] = $token['today'];
                }

                return ' ';
            },
            $s,
        ) ?? $s;
    }

    /** "by 5pm" with "by Friday": one deadline, "by 5:00 PM on Friday, 27 November" */
    private function joinTimeToDeadline(): void
    {
        $f = &$this->found;
        if (! in_array($f['time_pre'], ['by', 'before'], true) || $f['deadline_np'] === null || str_starts_with((string) $f['deadline'], 'within')) {
            return;
        }
        $np = $f['deadline_np'];
        $relative = preg_match('/^(?:today|tomorrow|the end|the close|this|next)/', $np);
        $f['deadline'] = "{$f['time_pre']} {$f['time_np']} ".($relative ? $np : "on {$np}");
        $f['time'] = $f['time_np'] = $f['time_pre'] = null;
    }
}
