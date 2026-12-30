<?php

namespace App\Services\AiAssistant;

/**
 * Tells whether a chat message asks the AI Assistant to make an image, or to change the image it made last in this
 * chat, and what it asks for. Rules only (no model), so the same message always gets the same answer.
 *  - create: "create an image of a sunset over a lake", "hi can you createa image of a cat", "draw a cat on a sofa",
 *    "i want a poster for our eid sale, wide"
 *  - ask: an image is wanted but not what it should show ("can you create an image now?", "can you generate images"):
 *    the reply asks what to draw (ASK_REPLY), and the next message is taken as the answer ($askedFor)
 *  - refine: "make it brighter", "add a city skyline behind her", "enhance this image" (after an image was made here)
 * Anything else returns null and goes on to the other answers.
 */
final class ImageRequest
{
    public const CREATE = 'create';

    public const REFINE = 'refine';

    public const ASK = 'ask';

    /** The reply when a picture is wanted but not what it should show; the next message is then taken as the subject */
    public const ASK_REPLY = 'Yes, I can make pictures, right here on this server. What should it show? For example: '
        .'"a red bicycle leaning on a stone wall in the morning sun" or "a watercolour of a tea garden at sunrise". '
        .'You can add a style (photo, watercolour, poster, logo, anime, sketch, 3D) or a shape (square, portrait, wide).';

    /** How ASK_REPLY starts, to know it in the chat history */
    private const ASK_MARK = 'Yes, I can make pictures';

    /** The reply when they say the picture was wrong but not what to change: asked, never drawn from the complaint */
    public const COMPLAINT_REPLY = 'Sorry, that picture is not what you wanted. Tell me what should be different and I\'ll draw it again, '
        .'for example "make the background black", "the letters thinner", "remove the people", "put it by the sea", '
        .'or describe the whole picture again from the start.';

    /** The reply when words alone are wanted but not which: the next message is then taken as the words */
    public const WORDS_REPLY = 'Tell me the words to set, in quotes, and how they should look. For example: typography poster "Believe" in gold on black, serif font.';

    private const WORDS_MARK = 'Tell me the words to set';

    /**
     * "you did not give me the proper output", "this is not what I wanted", "wrong picture", "you didn't understand"
     * (said of the last picture, with no change asked for)
     */
    private const COMPLAINT_PATTERN = '/\b(?:(?:not|isn\'?t|wasn\'?t|aren\'?t|didn\'?t|did\s+not|doesn\'?t|does\s+not|don\'?t|couldn\'?t|could\s+not|never)\b[^.!?]{0,40}\b(?:what\s+i\s+(?:want|wanted|asked|said|meant|told|need|needed|instructed)|proper|properly|right|correct|correctly|exact|exactly|expected|understand|understood|got|get|follow|followed|match|matching|good|same)\b|\bwrong\b|\b(?:bad|poor|terrible|useless|ugly|weird|strange|messy)\s+(?:output|result|image|picture|job|drawing|logo)\b|\bnot\s+(?:like|as)\s+i\s+(?:said|asked|told|wanted|described)\b)/iu';

    /** "what did you generate?", "what have you drawn": answered from the picture's own record */
    private const WHAT_MADE_PATTERN = '/^\s*(?:so\s+)?what\s+(?:did\s+|have\s+|has\s+)?(?:you|u)\s+(?:just\s+)?(?:make|made|draw|drawn|drew|generate[ds]?|create[ds]?|paint(?:ed)?|sketch(?:ed)?)\b|^\s*what\s+(?:is|\'s)\s+(?:this|that|it)(?:\s+(?:picture|image|drawing|one))?\s*\?*\s*$/iu';

    /** "no people", "without text", "remove the hat": what must not be in a new picture (Stable Diffusion can't read "no") */
    private const NEGATION_PATTERN = '/(?:^|[\s,;(])(?:no|without|not\s+any|remove|exclude|excluding|minus|avoid)\s+((?:the|a|an|any)\s+)?([\p{L}\d\'\-]+(?:\s+(?!and\b|with\b|in\b|on\b|at\b|but\b)[\p{L}\d\'\-]+){0,2})/iu';

    /** Words that may follow "no"/"without" and are not things in the picture: "no problem", "without changing it" */
    private const NOT_A_THING = '/^(?:problem|need|matter|worries|doubt|more|less|other|changes?|changing|change|thanks|way|one|idea|it|this|that|style|enhanc\w*|improv\w*|editing)\b/iu';

    /** The words that name an image, in the forms (and common misspellings) people write them */
    private const NOUN = '(?:images?|imgaes?|imges?|imag|iamges?|imgs?|pictures?|pictur|picutres?|pitures?|pics?|photos?|fotos?|photographs?|posters?|logos?|illustrations?|drawings?|paintings?|sketch(?:es)?|banners?|icons?|artworks?|graphics?|thumbnails?|renders?|wallpapers?|cartoons?|avatars?|flyers?|line\s?arts?|lineart|line\s+drawings?|colou?ring\s+pages?|typography)';

    /** Asking for something to be made: "create", "createa", "genarate", "give me", ... */
    private const VERB = '(?:creat(?:e[ads]?|ing)?|craete|make|mak|gen[ae]?rat(?:e[ds]?|ing)?|draw|paint|design|illustrate|render|produce|imagine|give\s+me|show\s+me|send\s+me|get\s+me)';

    /** Verbs that only ever mean a picture: "draw a cat" needs no "image" */
    private const DRAW_VERB = '(?:draw|paint|sketch|illustrate|doodle)';

    /** How a request starts: "please", "can you", "could u please", "are you able to", "i want (you to)", ... */
    private const POLITE = '(?:(?:can|could|would|will)\s+(?:you|u)\s+|(?:are\s+you|r\s+u)\s+able\s+to\s+|is\s+it\s+possible\s+(?:for\s+you\s+)?to\s+|do\s+you\s+|i\s+(?:want|need|would\s+like)\s+(?:you\s+to\s+)?|i\'?d\s+like\s+(?:you\s+to\s+)?|(?:please|pls|plz|kindly)\s+)*';

    /** Greetings and fillers before a request: "hi", "ok so", "now", "yes," */
    private const GREETING_PATTERN = '/^(?:(?:hi+|hello|hey|hlw|ok(?:ay)?|so|now|well|yes|yeah|yep|then|and|dear|bro|assistant)\b[\s,.!]*)+/iu';

    private const NOUN_PATTERN = '/\b'.self::NOUN.'\b/iu';

    /** Asks for a new image */
    private const CREATE_PATTERNS = [
        // "can you create an image of …", "createa image now", "give me a picture"
        '/^'.self::POLITE.self::VERB.'\b(?:\s+[\p{L}\d\'\-]+){0,4}?\s+'.self::NOUN.'\b/iu',
        // "an image of …", "i want a picture of …", "i want a white logo for …"
        '/^'.self::POLITE.'(?:an?\s+|the\s+|some\s+)?(?:[\p{L}\d\'\-]+\s+){0,2}?'.self::NOUN.'\s+(?:of|showing|about|for|with|that)\b/iu',
        // "i want an image", "i need a logo for my shop", "i need a simple logo"
        '/^(?:i\s+)?(?:want|need|would\s+like|wanna)\s+(?:to\s+(?:see|have|get)\s+)?(?:an?\s+|the\s+|some\s+)?(?:[\p{L}\d\'\-]+\s+){0,2}?'.self::NOUN.'\b/iu',
        // "draw a cat on a sofa", "can you paint me a sunset"
        '/^'.self::POLITE.self::DRAW_VERB.'\s+(?:me\s+|us\s+)?\p{L}/iu',
    ];

    /** Changes the image made last: "make it …", "change …", "add …", "more …", "too dark", "enhance this" */
    private const EDIT_PATTERN = '/^\s*(?:please\s+)?(?:(?:make|turn)\s+(?:it|this|that|the\s+(?:image|picture|photo))\b|(?:change|add|remove|replace|use|put|try|now|but|update|edit|modify|adjust|redo|redesign|recreate)\b|without\b|(?:more|less)\b|too\s+\w+|(?:brighter|darker|warmer|cooler|sharper|bigger|smaller|softer|simpler|blurrier)\b|(?:enhance|improve|fix|sharpen|retouch)\b|give\s+it\b)|\b(?:enhance|improve|retouch|sharpen)\s+(?:this|that|it|the\s+(?:image|picture|photo))\b/iu';

    /** Changes to the words on the picture, which start like no other change: "white on black", "serif font", "all caps", "gold" */
    private const LETTERING_EDIT_PATTERN = '/^\s*(?:please\s+)?(?:(?:in\s+)?(?:'.self::COLOUR.')(?:\s+(?:text|letters|lettering|font|name|logo))?\s+on\s+(?:a\s+|an\s+)?(?:'.self::COLOUR.')\b|(?:in\s+|with\s+|a\s+)?(?:serif|sans(?:[-\s]?serif)?|condensed|heavy|thin(?:ner)?|bold(?:er)?)\s+(?:font|letters|text|type)\b|(?:all\s+caps|upper\s*case|lower\s*case|capital\s+letters|in\s+capitals)\b|(?:invert|inverse|reverse|swap)\s+(?:it|the\s+)?(?:colou?rs?)?|(?:in\s+)?(?:'.self::COLOUR.')(?:\s+(?:text|letters|lettering|background|colou?r))?\s*(?:please)?[.!]*$|(?:the\s+)?(?:text|name|words?|letters|font|background)\s+(?:in|should\s+be|to|as)\b)/iu';

    private const COLOUR = 'black|white|red|maroon|burgundy|pink|orange|yellow|gold(?:en)?|green|olive|teal|blue|navy|purple|violet|brown|beige|cream|ivory|gr[ae]y|silver|charcoal';

    /** "make the Co gold", "turn the sky red": one thing in the picture given a colour */
    private const PART_COLOUR_PATTERN = '/^\s*(?:please\s+)?(?:make|turn|colou?r|paint)\s+(?:the\s+)?[\p{L}\d&\'\-]+(?:\s+[\p{L}\d&\'\-]+)?\s+(?:in\s+|to\s+|into\s+)?(?:'.self::COLOUR.')\s*(?:colou?r(?:ed)?)?\s*[.!]*\s*$/iu';

    /** "make a typographic image of …", "create a logo for …": a new picture asked for in so many words (not "make it a sketch", "a sketch of it") */
    private const NEW_PICTURE_PATTERN = '/^'.self::POLITE.self::VERB.'\s+(?:me\s+|us\s+)?(?:a|an|another|one|some)\s+(?:[\p{L}\d\'\-]+\s+){0,3}?'.self::NOUN.'\s+(?:of|for|showing|about|that|with|saying)\b(?!\s+(?:it|this|that|the\s+same)\b)/iu';

    /** Messages about the app's own pages: not an image, unless they name one */
    private const APP_PATTERN = '/\b(?:tasks?|to-?dos?|projects?|calendar|recurring|teams?|roles?|permissions?|chat|messages?|overview|deadlines?|due|subtasks?|departments?|work updates?|password|account|profile|my name)\b/iu';

    private const NEW_PATTERN = '/\b(?:new|another|different|other|fresh|again)\b/iu';

    /** Asked to keep the prompt as written: no improvement */
    private const AS_WRITTEN_PATTERN = '/\b(?:exactly as|as written|word for word|as is|don\'?t (?:change|enhance|improve)|do not (?:change|enhance|improve)|no (?:enhancing|improving))\b/iu';

    /** What comes before the subject: "please create a …", "can you make an image of …", "i want a picture of …" */
    private const LEAD_PATTERN = '/^'.self::POLITE.'(?:'.self::VERB.'\s+)?(?:(?:me|us)\s+)?(?:(?:a|an|the|some|one|new|another|nice|good)\s+)*(?:'.self::NOUN.'\b[\s,:]*)?(?:(?:of|showing|about|for|with|on|that\s+shows?)\s+)?/iu';

    /** Words that say nothing about what to draw: "now", "for me", "answer me yes or no" */
    private const FILLER_PATTERN = '/\b(?:now|right|please|pls|plz|for|me|us|yes|no|or|ans|answer|tell|just|ok|okay|quickly|fast|today|again|here|this|that|it|one|some|something|anything|any|can|you|u|i|want|need|nice|good|cool|beautiful|a|an|the|according|per|based|following|prompts?|promts?|description|described|said|mentioned|above|earlier|previous|before|my|your|to|as|of|on|in|by|from)\b/iu';

    /** Points at an earlier prompt instead of saying what to draw: "according to the prompt", "as per my description" */
    private const REFERENCE_PATTERN = '/\b(?:according\s+to|as\s+per|based\s+on|following)\s+(?:the\s+|my\s+|this\s+|that\s+|your\s+|above\s+)?(?:prompts?|promts?|description|request|instructions?)\b(?:\s+now)?|\b(?:as|if|when)\s+i\s+(?:instruct|tell|gui?e?d|guidance)\w*\s+(?:you|u)\b|\b(?:follow|use)\s+(?:my|the)\s+(?:instructions?|gui?e?d\w*|directions?)\b/iu';

    /**
     * Points back at what they said earlier in the chat instead of saying what to draw: "according to the previous
     * prompt", "by my description above", "as I told you", "the same prompt"
     */
    private const BACK_PATTERN = '/\b(?:(?:according\s+to|as\s+per|based\s+on|following|using|use|by)\s+(?:the\s+|my\s+|this\s+|that\s+|your\s+)(?:(?:previous|earlier|last|above|first|same|old|prior)\s+)?(?:prompts?|promts?|descriptions?|messages?|requests?|instructions?)|(?:previous|earlier|above|last)\s+(?:prompts?|promts?|descriptions?|messages?|requests?|instructions?)|(?:as|what|like)\s+i\s+(?:already\s+)?(?:instruct|tell|told|gui?e?d|wrote|said|described|gave|asked|mentioned)\w*|i\s+(?:already\s+)?(?:gave|told|wrote|said|described|mentioned|sent)\s+(?:you|u)|(?:the\s+)?same\s+(?:prompt|description|request))\b/iu';

    /** Asks for the picture to be made again: "again", "one more", "another one", "try again", "regenerate" */
    private const AGAIN_PATTERN = '/^\s*(?:please\s+)?(?:(?:can|could|would)\s+you\s+)?(?:(?:try|do|make|draw|create|generate|give\s+me)\s+(?:it\s+|that\s+|this\s+|one\s+)?(?:once\s+)?again|(?:another|one\s+more|a\s+new\s+one|a\s+different\s+one|regenerate|redo|retry|again)\b|(?:the\s+)?same\s+(?:again|prompt|picture|image|one)\b)/iu';

    /** Not an answer to "what should it show?" */
    private const DECLINE_PATTERN = '/^\s*(?:no|nope|nothing|never\s*mind|cancel|stop|not\s+now|later|leave\s+it|forget\s+it)\b/iu';

    private const QUESTION_PATTERN = '/\?\s*$|^\s*(?:what|how|why|when|where|who|which|is|are|do|does|did|should)\b/iu';

    /** "enhance this image" on its own: the default improvement */
    private const ENHANCE_ONLY_PATTERN = '/^\s*(?:please\s+)?(?:enhance|improve|retouch|sharpen|fix)\b[\w\s\']{0,60}$/iu';

    private const ENHANCE_INSTRUCTION = 'enhance: sharper detail, better lighting and composition, same subject and style';

    /** Style presets (StyleVocabulary keys), most specific first */
    private const STYLES = [
        // Before the others: "logo for Arbella Fashion" is a logo, not a fashion photo
        'logo' => '/\blogos?\b|\bicons?\b|\bwordmarks?\b|\bmonograms?\b/iu',
        // Words set in a picture (Lettering), and pictures made of lines alone
        'typography' => '/\btypograph\w*|\blettering\b|\bcalligraphy\b|\bquote (?:poster|card|art)\b/iu',
        'lineart' => '/\bline\s?-?arts?\b|\blinear\b|\blinework\b|\bline drawings?\b|\boutline (?:drawing|art|image)\b|\bcolou?ring (?:page|book)\b|\bcontour (?:drawing|lines?)\b/iu',
        'product' => '/\bproduct (?:shots?|photos?|photographs?)\b/iu',
        'fashion' => '/\bfashion\b|\beditorial\b/iu',
        'poster' => '/\bposters?\b|\bflyers?\b/iu',
        'watercolour' => '/\bwater\s?colou?rs?\b/iu',
        'anime' => '/\banime\b|\bmanga\b/iu',
        'sketch' => '/\bsketch(?:es|ed)?\b|\bpencil\b/iu',
        'cinematic' => '/\bcinematic\b|\bfilm still\b|\bmovie still\b/iu',
        '3d' => '/\b3d\b|\b3-d\b/iu',
        'oil' => '/\boil[- ]?(?:painting|paint|on canvas)\b/iu',
        'pixel' => '/\bpixel[- ]?art\b|\b(?:8|16)[- ]?bit\b/iu',
        'vector' => '/\bvector\b|\bflat (?:design|illustration)\b/iu',
        'comic' => '/\bcomic(?: book)?\b|\bgraphic novel\b/iu',
        'illustration' => '/\billustrat(?:ion|ed|e)\b|\bcartoons?\b/iu',
        'photo' => '/\bphotos?\b|\bphotographs?\b|\bphotorealistic\b|\brealistic\b/iu',
    ];

    /** Sizes (StyleVocabulary keys) */
    private const ASPECTS = [
        '9:16' => '/\b(?:story|stories|vertical|reels?|tall|phone wallpaper)\b/iu',
        '4:5' => '/\bportrait\b/iu',
        '16:9' => '/\b(?:wide|widescreen|banners?|cover|header)\b/iu',
        '3:2' => '/\blandscape\b/iu',
        '1:1' => '/\bsquare\b/iu',
    ];

    /**
     * { mode, text, style, aspect, enhance } or null when the message is not about an image. text: the idea (create),
     * the change (refine) or '' (ask). $hasImage: an image was made in this chat (its id came with the message).
     * $askedFor: the message that ASK_REPLY answered, when that was the last reply (so this message says what to draw).
     *
     * @return array{mode: string, text: string, style: ?string, aspect: ?string, enhance: bool, message?: string}|null
     */
    public static function parse(string $message, bool $hasImage, ?string $askedFor = null): ?array
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $message));
        if ($text === '') {
            return null;
        }
        $core = trim((string) preg_replace(self::GREETING_PATTERN, '', $text));
        $core = $core !== '' ? $core : $text;

        $names = preg_match(self::NOUN_PATTERN, $text) === 1;
        $create = self::matchesAny(self::CREATE_PATTERNS, $core);
        $edit = preg_match(self::EDIT_PATTERN, $text) === 1 || preg_match(self::EDIT_PATTERN, $core) === 1
            || ($hasImage && preg_match(self::LETTERING_EDIT_PATTERN, $core) === 1)
            // "make the Co not filled", "outline the Co", "make the Co gold", said of the picture in this chat
            || ($hasImage && ! $create && (LetteringParts::asked($core) || preg_match(self::PART_COLOUR_PATTERN, $core) === 1));
        $new = preg_match(self::NEW_PATTERN, $text) === 1;
        // "create it according to my previous prompt": a request to make a picture, whose subject is said earlier
        $back = preg_match(self::BACK_PATTERN, $text) === 1;
        $create = $create || ($back && preg_match('/^'.self::POLITE.self::VERB.'\b/iu', $core) === 1)
            || ($back && ! $hasImage && preg_match('/^'.self::POLITE.'(?:use|follow|apply|try)\b/iu', $core) === 1);

        if (! $names && ! ($create && $back) && preg_match(self::APP_PATTERN, $text) === 1) {
            return null;
        }
        // With an image in this chat, a change to it is a refine ("a new poster" still makes a new one)
        if ($edit && $hasImage && ! ($create && ($new || $back))) {
            return self::refine($text);
        }
        if ($create) {
            return self::create($core, $text, $askedFor);
        }
        // The answer to "what should it show?"
        if ($askedFor !== null && preg_match(self::DECLINE_PATTERN, $text) !== 1 && preg_match(self::QUESTION_PATTERN, $text) !== 1) {
            return self::create($core, $text, $askedFor);
        }
        // A change with no image made yet: answered with "create one first"
        if ($edit && $names) {
            return self::refine($text);
        }
        // "can you follow my guidance to create an image": a picture is wanted, the subject comes next
        if ($names && preg_match(self::REFERENCE_PATTERN, $core) === 1) {
            return self::create($core, $text, $askedFor);
        }

        return null;
    }

    /** They say the last picture was wrong ("you did not give me the proper output") and not what to change */
    public static function complains(string $message): bool
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $message));
        if (preg_match(self::COMPLAINT_PATTERN, $text) !== 1) {
            return false;
        }
        // "wrong colour, make it blue": a change is asked for too, so it is a change, not only a complaint
        $rest = (string) preg_replace(self::COMPLAINT_PATTERN, ' ', $text);

        return preg_match('/\b(?:make|change|add|remove|put|use|turn|replace|should\s+be|instead|i\s+(?:want|need)\s+(?:a|an|the|it)\b)/iu', $rest) !== 1;
    }

    /**
     * [the text without what it says to leave out, what to leave out]: "a beach at sunset, no people" → ["a beach at
     * sunset", "people"]. Stable Diffusion reads "no people" as "people", so these go to what it avoids instead.
     *
     * @return array{0: string, 1: string}
     */
    public static function negations(string $text): array
    {
        $avoid = [];
        $clean = (string) preg_replace_callback(self::NEGATION_PATTERN, function (array $m) use (&$avoid) {
            $thing = trim($m[2]);
            if ($thing === '' || preg_match(self::NOT_A_THING, $thing) === 1) {
                return $m[0];
            }
            $avoid[] = mb_strtolower($thing);

            return str_starts_with($m[0], ',') || str_starts_with($m[0], ';') ? ',' : ' ';
        }, $text);

        $clean = trim((string) preg_replace(['/\s*,(?:\s*,)+/u', '/\s+/u', '/\s+([,.;])/u'], [',', ' ', '$1'], $clean), " \t,;.");

        return [$clean !== '' ? $clean : $text, implode(', ', array_unique($avoid))];
    }

    /**
     * A new picture asked for in so many words ("make a typographic image of 1971Co", "create a logo for Arbella"),
     * even when one is already in the chat
     */
    public static function asksForNew(string $message): bool
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $message));
        $core = trim((string) preg_replace(self::GREETING_PATTERN, '', $text));

        return preg_match(self::NEW_PICTURE_PATTERN, $core !== '' ? $core : $text) === 1;
    }

    /** "what did you generate?": a question about the picture just made */
    public static function asksWhatWasMade(string $message): bool
    {
        return preg_match(self::WHAT_MADE_PATTERN, $message) === 1;
    }

    /** The shape a text asks for (a StyleVocabulary aspect key), or null */
    public static function aspectIn(string $text): ?string
    {
        return self::first(self::ASPECTS, $text);
    }

    /** The text names a picture, a way of drawing or a style ("photo", "draw", "watercolour") */
    public static function mentionsPicture(string $text): bool
    {
        return preg_match(self::NOUN_PATTERN, $text) === 1
            || preg_match('/\b'.self::DRAW_VERB.'\b/iu', $text) === 1
            || self::styleIn($text) !== null;
    }

    /** The message is WORDS_REPLY (to find it among the earlier turns) */
    public static function isWordsReply(string $reply): bool
    {
        return str_starts_with(trim($reply), self::WORDS_MARK);
    }

    /** They asked to keep their words as written ("exactly as written", "don't change it") */
    public static function asWritten(string $text): bool
    {
        return preg_match(self::AS_WRITTEN_PATTERN, $text) === 1;
    }

    /** The style a text asks for (a StyleVocabulary key), or null: "make it a sketch" → sketch */
    public static function styleIn(string $text): ?string
    {
        return self::first(self::STYLES, $text);
    }

    /** The message points back at an earlier prompt ("according to the previous prompt") */
    public static function pointsBack(string $message): bool
    {
        return preg_match(self::BACK_PATTERN, $message) === 1;
    }

    /** The message asks for the picture again ("again", "one more", "regenerate") */
    public static function wantsAnother(string $message): bool
    {
        return preg_match(self::AGAIN_PATTERN, trim($message)) === 1;
    }

    /**
     * The prompt they wrote earlier in this chat for a picture: their latest message that describes something (not a
     * question about the app, a change, or another pointer back). $latestOnly: only their last message counts.
     *
     * @param  list<array{role: string, content: string}>  $history  earlier turns, oldest first
     */
    public static function earlierPrompt(array $history, bool $latestOnly = false): ?string
    {
        foreach (array_reverse($history) as $turn) {
            if (($turn['role'] ?? '') !== 'user') {
                continue;
            }
            $text = trim((string) preg_replace('/\s+/u', ' ', (string) ($turn['content'] ?? '')));
            if (self::describes($text)) {
                return $text;
            }
            if ($latestOnly) {
                return null;
            }
        }

        return null;
    }

    private static function describes(string $text): bool
    {
        if ($text === '' || preg_match(self::BACK_PATTERN, $text) === 1 || preg_match(self::DECLINE_PATTERN, $text) === 1 || self::wantsAnother($text)) {
            return false;
        }
        $parsed = self::parse($text, false);
        if ($parsed !== null) {
            return $parsed['mode'] === self::CREATE;
        }
        // Plain words that are neither a question nor about the app's pages: "A red dress on a mannequin, soft light"
        return preg_match_all('/\p{L}+/u', $text) >= 5
            && preg_match(self::QUESTION_PATTERN, $text) !== 1
            && preg_match(self::APP_PATTERN, $text) !== 1;
    }

    /**
     * A request to make the picture described in an earlier message, with the style and shape this message adds (if it
     * says any). Null when that earlier message says nothing to draw.
     *
     * @return array{mode: string, text: string, style: ?string, aspect: ?string, enhance: bool, message?: string}|null
     */
    public static function fromEarlier(string $message, string $earlier): ?array
    {
        $core = trim((string) preg_replace(self::GREETING_PATTERN, '', $earlier));
        $base = self::create($core !== '' ? $core : $earlier, $earlier, null);
        if ($base['mode'] !== self::CREATE) {
            return null;
        }

        return [
            ...$base,
            'style' => self::first(self::STYLES, $message) ?? $base['style'],
            'aspect' => self::first(self::ASPECTS, $message) ?? $base['aspect'],
            'enhance' => $base['enhance'] && preg_match(self::AS_WRITTEN_PATTERN, $message) !== 1,
            // Words to set in the picture are read from both: the earlier prompt says them, this message may change them
            'message' => trim($earlier.'. '.$message, ' .'),
        ];
    }

    /** The message is ASK_REPLY (to find it among the earlier turns) */
    public static function isAskReply(string $reply): bool
    {
        return str_starts_with(trim($reply), self::ASK_MARK);
    }

    private static function create(string $core, string $text, ?string $askedFor): array
    {
        $idea = trim((string) preg_replace(self::LEAD_PATTERN, '', $core, 1), " \t.!?,:;");
        $idea = trim((string) preg_replace(self::REFERENCE_PATTERN, '', $idea), " \t.!?,:;");
        $idea = trim((string) preg_replace(self::BACK_PATTERN, '', $idea), " \t.!?,:;");
        $earlier = $askedFor ?? '';

        return [
            'mode' => self::hasSubject($idea) ? self::CREATE : self::ASK,
            'text' => self::hasSubject($idea) ? $idea : '',
            'style' => self::first(self::STYLES, $text) ?? self::first(self::STYLES, $earlier) ?? 'auto',
            'aspect' => self::first(self::ASPECTS, $text) ?? self::first(self::ASPECTS, $earlier) ?? '1:1',
            'enhance' => preg_match(self::AS_WRITTEN_PATTERN, $text) !== 1,
            // The whole message: words to set in the picture are read from it ("a banner with the text …")
            'message' => $text,
        ];
    }

    /** Something to draw is left once the filler is gone ("now", "for me", "ans me yes or no" leave nothing) */
    private static function hasSubject(string $idea): bool
    {
        $rest = (string) preg_replace([self::FILLER_PATTERN, self::NOUN_PATTERN], ' ', mb_strtolower($idea));

        return preg_match('/\p{L}{2,}/u', $rest) === 1;
    }

    private static function refine(string $text): array
    {
        $instruction = preg_match(self::ENHANCE_ONLY_PATTERN, $text) === 1 ? self::ENHANCE_INSTRUCTION : $text;

        return ['mode' => self::REFINE, 'text' => $instruction, 'style' => null, 'aspect' => null, 'enhance' => true];
    }

    private static function matchesAny(array $patterns, string $text): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /** The first key whose pattern the text matches */
    private static function first(array $patterns, string $text): ?string
    {
        foreach ($patterns as $key => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return (string) $key;
            }
        }

        return null;
    }
}
