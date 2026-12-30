<?php

namespace App\Services\AiAssistant;

/**
 * What the AI Assistant may tell one person about their account, read by AccountData for one question.
 *  - person: who they are and what their account can open; given with every reply, so the assistant knows them.
 *  - sections: the data the question is about (their tasks, team, chats, ...), only what their account can see.
 * Nothing here is ever kept as shared knowledge or sent outside the server.
 */
final class AccountContext
{
    /**
     * @param  list<string>  $sections
     */
    public function __construct(
        public readonly string $person,
        public readonly array $sections,
    ) {
    }

    /** The question is about the person's own data: answer from the sections, not from the web or shared answers */
    public function isDataQuestion(): bool
    {
        return $this->sections !== [];
    }

    /** The data for the model */
    public function data(): string
    {
        return implode("\n\n", $this->sections);
    }

    /** The data as a reply of its own, when the model is not available or its answer could not be trusted */
    public function plainReply(): string
    {
        return "Here is what I can see in your account:\n\n".$this->data();
    }

    private const MONTHS = [
        'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'june' => 6, 'july' => 7, 'august' => 8,
        'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12, 'jan' => 1, 'feb' => 2, 'mar' => 3,
        'apr' => 4, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'sept' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    private const WEEKDAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    /**
     * A number, month or weekday in the model's answer that is in neither the data nor $alsoKnown (the question and
     * the recent turns), or null when there is none. A small model sometimes makes up a count or a date; such an
     * answer is not given.
     */
    public function madeUp(string $reply, string $alsoKnown = ''): ?string
    {
        $source = mb_strtolower($this->person."\n".$this->data()."\n".$alsoKnown);
        // A numbered list's "1." is not a fact
        $reply = mb_strtolower(preg_replace('/^\s*\d{1,2}[.)]\s+/mu', '', $reply));

        $known = self::numbers($source);
        foreach (array_keys(self::numbers($reply)) as $number) {
            if (! isset($known[$number])) {
                return (string) $number;
            }
        }

        $months = self::months($source);
        foreach (self::months($reply) as $month => $word) {
            if (! isset($months[$month])) {
                return $word;
            }
        }

        foreach (self::WEEKDAYS as $day) {
            if (preg_match('/\b'.$day.'s?\b/u', $reply) === 1 && preg_match('/\b(?:'.$day.'|'.substr($day, 0, 3).')\b/u', $source) !== 1) {
                return $day;
            }
        }

        return null;
    }

    /** The numbers in a text, as a set ("05" and "5" are one) */
    private static function numbers(string $text): array
    {
        preg_match_all('/\d+/', $text, $matches);
        $numbers = [];
        foreach ($matches[0] as $number) {
            $numbers[ltrim($number, '0') === '' ? '0' : ltrim($number, '0')] = true;
        }

        return $numbers;
    }

    /** month number => the word used; "may" only next to a day number, since it is also a verb */
    private static function months(string $text): array
    {
        $months = [];
        preg_match_all('/\b('.implode('|', array_keys(self::MONTHS)).')\b/u', $text, $matches);
        foreach ($matches[1] as $word) {
            $months[self::MONTHS[$word]] = $word;
        }
        if (preg_match('/\b\d{1,2}(?:st|nd|rd|th)?\s+may\b|\bmay\s+\d{1,2}\b/u', $text) === 1) {
            $months[5] = 'may';
        }

        return $months;
    }
}
