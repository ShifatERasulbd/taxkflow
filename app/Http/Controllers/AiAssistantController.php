<?php

namespace App\Http\Controllers;

use App\Models\AiImage;
use App\Services\AiAssistant\AssistantImageMaker;
use App\Services\AiAssistant\ImageGenerationException;
use App\Services\AiAssistant\ImageGenerator;
use App\Services\AiAssistant\PromptEnhancer;
use App\Services\AiAssistant\StyleVocabulary;
use App\Services\AiAssistant\TasteLearner;
use App\Services\AiAssistant\TasteProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * AI Assistant (Roles → AI Assistant → Use AI Assistant): a description → an image. The local model improves the
 * prompt (PromptEnhancer), Pollinations makes the image (ImageGenerator), and the person's likes, dislikes,
 * downloads and "refine" requests teach it their taste (TasteLearner), which shapes the next prompts. Each person
 * sees and changes only their own images and taste.
 */
class AiAssistantController extends Controller
{
    private const HISTORY = 60;

    public function __construct(
        private readonly PromptEnhancer $enhancer,
        private readonly ImageGenerator $images,
        private readonly TasteLearner $learner,
    ) {
    }

    /** The page: { images: [latest first], taste, options: { styles, aspects, image } } */
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        return response()->json([
            'images' => AiImage::query()->where('user_id', $userId)->latest('id')->limit(self::HISTORY)->get()
                ->map(fn (AiImage $image) => $image->toClient())->values(),
            'taste' => $this->learner->profile($userId)->toClient(),
            'options' => [
                'styles' => StyleVocabulary::stylesForClient(),
                'aspects' => StyleVocabulary::aspectsForClient(),
                'image' => $this->images->toClient(),
            ],
        ]);
    }

    /** Opening the page: whether the local prompt model is ready ({ engine: ai|rules, model }), loading it meanwhile */
    public function status(): JsonResponse
    {
        return response()->json($this->enhancer->status());
    }

    /**
     * { idea, style, use_taste, variant } → { prompt, enhancer: ai|rules, taste_applied, avoided }: the improved
     * prompt to look at (and edit) before making the image. "Try another wording" sends variant + 1.
     */
    public function enhance(Request $request): JsonResponse
    {
        $input = $request->validate([
            'idea' => ['required', 'string', 'max:1000'],
            'style' => ['nullable', Rule::in(array_keys(StyleVocabulary::STYLES))],
            'use_taste' => ['nullable', 'boolean'],
            'variant' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ], ['idea.required' => 'Describe the image first, for example "a summer dress on a beach at sunset".']);
        $style = $input['style'] ?? 'auto';
        [$likes, $avoid] = $this->taste($request, $style, $input['idea']);

        $result = $this->enhancer->enhance($input['idea'], $style, $likes, $avoid, (int) ($input['variant'] ?? 0));

        return response()->json([
            'prompt' => $result['prompt'],
            'enhancer' => $result['engine'],
            'taste_applied' => self::applied($likes, $result['prompt']),
            'avoided' => $avoid,
        ]);
    }

    /**
     * Makes an image: { idea, style, aspect, model, enhance, use_taste, prompt?, enhancer?, seed?, refined_from_id?,
     * instruction? }. With `prompt` (an improved prompt they looked at, edited, or reuse), that prompt is used as it
     * is; otherwise the idea is improved first (enhance) or used in the style as written. → { image, taste }.
     * When the image can't be made, the answer still carries the prompt, so trying again doesn't rewrite it.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $input = $request->validate([
            'idea' => ['required', 'string', 'max:1000'],
            'prompt' => ['nullable', 'string', 'max:'.PromptEnhancer::MAX_PROMPT],
            'enhancer' => ['nullable', Rule::in(['ai', 'rules', 'none'])],
            'style' => ['nullable', Rule::in(array_keys(StyleVocabulary::STYLES))],
            'aspect' => ['nullable', Rule::in(array_keys(StyleVocabulary::ASPECTS))],
            'model' => ['nullable', 'string', 'max:80'],
            'enhance' => ['nullable', 'boolean'],
            'use_taste' => ['nullable', 'boolean'],
            'seed' => ['nullable', 'integer', 'min:1', 'max:2147483646'],
            'refined_from_id' => ['nullable', 'integer'],
            'instruction' => ['nullable', 'string', 'max:300'],
            'taste_applied' => ['nullable', 'array', 'max:8'],
            'taste_applied.*' => ['string', 'max:60'],
        ], ['idea.required' => 'Describe the image first, for example "a summer dress on a beach at sunset".']);

        $style = $input['style'] ?? 'auto';
        $prompt = trim((string) ($input['prompt'] ?? ''));
        $applied = array_values(array_filter($input['taste_applied'] ?? [], fn ($q) => StyleVocabulary::exists($q)));
        if ($prompt !== '') {
            $enhancer = $input['enhancer'] ?? 'none';
        } elseif ($request->boolean('enhance', true)) {
            [$likes, $avoid] = $this->taste($request, $style, $input['idea']);
            $result = $this->enhancer->enhance($input['idea'], $style, $likes, $avoid);
            [$prompt, $enhancer] = [$result['prompt'], $result['engine']];
            $applied = self::applied($likes, $prompt);
        } else {
            // Their own words, in the style they picked
            $preset = StyleVocabulary::style($style)['prompt'];
            $prompt = trim($input['idea']).($preset !== '' ? ', '.$preset : '');
            $enhancer = 'none';
        }

        $refinedFrom = isset($input['refined_from_id'])
            ? AiImage::query()->where('user_id', $user->id)->whereKey($input['refined_from_id'])->first()
            : null;

        return $this->make($request, [
            'idea' => $input['idea'],
            'prompt' => $prompt,
            'enhancer' => $enhancer,
            'style' => $style,
            'aspect' => $input['aspect'] ?? '1:1',
            'model' => $input['model'] ?? null,
            'seed' => $input['seed'] ?? null,
            'refined_from_id' => $refinedFrom?->id,
            'instruction' => $refinedFrom ? ($input['instruction'] ?? null) : null,
            'taste_applied' => $applied,
        ]);
    }

    /**
     * "Refine": { instruction: "make it brighter" } → a new image from the same start (prompt rewritten with the
     * change, same seed, size and model), so it changes what was asked and keeps the rest. → { image, taste }.
     */
    public function refine(Request $request, AiImage $image): JsonResponse
    {
        $user = $request->user();
        abort_unless($image->user_id === $user->id, 404);
        $input = $request->validate([
            'instruction' => ['required', 'string', 'max:300'],
            'use_taste' => ['nullable', 'boolean'],
        ], ['instruction.required' => 'Say what to change, for example "brighter, with a city skyline behind".']);

        [, $avoid] = $this->taste($request, $image->style ?? 'auto', $input['instruction']);
        $result = $this->enhancer->refine($image->prompt, $input['instruction'], $avoid);

        return $this->make($request, [
            'idea' => $image->idea,
            'prompt' => $result['prompt'],
            'enhancer' => $result['engine'],
            'style' => $image->style ?? 'auto',
            'aspect' => $image->aspect,
            'model' => $image->model,
            'seed' => $image->seed,
            'refined_from_id' => $image->id,
            'instruction' => trim($input['instruction']),
            'taste_applied' => [],
        ]);
    }

    /** { rating: 1 | -1 | 0 }: like, dislike, or take it back → { image, taste } */
    public function update(Request $request, AiImage $image): JsonResponse
    {
        $user = $request->user();
        abort_unless($image->user_id === $user->id, 404);
        $input = $request->validate(['rating' => ['required', 'integer', Rule::in([-1, 0, 1])]]);

        $before = $image->rating;
        $after = $input['rating'] === 0 ? null : $input['rating'];
        if ($before !== $after) {
            $image->update(['rating' => $after]);
            $this->learner->rated($image, $before, $after);
        }

        return response()->json(['image' => $image->toClient(), 'taste' => $this->learner->profile($user->id)->toClient()]);
    }

    /**
     * A picture asked for in the chat, for its owner: how far the drawing got, and the picture once it is drawn →
     * { image, progress: { status, step, steps, position } | null, message } (AssistantImageMaker::check)
     */
    public function show(Request $request, AiImage $image, AssistantImageMaker $maker): JsonResponse
    {
        abort_unless($image->user_id === $request->user()->id, 404);

        return response()->json($maker->check($image));
    }

    /** The image file, for its owner only; ?download=1 downloads it (the first download teaches a little) */
    public function file(Request $request, AiImage $image): StreamedResponse
    {
        abort_unless($image->user_id === $request->user()->id, 404);
        abort_unless(($image->status ?? AiImage::READY) === AiImage::READY && $image->path !== '', 404);
        $disk = Storage::disk($image->disk);
        abort_unless($disk->exists($image->path), 404);

        $name = 'ai-image-'.$image->id.'-'.Str::slug(Str::limit($image->idea, 40, '')).'.'.pathinfo($image->path, PATHINFO_EXTENSION);
        $headers = [
            'Content-Type' => $image->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, max-age=604800',
        ];

        if (! $request->boolean('download')) {
            return $disk->response($image->path, $name, $headers, 'inline');
        }
        if ($image->downloaded_at === null) {
            $image->update(['downloaded_at' => now()]);
            $this->learner->downloaded($image);
        }

        return $disk->download($image->path, $name, $headers);
    }

    /** Deletes an image and its file. What it taught stays (forget that under "What I've learned"). */
    public function destroy(Request $request, AiImage $image): JsonResponse
    {
        abort_unless($image->user_id === $request->user()->id, 404);
        Storage::disk($image->disk)->delete($image->path);
        $image->delete();

        return response()->json(['deleted' => true]);
    }

    /** Forgets one thing learned → { taste } */
    public function forget(Request $request, int $preference): JsonResponse
    {
        $userId = $request->user()->id;
        abort_unless($this->learner->forget($userId, $preference), 404);

        return response()->json(['taste' => $this->learner->profile($userId)->toClient()]);
    }

    /** Forgets everything learned → { taste } */
    public function reset(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $this->learner->reset($userId);

        return response()->json(['taste' => $this->learner->profile($userId)->toClient()]);
    }

    /** Makes and keeps the image; on failure, the reason with the prompt (and the wait, on the free tier) */
    private function make(Request $request, array $data): JsonResponse
    {
        $user = $request->user();
        $size = StyleVocabulary::aspect($data['aspect']);
        $seed = $data['seed'] ?? random_int(1, 2147483646);

        try {
            $made = $this->images->find($data['prompt'], $size['width'], $size['height'], $seed);
        } catch (ImageGenerationException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'retry_after' => $e->retryAfter,
                'prompt' => $data['prompt'],
                'enhancer' => $data['enhancer'],
                'taste_applied' => $data['taste_applied'],
                'seed' => $seed,
            ], $e->status);
        }

        $path = "ai-images/{$user->id}/".Str::random(40).'.'.$made['extension'];
        if (! Storage::disk('uploads')->put($path, $made['bytes'])) {
            Log::error('AI Assistant: could not save an image to public/uploads/'.$path);

            return response()->json(['message' => 'The image was made but could not be saved on the server. Please try again.', 'prompt' => $data['prompt']], 500);
        }

        $image = AiImage::query()->create([
            'user_id' => $user->id,
            'refined_from_id' => $data['refined_from_id'],
            'instruction' => $data['instruction'],
            'idea' => $data['idea'],
            'prompt' => $data['prompt'],
            'enhancer' => $data['enhancer'],
            'style' => $data['style'],
            'aspect' => $data['aspect'],
            'width' => $size['width'],
            'height' => $size['height'],
            'seed' => $seed,
            'model' => $made['model'],
            'engine' => $made['engine'],
            'keywords' => StyleVocabulary::extract($data['prompt']),
            'taste_applied' => $data['taste_applied'],
            'disk' => 'uploads',
            'path' => $path,
            'mime' => $made['mime'],
            'size' => strlen($made['bytes']),
        ]);
        // A "refine" request says what they want more and less of
        if ($data['instruction']) {
            $this->learner->asked($user->id, $data['instruction']);
        }

        return response()->json([
            'image' => $image->toClient(),
            'taste' => $this->learner->profile($user->id)->toClient(),
            'free_wait' => $this->images->freeWait(),
        ], 201);
    }

    /** [likes, avoid] from the person's taste, unless they switched it off */
    private function taste(Request $request, string $style, string $text): array
    {
        if (! $request->boolean('use_taste', true)) {
            return [[], []];
        }

        return $this->profile($request)->forPrompt($style, $text);
    }

    private function profile(Request $request): TasteProfile
    {
        return $this->learner->profile($request->user()->id);
    }

    /** The liked qualities that made it into the prompt */
    private static function applied(array $likes, string $prompt): array
    {
        return array_values(array_intersect($likes, StyleVocabulary::extract($prompt)));
    }
}
