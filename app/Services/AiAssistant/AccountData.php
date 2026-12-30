<?php

namespace App\Services\AiAssistant;

use App\Models\User;
use App\Services\ChatService;
use App\Services\OnlineTimeTracker;
use Illuminate\Support\Collection;

/**
 * What a question to the AI Assistant asks about the person's own data, read for them by AccountSections: their tasks,
 * calendar, projects, team, chats, work updates, online time, and the company pages their account can open. Only what
 * their account can see, and nothing is changed. A question about how to use the app, or a general one, gets no data,
 * only who the person is; a short follow-up ("and which are overdue?") uses the topics of the question before it.
 */
final class AccountData
{
    /** At most this much data goes to the model: it reads 2048 tokens in all (the context size LocalModelWriter uses) */
    private const MAX_CHARS = 3000;

    /** Topic => the words that ask for it */
    private const TOPICS = [
        'summary' => '/\b(?:summary|summari[sz]e|overview|catch me up|brief me|what(?:\'s| is) (?:new|going on|happening)|anything new|my (?:day|week|progress|status|work|workload)|plan (?:for )?(?:my )?(?:day|today|week)|what should i (?:do|work on|focus on|start)|where do i stand|how am i doing)\b/iu',
        'me' => '/\b(?:my name|who am i|who i am|know me|about me|my (?:role|roles|email|e-mail|department|dept|company|organi[sz]ation|account|profile|permissions?|access|job|position|title|location|manager|boss)|what (?:can|may) i (?:do|access|see|open|use)|which pages|what pages|am i (?:an? |the )?(?:admin|owner|manager|super ?admin))\b/iu',
        'tasks' => '/\b(?:tasks?|to-?dos?|sub-?tasks?|overdue|deadlines?|due(?! to\b)|workload|backlog|assigned|pending|in progress|working on|work on)\b/iu',
        'given' => '/\b(?:i (?:gave|assigned|created|made|delegated)|(?:gave|assigned|delegated|given) to|for others|for other people|for my team)\b/iu',
        'calendar' => '/\b(?:calendar|schedules?|scheduled|today|tonight|tomorrow|this week|next week|this month|upcoming|agenda|coming up)\b/iu',
        'projects' => '/\b(?:projects?|milestones?)\b/iu',
        'team' => '/\b(?:team|teammates?|colleagues?|co-?workers?|members?|staff|employees?|who works|everyone|everybody|people|who(?:\'s| is) online|online now)\b/iu',
        'users' => '/\b(?:users?|accounts)\b/iu',
        'departments' => '/\b(?:departments?|depts?)\b/iu',
        'roles' => '/\b(?:roles?|permissions?|who can|who has access)\b/iu',
        'recurring' => '/\b(?:recurring|repeat(?:s|ing|ed)?|(?:daily|weekly|monthly|yearly) tasks?)\b/iu',
        'chat' => '/\b(?:chats?|messages?|messaged|unread|conversations?|groups?|inbox|dms?|said|says|wrote|texted|replied|told me|sent me)\b/iu',
        'updates' => '/\b(?:work updates?|update timings?|updates? (?:due|interval|time|timing)|(?:my|last|latest|next|missed) updates?|updates? (?:from|by|of)|give an update|status updates?)\b/iu',
        'online' => '/\b(?:online|offline|logged (?:in|on)|log ?in time|screen time|last seen|time (?:spent|online|worked)|hours? (?:worked|online|spent)|how long (?:was|have) i)\b/iu',
        'companies' => '/\b(?:compan(?:y|ies)|organi[sz]ations?|clients?|customers?)\b/iu',
    ];

    /** "How do I ...", "where is ...": questions on using the app, answered from the app notes */
    private const HOW_TO = '/^\s*(?:how\s+(?:do|can|could|should|would|to)\b|where\s+(?:do|can|is|are|should|would|to)\b|is\s+(?:there|it\s+possible)\b|can\s+you\s+(?:explain|tell me how)\b|explain\b|what\s+happens\s+(?:if|when)\b|what\s+(?:is|are|does)\s+(?:an?\s+|the\s+)?(?:page|button|feature|recurring task|sub-?task|role|permission|update timing|overview)s?\b)/iu';

    /** ...unless it still asks for their data */
    private const WANTS_DATA = '/\b(?:my name|how many|how much|list|show me|which (?:of )?my|overdue|unread|due (?:today|tomorrow)|what did|status of)\b/iu';

    private const FOLLOW_UP = '/^\s*(?:and|or|what about|how about|also|then|which|those|these|them|they|it|that|the (?:first|second|last|other)|more|any (?:more|others?)|others?|why|when|who|details?|tell me more|show (?:them|me more)|only)\b/iu';

    private const SELF = '/\b(?:my|mine|me|i|i\'m|i\'ve|myself)\b/iu';

    private const UNREAD = '/\b(?:unread|new messages?|not read|missed messages?)\b/iu';

    /** Name parts too common to stand for one person */
    private const COMMON = ['super', 'admin', 'user', 'test', 'team', 'manager', 'sales', 'staff', 'owner', 'demo', 'guest', 'support', 'account', 'office', 'info', 'executive', 'member'];

    public function __construct(
        private readonly ChatService $chat,
        private readonly OnlineTimeTracker $tracker,
    ) {
    }

    /**
     * @param  list<array{role: string, content: string}>  $history  earlier turns, oldest first
     */
    public function read(User $user, string $message, array $history = []): AccountContext
    {
        $sections = new AccountSections($user, $this->chat, $this->tracker);
        $plan = $this->plan($sections, $message);

        // A short follow-up with nothing of its own: the topics of the question before it
        if ($this->isEmpty($plan) && preg_match(self::FOLLOW_UP, $message) === 1 && str_word_count($message) <= 10) {
            $previous = collect($history)->where('role', 'user')->last();
            if ($previous !== null) {
                $plan = $this->plan($sections, (string) $previous['content']);
            }
        }

        return new AccountContext($sections->person(), $this->fit($this->sections($sections, $plan)));
    }

    /** The topics and the people, projects, ... a question names */
    private function plan(AccountSections $sections, string $message): array
    {
        $plan = ['topics' => [], 'people' => collect(), 'tasks' => collect(), 'projects' => collect(), 'departments' => collect(),
            'roles' => collect(), 'groups' => collect(), 'self' => preg_match(self::SELF, $message) === 1,
            'unread' => preg_match(self::UNREAD, $message) === 1];

        if (preg_match(self::HOW_TO, $message) === 1 && preg_match(self::WANTS_DATA, $message) !== 1) {
            return $plan;
        }

        foreach (self::TOPICS as $topic => $pattern) {
            if (preg_match($pattern, $message) === 1) {
                $plan['topics'][] = $topic;
            }
        }

        $text = mb_strtolower($message);
        $plan['people'] = $this->people($sections->visiblePeople(), $text);
        $plan['tasks'] = $sections->tasksNamedIn($message);
        $plan['projects'] = $sections->visibleProjects()->filter(fn ($p) => self::names($text, $p->name))->take(2)->values();
        $plan['departments'] = $sections->visibleDepartments()->filter(fn ($d) => self::names($text, $d->name))->take(1)->values();
        $plan['roles'] = $sections->visibleRoles()->filter(fn ($r) => self::names($text, $r->name))->take(1)->values();
        $plan['groups'] = $sections->groupChats()->filter(fn ($c) => self::names($text, $c->name))->take(1)->values();

        return $plan;
    }

    private function isEmpty(array $plan): bool
    {
        return $plan['topics'] === [] && $plan['people']->isEmpty() && $plan['tasks']->isEmpty() && $plan['projects']->isEmpty()
            && $plan['departments']->isEmpty() && $plan['roles']->isEmpty() && $plan['groups']->isEmpty();
    }

    /** The people a question names: by full name, else by a distinctive part of it ("Tanvie", "Nasima") */
    private function people(Collection $people, string $text): Collection
    {
        $full = $people->filter(fn (User $p) => self::names($text, $p->name));
        if ($full->isNotEmpty()) {
            return $full->take(2)->values();
        }

        return $people->filter(function (User $p) use ($text): bool {
            foreach (preg_split('/\s+/u', mb_strtolower(trim($p->name))) as $part) {
                if (mb_strlen($part) >= 4 && ! in_array($part, self::COMMON, true) && self::names($text, $part)) {
                    return true;
                }
            }

            return false;
        })->take(2)->values();
    }

    /** The text holds $name as a whole word or words */
    private static function names(string $text, ?string $name): bool
    {
        $name = mb_strtolower(trim((string) $name));
        if (mb_strlen($name) < 3) {
            return false;
        }

        return preg_match('/(?<![\p{L}\p{N}])'.preg_quote($name, '/').'(?![\p{L}\p{N}])/u', $text) === 1;
    }

    /** The parts to read, the ones the question names first */
    private function sections(AccountSections $s, array $plan): array
    {
        $topics = array_flip($plan['topics']);
        $others = $plan['people']->reject(fn (User $p) => $s->isAsker($p))->isNotEmpty();
        // "What is Tanvie working on?" is about Tanvie, not the asker's own tasks
        $own = ! $others || $plan['self'];
        $out = [];

        foreach ($plan['people'] as $person) {
            $out[] = $s->someone(User::query()->findOrFail($person->id));
        }
        foreach ($plan['tasks'] as $task) {
            $out[] = $s->task($task);
        }
        foreach ($plan['projects'] as $project) {
            $out[] = $s->project($project);
        }
        foreach ($plan['departments'] as $department) {
            $out[] = $s->department($department);
        }
        foreach ($plan['roles'] as $role) {
            $out[] = $s->role($role);
        }
        foreach ($plan['groups'] as $group) {
            $out[] = $s->messages($group, "Group chat {$group->name}");
        }

        if (isset($topics['summary'])) {
            $out[] = $s->myTasks();
            $out[] = $s->tasksGiven();
            $out[] = $s->chats(false);
            $out[] = $s->workUpdates();
        }
        if (isset($topics['me'])) {
            $out[] = $s->account();
        }
        if (isset($topics['tasks']) && $own && $plan['tasks']->isEmpty() && $plan['projects']->isEmpty()) {
            $out[] = $s->myTasks();
        }
        if (isset($topics['given']) && $own) {
            $out[] = $s->tasksGiven() ?? 'Tasks you created for other people: none.';
        }
        if (isset($topics['calendar']) && $own) {
            $out[] = $s->calendar();
        }
        if (isset($topics['projects']) && $plan['projects']->isEmpty()) {
            $out[] = $s->projects();
        }
        if (isset($topics['team']) && ! $others) {
            $out[] = $s->team();
        }
        if (isset($topics['users']) && ! $others) {
            $out[] = $s->users();
        }
        if (isset($topics['departments']) && $plan['departments']->isEmpty()) {
            $out[] = $s->departments();
        }
        if (isset($topics['roles']) && $plan['roles']->isEmpty()) {
            $out[] = $s->roles();
        }
        if (isset($topics['recurring'])) {
            $out[] = $s->recurring();
        }
        if (isset($topics['chat']) && ((! $others && $plan['groups']->isEmpty()) || $plan['unread'])) {
            $out[] = $s->chats($plan['unread'] || ! isset($topics['summary']));
        }
        if (isset($topics['updates']) && $own) {
            $out[] = $s->workUpdates();
        }
        if (isset($topics['online']) && $own && ! isset($topics['team'])) {
            $out[] = $s->onlineTime();
        }
        if (isset($topics['companies'])) {
            $out[] = $s->companies();
        }

        return array_values(array_unique(array_filter($out)));
    }

    /** As many parts as fit the model's room, whole; the first one is cut short when it alone is too long */
    private function fit(array $sections): array
    {
        $kept = [];
        $used = 0;
        foreach ($sections as $section) {
            $length = mb_strlen($section) + 2;
            if ($used + $length <= self::MAX_CHARS) {
                $kept[] = $section;
                $used += $length;
            } elseif ($kept === []) {
                $lines = [];
                foreach (explode("\n", $section) as $line) {
                    if ($used + mb_strlen($line) + 1 > self::MAX_CHARS - 40) {
                        break;
                    }
                    $lines[] = $line;
                    $used += mb_strlen($line) + 1;
                }
                $lines[] = '- ... (more not shown)';
                $kept[] = implode("\n", $lines);
            }
        }

        return $kept;
    }
}
