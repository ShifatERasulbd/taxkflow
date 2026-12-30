<?php

namespace App\Services\AiAssistant;

use App\Models\AiImage;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Makes a picture asked for in the AI Assistant chat.
 *  - A new picture is drawn from the prompt on this server by the local image engine (ImageGenerator::submit). That
 *    takes minutes on a CPU, so it is kept at once as PENDING and the chat asks how far it got (check()), which keeps
 *    the picture when it is done. When the engine is not running, an openly licensed picture is found on the web
 *    instead (if that is switched on), with its creator, licence and source.
 *  - A change to the last picture in the chat: light, colour, sharpness and softness are changed here at once
 *    (ImageEditor); anything else ("add a city skyline", "make it realistic", "remove the hat") is drawn again with
 *    the change, from the same seed, so it keeps as much of the picture as it can.
 *  - Words in a picture (a logo's name, a poster's headline) are set by the app, not drawn: the engine can't write
 *    letters (Lettering). A typographic logo is made at once with no engine; on a drawn picture the words are set
 *    once it is drawn (finish()), from the plan kept in the record's `lettering`.
 */
final class AssistantImageMaker
{
    /** A picture still not drawn after this long is given up on */
    private const GIVE_UP_MINUTES = 20;

    private const MAX_IDEA = 500;

    /** Added to the idea when no style was asked for: Stable Diffusion draws short prompts poorly without them */
    private const QUALITY = 'highly detailed, sharp focus, beautiful lighting, high quality';

    /** Search words added for a style, since the web search has no style setting */
    private const STYLE_WORDS = [
        'watercolour' => 'watercolor painting',
        'anime' => 'anime',
        'sketch' => 'pencil sketch',
        '3d' => '3d render',
        'illustration' => 'illustration',
        'logo' => 'logo',
        'poster' => 'poster design',
        'product' => 'product photo',
        'fashion' => 'fashion photo',
        'cinematic' => 'film still',
        'photo' => 'photo',
    ];

    private const ENGINE_DOWN = 'The image engine on this server is not running right now, so I can\'t draw pictures. Ask your administrator to start it (tools/start-engines.bat), then ask me again.';

    /** "add a hanger symbol", "with a leaf icon above it": a symbol for a typographic logo */
    private const ADD_SYMBOL = '/^(?:please\s+)?(?:add|put|include|use|with|give\s+it)\s+(?:a|an|the|some)?\s*(.+?)(?:\s+(?:symbol|icon|logo|mark|emblem|graphic|image|picture|drawing))?(?:\s+(?:above|over|on\s+top\s+of|next\s+to|beside|with)\s+(?:it|the\s+name|the\s+text|the\s+words))?[\s.!]*$/iu';

    /** A colour asked for in the idea: the style preset's own colour words then go ("solid colours", "vibrant colours") */
    private const COLOUR_WORDS = '/\b(?:black|white|red|blue|green|yellow|orange|purple|pink|gold(?:en)?|silver|gr[ae]y|brown|beige|navy|teal|maroon|cream|pastel|monochrome|neon|colou?r(?:s|ful|ed)?)\b/iu';

    public function __construct(
        private readonly ImageGenerator $images,
        private readonly ImageResearch $research,
    ) {
    }

    /**
     * @param  array{mode: string, text: string, style: ?string, aspect: ?string, enhance: bool}  $request  from ImageRequest::parse
     * @return array{image: ?AiImage, message: string}
     */
    public function make(User $user, array $request, ?AiImage $from = null): array
    {
        return $request['mode'] === ImageRequest::REFINE
            ? $this->refine($user, $from, $request['text'], (string) ($request['picture'] ?? ''))
            : $this->create($user, $request);
    }

    /**
     * A picture as it is now: asks the engine how far a pending one got, and keeps it once it is drawn.
     * → { image, progress: { status, step, steps, position } | null, message: the reply to show once done, or null }
     */
    public function check(AiImage $image): array
    {
        if ($image->status !== AiImage::PENDING) {
            return $this->state($image);
        }
        if ($image->job_id === null || $image->created_at === null || $image->created_at->lt(now()->subMinutes(self::GIVE_UP_MINUTES))) {
            return $this->state($this->failed($image, 'This picture took too long to draw, so it was given up. Please ask again.'));
        }

        $job = $this->images->job($image->job_id);

        return match ($job['status']) {
            'done' => $this->state($this->finish($image)),
            'failed' => $this->state($this->failed($image, $job['error'] ?? 'The image engine could not draw this picture. Please try again.')),
            'lost' => $this->state($this->failed($image, 'The image engine was restarted before this picture was finished. Please ask again.')),
            default => $this->state($image, $job),
        };
    }

    private function create(User $user, array $request): array
    {
        $style = $request['style'] ?? 'auto';
        $aspect = $request['aspect'] ?? '1:1';
        $size = StyleVocabulary::aspect($aspect);
        $seed = random_int(1, 2147483646);
        $idea = mb_substr(trim($request['text']), 0, self::MAX_IDEA);
        $fields = ['idea' => $idea, 'style' => $style, 'aspect' => $aspect, 'seed' => $seed, 'refined_from_id' => null, 'instruction' => null];

        // Words in the picture (a brand name, a headline) are set by the app: the engine can't write letters. A
        // typographic logo or a banner of words alone needs no engine at all.
        $plan = Lettering::plan($idea, $style, $request['message'] ?? null);
        if ($plan !== null && $plan['layout'] === Lettering::WORDMARK) {
            // "a pencil sketch of 1971CO": a name is all there is to show, and the engine can't draw letters
            $note = in_array($style, StyleVocabulary::MEDIUM_STYLES, true)
                ? '"'.$plan['text'].'" is a name, and the image engine can\'t draw letters, so I set it as lettering. For a '
                    .mb_strtolower(StyleVocabulary::style($style)['label']).', tell me what it should show, for example "a '
                    .mb_strtolower(StyleVocabulary::style($style)['label']).' of a denim jacket with '.$plan['text'].' written under it".'
                : null;

            // "… in the Didot font", "like the Supreme logo": the closest look it has, from what the web says of them
            $styled = $note === null ? $this->research->lettering($plan, (string) ($request['message'] ?? $idea), referencesOnly: true) : null;
            if ($styled !== null && $styled['changed']) {
                $plan = $styled['plan'];
                $note = 'Here is a '.lcfirst(Lettering::describe($plan)).'. I looked up '.self::sources($styled['notes']).' and used the closest font and colours I have. '.self::tip($plan);
            }

            return $this->lettered($user, $plan, $fields, $note);
        }

        if ($style === 'typography' && $plan === null) {
            return $this->none(ImageRequest::WORDS_REPLY);
        }

        // "no people", "without text": Stable Diffusion would read them as "people", "text", so they go to what it avoids
        [$scene, $leaveOut] = ImageRequest::negations($plan !== null ? Lettering::drawing($plan) : $idea);
        $leaveOut = implode(', ', array_filter(array_unique([$leaveOut, ImageRequest::negations((string) ($request['message'] ?? ''))[1]])));
        // Things the engine has not learned ("jamdani", "nakshi kantha"): looked up on the web and described by how
        // they look. Not when the prompt is to be kept as written.
        $found = $request['enhance'] ? $this->research->enrich($scene, self::wordsOf($plan)) : ['scene' => $scene, 'notes' => []];
        $prompt = $this->prompt($found['scene'], $style, $request['enhance']);

        try {
            $job = $this->images->submit($prompt, $size['width'], $size['height'], $seed, trim(self::avoid($plan).', '.$leaveOut, ', '), StyleVocabulary::engineMode($style));
        } catch (ImageGenerationException $e) {
            return $this->none($e->getMessage());
        }

        if ($job === null) {
            // The engine is not running: a logo's name can still be set on its own
            if ($plan !== null && $plan['layout'] === Lettering::LOGO) {
                return $this->lettered($user, [...$plan, 'layout' => Lettering::WORDMARK], $fields,
                    'The image engine on this server is not running, so I couldn\'t draw a symbol. Here is "'.$plan['text'].'" as a typographic logo for now. Ask again for the symbol once the engine is back.');
            }

            return $this->fromWeb($user, $idea, $style, $aspect, $size, $seed, $plan);
        }

        $image = $this->pending($user, $job, [
            ...$fields,
            'prompt' => $prompt,
            'enhancer' => $request['enhance'] ? 'rules' : 'none',
            'lettering' => $plan,
        ]);

        return ['image' => $image, 'message' => $this->drawing($this->start($idea, $style, $plan), $job).self::lookedUp($found['notes'])];
    }

    /** The words set on a picture, which are never looked up as things to draw */
    private static function wordsOf(?array $plan): array
    {
        return $plan === null ? [] : (preg_split('/[^\p{L}\d]+/u', (string) ($plan['text'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /**
     * ' The image engine doesn't know "jamdani", so I looked it up on Wikipedia and told it what it looks like: …': what
     * the web added to the picture, and where from ('' when nothing was looked up)
     */
    private static function lookedUp(array $notes): string
    {
        if ($notes === []) {
            return '';
        }
        $terms = array_map(fn (array $note) => '"'.$note['term'].'"', $notes);
        $one = count($notes) === 1;
        $looks = array_map(fn (array $note) => ($one ? '' : $note['term'].': ').'"'.$note['look'].'" ('.$note['url'].')', $notes);

        return ' The image engine doesn\'t know '.implode(' or ', $terms).', so I looked '.($one ? 'it' : 'them').' up on Wikipedia and told it what '
            .($one ? 'it looks' : 'they look').' like: '.implode('; ', $looks).'.';
    }

    /** Lettering in the closest look found on the web (ImageResearch::lettering), or why it stays as it is */
    private function researched(User $user, array $plan, array $styled, array $fields): array
    {
        if ($styled['changed']) {
            return $this->lettered($user, $styled['plan'], $fields, 'Here is the changed version: '.lcfirst(Lettering::describe($styled['plan']))
                .'. I looked up '.self::sources($styled['notes']).' and used the closest font and colours I have.');
        }

        return $this->none('I looked up '.self::sources($styled['notes']).'. The closest font and colours I have are the ones "'.$plan['text']
            .'" already has ('.Lettering::fontLabel((string) $plan['font']).'), so I left it as it is. '.self::tip($plan));
    }

    /** '"Didot" on Wikipedia (https://…)': what was looked up for lettering */
    private static function sources(array $notes): string
    {
        return implode(' and ', array_map(fn (array $note) => '"'.$note['term'].'" on Wikipedia ('.$note['url'].')', $notes));
    }

    /** "I'm drawing …": what the engine will draw, and the words the app will set on it */
    private function start(string $idea, string $style, ?array $plan): string
    {
        if ($plan === null) {
            $tip = $style === 'logo' ? ' (to have a name on it, write the name in quotes, like a logo for "Arbella")' : '';

            $verb = match ($style) {
                'sketch' => "I'm sketching",
                'lineart' => "I'm drawing line art of",
                default => "I'm drawing",
            };

            return "{$verb} \"{$idea}\" for you on this server{$tip}";
        }
        $font = Lettering::fontLabel($plan['font']);

        return $plan['layout'] === Lettering::LOGO
            ? "I'm drawing a symbol for \"{$plan['idea']}\" on this server, and I'll set \"{$plan['text']}\" under it in {$font} (the image engine can't write letters)"
            : "I'm drawing \"{$plan['idea']}\" on this server, and I'll write \"{$plan['text']}\" on it in {$font} (the image engine can't write letters)";
    }

    /** Words alone (a typographic logo, a banner of words): set here at once, no engine needed */
    private function lettered(User $user, array $plan, array $fields, ?string $message = null): array
    {
        $size = StyleVocabulary::aspect($fields['aspect']);
        $made = Lettering::wordmark($plan, $size['width'], $size['height']);
        if ($made === null) {
            return $this->none('I couldn\'t set the words: no font was found on this server (resources/fonts).');
        }

        $image = $this->keep($user, [...$made, 'model' => Lettering::ENGINE, 'engine' => Lettering::ENGINE], [
            ...$fields,
            'prompt' => Lettering::describe($plan),
            'enhancer' => 'none',
            'lettering' => $plan,
        ]);
        if ($image === null) {
            return $this->none('The picture was made but could not be saved on the server. Please try again.');
        }

        return ['image' => $image, 'message' => $message ?? 'Here is a '.lcfirst(Lettering::describe($plan)).'. '.self::tip($plan)];
    }

    /** What can be asked of lettering alone, with examples from its own words ("make the Co not filled") */
    private static function tip(array $plan): string
    {
        $part = LetteringParts::example((string) ($plan['text'] ?? ''));
        $looks = $part !== ''
            ? '"make the '.$part.' not filled" (outlined letters), "make the '.$part.' red", '
            : '"outlined letters", ';

        return 'You can change it with words like "white on black", "use a serif font", "make it gold", '.$looks.'"all caps", "change the name to …", or "add a hanger symbol".';
    }

    /** What the engine must leave out: words, when the app sets them; and busy backgrounds behind a logo's symbol */
    private static function avoid(?array $plan): string
    {
        if ($plan === null) {
            return '';
        }

        return Lettering::NO_TEXT.($plan['layout'] === Lettering::LOGO ? ', textured background, pattern, photo' : '');
    }

    /** The engine is not running: an openly licensed picture from the web, when that is switched on */
    private function fromWeb(User $user, string $idea, string $style, string $aspect, array $size, int $seed, ?array $plan = null): array
    {
        if (! $this->images->searchEnabled()) {
            return $this->none(self::ENGINE_DOWN);
        }

        try {
            $made = $this->images->find(trim(($plan['idea'] ?? $idea).' '.(self::STYLE_WORDS[$style] ?? '')), $size['width'], $size['height'], $seed);
        } catch (ImageGenerationException $e) {
            return $this->none('The image engine on this server is not running, and no picture could be found on the web either: '.$e->getMessage());
        }

        // The words asked for, over the picture found
        if ($plan !== null && ($lettered = Lettering::apply($made['bytes'], $plan, $size['width'], $size['height'])) !== null) {
            $made = [...$made, ...$lettered];
        }

        $image = $this->keep($user, $made, [
            'idea' => $idea,
            'prompt' => $made['query'],
            'enhancer' => 'none',
            'style' => $style,
            'aspect' => $aspect,
            'seed' => $seed,
            'refined_from_id' => null,
            'instruction' => null,
            'lettering' => $plan,
        ]);
        if ($image === null) {
            return $this->none('The picture was found but could not be saved on the server. Please try again.');
        }

        return [
            'image' => $image,
            'message' => "The image engine on this server is not running, so I couldn't draw this. Here is an openly licensed picture I found for \"{$made['query']}\" instead. {$made['attribution']}",
        ];
    }

    /**
     * @param  string  $picture  the whole picture with the change made, as the local model wrote it ("a sunset over
     *                           the sea" for "put it in the sea"); '' when it didn't, and the change is added to the prompt
     */
    private function refine(User $user, ?AiImage $from, string $instruction, string $picture = ''): array
    {
        if ($from === null) {
            return $this->none('There is no picture in this chat to change yet. Ask me for one first, for example "create an image of a sunset over a calm lake".');
        }
        if ($from->status === AiImage::PENDING) {
            return $this->none('I\'m still drawing that picture. Ask for the change once it shows up.');
        }
        if ($from->status === AiImage::FAILED) {
            return $this->none('That picture could not be made, so there is nothing to change. Ask me for a new one.');
        }

        $plan = is_array($from->lettering) ? $from->lettering : null;
        $fields = [
            'idea' => $from->idea,
            'style' => $from->style ?? 'auto',
            'aspect' => $from->aspect ?? '1:1',
            'seed' => (int) $from->seed,
            'refined_from_id' => $from->id,
            'instruction' => mb_substr(trim($instruction), 0, 300),
        ];

        // Words alone (a typographic logo): their text, font and colours are changed here, at once
        if ($plan !== null && $plan['layout'] === Lettering::WORDMARK) {
            if (($revised = Lettering::revise($plan, $instruction)) !== null) {
                return $this->lettered($user, $revised, $fields, 'Here is the changed version: '.lcfirst(Lettering::describe($revised)).'.');
            }
            // "use Didot", "like the Supreme logo": a name to look up, not a symbol to draw ("use a leaf icon")
            if (ImageResearch::references($instruction) !== [] && ($styled = $this->research->lettering($plan, $instruction, referencesOnly: true)) !== null) {
                return $this->researched($user, $plan, $styled, $fields);
            }
            // "add a hanger symbol": the engine draws one, and the name is set under it
            if (preg_match(self::ADD_SYMBOL, trim($instruction), $match) === 1) {
                return $this->withSymbol($user, [...$plan, 'layout' => Lettering::LOGO, 'logo' => true, 'idea' => trim($match[1]), 'symbol' => trim($match[1])], $fields);
            }
            // "make a typographic image of Arbella" asks for a new picture in so many words, though it was read as a
            // change: it is made as asked
            $asNew = ImageRequest::asksForNew($instruction) ? ImageRequest::parse($instruction, false) : null;
            if ($asNew !== null && $asNew['mode'] === ImageRequest::CREATE) {
                return $this->create($user, $asNew);
            }
        }

        // Light, colour, sharpness: changed here, at once
        $change = ImageEditor::parse($instruction);
        if ($change['ops'] !== [] && ! $change['unsupported']) {
            return $this->edit($user, $from, $instruction, $change['ops'], '');
        }

        if ($plan !== null && $plan['layout'] === Lettering::WORDMARK) {
            // Names it doesn't know ("use Didot", "like the Supreme logo"): looked up on the web, and the closest font
            // and colours it has are used
            if (($styled = $this->research->lettering($plan, $instruction)) !== null) {
                return $this->researched($user, $plan, $styled, $fields);
            }

            // Lettering alone has no drawing to draw again: say so plainly, with what can be asked
            return $this->none('I\'m not sure what to change in "'.$plan['text'].'" from "'.mb_strimwidth(trim($instruction), 0, 80, '…').'". '.self::tip($plan));
        }

        // "make it a sketch", "turn it into line art": the subject drawn again in that style
        $newStyle = $plan === null ? ImageRequest::styleIn($instruction) : null;
        if ($newStyle !== null && in_array($newStyle, StyleVocabulary::MEDIUM_STYLES, true) && $newStyle !== ($from->style ?? 'auto')) {
            return $this->restyle($user, $from, $newStyle, $instruction);
        }

        // The words on a drawn picture ("make the text red", "change the name to …"): the same picture (same prompt
        // and seed) is drawn again and the new words are set on it
        $redrawn = null;
        $notes = [];
        if ($plan !== null && Lettering::aboutWords($instruction, (string) $plan['text']) && ($revised = Lettering::revise($plan, $instruction)) !== null) {
            $prompt = (string) $from->prompt;
            $avoid = self::avoid($revised);
            $plan = $revised;
        } elseif ($picture !== '') {
            // The whole picture as it should now be, written by the local model from the old one and the change: drawn
            // from the same seed, so what stays the same keeps its place. Things the engine doesn't know are looked up.
            [$scene, $leaveOut] = ImageRequest::negations($picture);
            $leaveOut = implode(', ', array_filter(array_unique([$leaveOut, ImageRequest::negations($instruction)[1]])));
            $found = $this->research->enrich($scene, self::wordsOf($plan));
            $notes = $found['notes'];
            $prompt = $this->prompt($found['scene'], $from->style ?? 'auto', true);
            $avoid = trim($leaveOut.($plan !== null ? ', '.self::avoid($plan) : ''), ', ');
            $fields['idea'] = $redrawn = $scene;
        } else {
            // Anything else is drawn again with the change (and the same words on it), with how the things it adds
            // look when the engine doesn't know them ("add a rickshaw")
            [$prompt, $avoid] = $this->changedPrompt((string) $from->prompt, $instruction);
            $notes = $this->research->enrich($instruction, self::wordsOf($plan))['notes'];
            if ($notes !== []) {
                $prompt = mb_substr($prompt.', '.implode(', ', array_column($notes, 'look')), 0, 900);
            }
            $avoid = trim($avoid.($plan !== null ? ', '.self::avoid($plan) : ''), ', ');
        }

        // "make it wide": the change may ask for another shape too
        $aspect = ImageRequest::aspectIn($instruction);
        $size = $aspect !== null && $aspect !== $from->aspect
            ? StyleVocabulary::aspect($aspect)
            : ['width' => (int) $from->width, 'height' => (int) $from->height];
        $fields['aspect'] = $aspect ?? $fields['aspect'];

        try {
            $job = $this->images->submit($prompt, $size['width'], $size['height'], (int) $from->seed, $avoid, StyleVocabulary::engineMode($from->style));
        } catch (ImageGenerationException $e) {
            return $this->none($e->getMessage());
        }

        if ($job !== null) {
            $image = $this->pending($user, $job, [...$fields, 'prompt' => $prompt, 'enhancer' => 'rules', 'lettering' => $plan]);

            $start = $redrawn !== null
                ? "I'm drawing it again as \"{$redrawn}\""
                : "I'm drawing it again with \"".trim($instruction).'"';

            return ['image' => $image, 'message' => $this->drawing($start, $job).self::lookedUp($notes)];
        }

        // The engine is not running: only what can be changed here
        if ($change['ops'] !== []) {
            return $this->edit($user, $from, $instruction, $change['ops'], ' The image engine is not running, so I could not add or remove things; only the light and colour were changed.');
        }

        return $this->none('The image engine on this server is not running, so I can\'t redraw the picture right now. I can still change its light, colour and sharpness, for example "make it brighter" or "black and white".');
    }

    /** Light, colour and sharpness changed here, as a new picture */
    private function edit(User $user, AiImage $from, string $instruction, array $ops, string $note): array
    {
        try {
            $bytes = Storage::disk($from->disk)->get($from->path);
        } catch (Throwable) {
            $bytes = null;
        }
        $edited = $bytes === null ? null : ImageEditor::edit($bytes, $ops);
        if ($edited === null) {
            return $this->none('The picture could not be read, so it could not be changed. Please try again.');
        }

        $image = $this->keep($user, [
            ...$edited,
            'model' => $from->model,
            'engine' => 'edited',
            'license' => $from->license,
            'creator' => $from->creator,
            'source_url' => $from->source_url,
        ], [
            'idea' => $from->idea,
            'prompt' => $from->prompt,
            'lettering' => $from->lettering,
            'enhancer' => 'none',
            'style' => $from->style ?? 'auto',
            'aspect' => $from->aspect,
            'seed' => $from->seed,
            'refined_from_id' => $from->id,
            'instruction' => mb_substr(trim($instruction), 0, 300),
        ]);
        if ($image === null) {
            return $this->none('The changed picture could not be saved on the server. Please try again.');
        }

        return ['image' => $image, 'message' => 'Here is the changed picture.'.$note];
    }

    /** The same subject drawn again in another style ("make it line art"), from the same seed */
    private function restyle(User $user, AiImage $from, string $style, string $instruction): array
    {
        // How things the engine doesn't know look, as the first drawing had it (looked up then, so kept)
        $prompt = $this->prompt($this->research->enrich((string) $from->idea)['scene'], $style, true);
        $fields = [
            'idea' => $from->idea,
            'style' => $style,
            'aspect' => $from->aspect ?? '1:1',
            'seed' => (int) $from->seed,
            'refined_from_id' => $from->id,
            'instruction' => mb_substr(trim($instruction), 0, 300),
        ];

        try {
            $job = $this->images->submit($prompt, (int) $from->width, (int) $from->height, (int) $from->seed, '', StyleVocabulary::engineMode($style));
        } catch (ImageGenerationException $e) {
            return $this->none($e->getMessage());
        }
        if ($job === null) {
            return $this->none(self::ENGINE_DOWN);
        }

        $image = $this->pending($user, $job, [...$fields, 'prompt' => $prompt, 'enhancer' => 'rules', 'lettering' => null]);
        $label = mb_strtolower(StyleVocabulary::style($style)['label']);

        return ['image' => $image, 'message' => $this->drawing("I'm drawing it again as {$label}", $job)];
    }

    /** A symbol drawn for lettering that had none; the name is set under it once it is drawn */
    private function withSymbol(User $user, array $plan, array $fields): array
    {
        $size = StyleVocabulary::aspect($fields['aspect']);
        $prompt = $this->prompt(Lettering::drawing($plan), 'logo', true);

        try {
            $job = $this->images->submit($prompt, $size['width'], $size['height'], $fields['seed'], self::avoid($plan));
        } catch (ImageGenerationException $e) {
            return $this->none($e->getMessage());
        }
        if ($job === null) {
            return $this->none('The image engine on this server is not running, so I can\'t draw a symbol right now. I can still change the words, font and colours.');
        }

        $image = $this->pending($user, $job, [...$fields, 'style' => 'logo', 'prompt' => $prompt, 'enhancer' => 'rules', 'lettering' => $plan]);

        return ['image' => $image, 'message' => $this->drawing($this->start((string) $fields['idea'], 'logo', $plan), $job)];
    }

    /**
     * The prompt for Stable Diffusion: the idea in the style asked for, or with general quality words. What the idea
     * asks for wins over the style's own words: "black and white" drops the logo style's "solid colours", "on a black
     * background" its "plain white background".
     */
    private function prompt(string $idea, string $style, bool $enhance): string
    {
        if (! $enhance) {
            return $idea;
        }
        $idea = self::subjectFirst($idea, $style);
        $preset = StyleVocabulary::style($style)['prompt'];
        if ($preset === '') {
            return $idea.', '.self::QUALITY;
        }

        $colours = preg_match(self::COLOUR_WORDS, $idea) === 1;
        $background = preg_match('/\b(?:background|backdrop)\b/iu', $idea) === 1;
        $parts = array_filter(array_map('trim', explode(',', $preset)), fn (string $part) => $part !== ''
            && ! ($colours && preg_match('/colou?rs?\b|vibrant|pastel|palette|\btones?\b/iu', $part) === 1)
            && ! ($background && preg_match('/\bbackground\b/iu', $part) === 1));

        return $idea.', '.implode(', ', $parts);
    }

    /**
     * The idea with the subject first, as Stable Diffusion weighs the first words most: "pencil sketch of of a cat,
     * pencil sketch" → "a cat" (the style's own words are added after it), doubled words made single.
     */
    private static function subjectFirst(string $idea, string $style): string
    {
        $text = trim((string) preg_replace('/\b(\p{L}+)(\s+\1\b)+/iu', '$1', $idea));
        if ($style !== 'auto' && $style !== 'typography') {
            // "a watercolour painting of …", "pencil sketch of …", "realistic photo of …"
            $text = (string) preg_replace('/^(?:(?:a|an|the)\s+)?(?:(?:realistic|detailed|simple|beautiful|nice|pencil|charcoal|ink|oil|watercolou?r|digital|3d|anime|cartoon|line|flat|vector|cinematic|hand[-\s]?drawn|black\s+and\s+white|colou?red)\s+)*(?:photo(?:graph)?|picture|image|sketch|drawing|painting|illustration|render|art(?:work)?|watercolou?r|poster|logo|icon|portrait|still|shot)\s+(?:of|showing|with)\s+/iu', '', $text);
            // ", pencil sketch" / ", watercolour style" said again after the subject: the preset says it
            $text = (string) preg_replace('/,\s*(?:in\s+)?(?:(?:a|an)\s+)?(?:pencil\s+sketch|sketch|watercolou?r(?:\s+painting)?|oil\s+painting|anime|photo(?:graph)?|realistic\s+photo|3d\s+render|line\s?art|cinematic)(?:\s+style)?\s*(?=,|$)/iu', '', $text);
        }
        $text = trim($text, " \t,;.");

        return $text !== '' ? $text : $idea;
    }

    /**
     * [prompt, avoid] for drawing a picture again with a change: "remove the hat" / "without people" → the same prompt,
     * avoiding "hat" / "people"; "make it realistic" / "add a city skyline" → the prompt with "realistic" / "a city skyline".
     */
    private function changedPrompt(string $prompt, string $instruction): array
    {
        $text = trim($instruction, " \t\n.!?");
        $text = (string) preg_replace('/^(?:please\s+)?(?:(?:can|could|would)\s+you\s+(?:please\s+)?)?/iu', '', $text);

        if (preg_match('/^(?:remove|delete|erase|take\s+out|get\s+rid\s+of|without|no)\s+(?:the\s+|a\s+|an\s+|any\s+|all\s+)?(.+)$/iu', $text, $match) === 1) {
            return [$prompt, mb_substr(trim($match[1]), 0, 200)];
        }

        $text = trim((string) preg_replace(
            '/^(?:(?:update|edit|modify|change|redo|redraw)\s+(?:it|this|that|the\s+(?:image|picture|photo|drawing))\s+(?:(?:like|as|so|to|into)\s+)?(?:(?:it\s+is|the\s+(?:image|picture|photo|one))\s+)?|(?:make|turn)\s+(?:it|this|that|the\s+(?:image|picture|photo))\s+(?:look\s+)?(?:more\s+)?|(?:add|put|include|use)\s+|change\s+(?:it\s+)?(?:to|into)\s+)/iu',
            '',
            $text,
        ));

        return [mb_substr($prompt.($text !== '' ? ', '.$text : ''), 0, 900), ''];
    }

    /** "I'm drawing … It usually takes …": what to expect while the engine works */
    private function drawing(string $start, array $job): string
    {
        $wait = $job['position'] > 0
            ? ' There '.($job['position'] === 1 ? 'is 1 picture' : "are {$job['position']} pictures").' ahead of it, so it will take a few minutes longer.'
            : '';

        return $start.'. A picture takes about 2 to 3 minutes here, and it will show up right here when it is ready.'.$wait.' You can keep chatting meanwhile.';
    }

    /** The record of a picture the engine is drawing: no file yet */
    private function pending(User $user, array $job, array $fields): AiImage
    {
        return AiImage::query()->create([
            'user_id' => $user->id,
            'status' => AiImage::PENDING,
            'job_id' => $job['job'],
            'refined_from_id' => $fields['refined_from_id'],
            'instruction' => $fields['instruction'],
            'idea' => mb_substr((string) $fields['idea'], 0, 1000),
            'prompt' => $fields['prompt'],
            'lettering' => $fields['lettering'] ?? null,
            'enhancer' => $fields['enhancer'],
            'style' => $fields['style'],
            'aspect' => $fields['aspect'],
            'width' => $job['width'],
            'height' => $job['height'],
            'seed' => $fields['seed'],
            'model' => $job['model'],
            'engine' => $job['engine'],
            'keywords' => StyleVocabulary::extract($fields['prompt']),
            'taste_applied' => [],
            'disk' => 'uploads',
            'path' => '',
            'mime' => '',
            'size' => 0,
        ]);
    }

    /** The engine has drawn it: the picture is saved and the record made ready (once, if two checks race) */
    private function finish(AiImage $image): AiImage
    {
        $made = $this->images->jobImage((string) $image->job_id, (int) $image->width, (int) $image->height);
        if ($made === null) {
            return $this->failed($image, 'The picture was drawn but could not be read. Please ask again.');
        }

        // The words asked for: set under the symbol or over the picture, at the full size of its shape
        if (is_array($image->lettering)) {
            $size = StyleVocabulary::aspect($image->aspect);
            $made = Lettering::apply($made['bytes'], $image->lettering, $size['width'], $size['height']) ?? $made;
        }

        $path = "ai-images/{$image->user_id}/".Str::random(40).'.'.$made['extension'];
        if (! Storage::disk('uploads')->put($path, $made['bytes'])) {
            Log::error('AI Assistant: could not save a drawn picture to public/uploads/'.$path);

            return $this->failed($image, 'The picture was drawn but could not be saved on the server. Please ask again.');
        }

        $updated = AiImage::query()->whereKey($image->id)->where('status', AiImage::PENDING)->update([
            'status' => AiImage::READY,
            'path' => $path,
            'mime' => $made['mime'],
            'size' => strlen($made['bytes']),
            'width' => $made['width'],
            'height' => $made['height'],
        ]);
        if ($updated === 0) {
            // Another check kept it first
            Storage::disk('uploads')->delete($path);
        }

        return $image->refresh();
    }

    private function failed(AiImage $image, string $reason): AiImage
    {
        AiImage::query()->whereKey($image->id)->where('status', AiImage::PENDING)
            ->update(['status' => AiImage::FAILED, 'error' => mb_substr($reason, 0, 300)]);

        return $image->refresh();
    }

    private function state(AiImage $image, ?array $job = null): array
    {
        $message = match ($image->status) {
            AiImage::READY => ($image->refined_from_id !== null
                ? 'Here is the picture, drawn again with "'.$image->instruction.'".'
                : 'Here is "'.$image->idea.'", drawn on this server.')
                .(is_array($image->lettering) ? ' "'.$image->lettering['text'].'" was set on it in '.Lettering::fontLabel($image->lettering['font']).'.' : ''),
            AiImage::FAILED => $image->error,
            default => null,
        };

        return [
            'image' => $image->toClient(),
            'progress' => $job === null ? null : [
                'status' => $job['status'],
                'step' => $job['step'],
                'steps' => $job['steps'],
                'position' => $job['position'],
            ],
            'message' => $message,
        ];
    }

    /** Saves a finished picture file and its record, for the person who asked */
    private function keep(User $user, array $made, array $fields): ?AiImage
    {
        $path = "ai-images/{$user->id}/".Str::random(40).'.'.$made['extension'];
        if (! Storage::disk('uploads')->put($path, $made['bytes'])) {
            Log::error('AI Assistant: could not save a chat picture to public/uploads/'.$path);

            return null;
        }

        return AiImage::query()->create([
            'user_id' => $user->id,
            'status' => AiImage::READY,
            'refined_from_id' => $fields['refined_from_id'],
            'instruction' => $fields['instruction'],
            'idea' => mb_substr((string) $fields['idea'], 0, 1000),
            'prompt' => $fields['prompt'],
            'lettering' => $fields['lettering'] ?? null,
            'enhancer' => $fields['enhancer'],
            'style' => $fields['style'],
            'aspect' => $fields['aspect'],
            'width' => $made['width'],
            'height' => $made['height'],
            'seed' => $fields['seed'],
            'model' => $made['model'],
            'engine' => $made['engine'],
            'keywords' => StyleVocabulary::extract($fields['prompt']),
            'taste_applied' => [],
            'disk' => 'uploads',
            'path' => $path,
            'mime' => $made['mime'],
            'size' => strlen($made['bytes']),
            'license' => $made['license'] ?? null,
            'creator' => $made['creator'] ?? null,
            'source_url' => $made['source_url'] ?? null,
        ]);
    }

    private function none(string $message): array
    {
        return ['image' => null, 'message' => $message];
    }
}
