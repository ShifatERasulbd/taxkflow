<?php

namespace Tests\Unit\Services\AiAssistant;

use App\Services\AiAssistant\ImageIntent;
use App\Services\AiAssistant\ImagePlanner;
use App\Services\AiAssistant\ImageRequest;
use App\Services\AiAssistant\Lettering;
use PHPUnit\Framework\TestCase;

/** How the rules and the local model's reading are joined (ImagePlanner), and the rules they lean on */
final class ImagePlannerTest extends TestCase
{
    private static function read(string $action, string $picture = '', string $words = ''): array
    {
        return ['action' => $action, 'picture' => $picture, 'words' => $words];
    }

    public function test_without_the_model_the_rules_decide_alone(): void
    {
        $rule = ImageRequest::parse('create an image of a red bicycle', false);

        $this->assertSame(['kind' => 'request', 'request' => $rule], ImagePlanner::decide('create an image of a red bicycle', $rule, null, false));
        $this->assertSame(['kind' => 'none'], ImagePlanner::decide('how do I create a task?', null, null, false));
    }

    public function test_a_wish_to_guide_the_drawing_is_never_drawn(): void
    {
        $message = 'can you make an image if i guied you?';
        $decision = ImagePlanner::decide($message, ImageRequest::parse($message, false), self::read(ImageIntent::ASK), false);

        $this->assertSame('request', $decision['kind']);
        $this->assertSame(ImageRequest::ASK, $decision['request']['mode']);
    }

    public function test_a_scene_is_drawn_even_when_the_model_asks(): void
    {
        $message = 'a dog sitting on a beach at sunrise, watercolour';
        $decision = ImagePlanner::decide($message, null, self::read(ImageIntent::ASK), true);

        $this->assertSame(ImageRequest::CREATE, $decision['request']['mode']);
        $this->assertSame('watercolour', $decision['request']['style']);
    }

    public function test_the_models_scene_is_drawn_with_the_rules_style_and_shape(): void
    {
        $message = 'a girl in a red dres standing next to a blue car at night, wide photo';
        $decision = ImagePlanner::decide($message, null, self::read(ImageIntent::DRAW, 'a girl in a red dress standing next to a blue car at night'), false);

        $this->assertSame(ImageRequest::CREATE, $decision['request']['mode']);
        $this->assertSame('a girl in a red dress standing next to a blue car at night', $decision['request']['text']);
        $this->assertSame('photo', $decision['request']['style']);
        $this->assertSame('16:9', $decision['request']['aspect']);
    }

    public function test_a_scene_the_message_does_not_ask_for_is_not_used(): void
    {
        $message = 'create an image of a cat';
        $rule = ImageRequest::parse($message, false);
        $decision = ImagePlanner::decide($message, $rule, self::read(ImageIntent::DRAW, 'a majestic lion roaring on a mountain top at sunset'), false);

        $this->assertSame('a cat', $decision['request']['text']);
    }

    public function test_made_up_words_are_not_set_on_the_picture(): void
    {
        $message = 'a cake with candles on a table';
        $decision = ImagePlanner::decide($message, null, self::read(ImageIntent::DRAW, 'a cake with candles on a table', 'Happy Birthday'), false);

        $this->assertStringNotContainsString('Happy Birthday', $decision['request']['message']);
    }

    public function test_a_name_the_model_finds_is_set_as_words(): void
    {
        $message = 'please make a typographic image of 1971Co black and white color version';
        $decision = ImagePlanner::decide($message, ImageRequest::parse($message, false), self::read(ImageIntent::DRAW, '', '1971Co black and white'), false);

        $this->assertStringContainsString('"1971Co"', $decision['request']['message']);
    }

    public function test_a_complaint_about_the_picture_is_not_drawn(): void
    {
        $message = 'but you did not give me the proper output';

        $this->assertTrue(ImageRequest::complains($message));
        $this->assertSame(['kind' => 'complaint'], ImagePlanner::decide($message, ImageRequest::parse($message, true), self::read(ImageIntent::COMPLAINT), true));
    }

    public function test_a_complaint_with_a_change_is_a_change(): void
    {
        $this->assertFalse(ImageRequest::complains('this is wrong, make the background black'));
    }

    public function test_a_change_carries_the_whole_new_picture(): void
    {
        $message = 'remove the mountains and make it wide';
        $decision = ImagePlanner::decide($message, ImageRequest::parse($message, true), self::read(ImageIntent::CHANGE, 'a sunset over a calm lake, wide'), true, false, 'a sunset over a calm lake with mountains behind');

        $this->assertSame(ImageRequest::REFINE, $decision['request']['mode']);
        $this->assertSame('a sunset over a calm lake', $decision['request']['picture']);
    }

    public function test_an_app_question_stays_with_the_other_answers(): void
    {
        $this->assertSame(['kind' => 'none'], ImagePlanner::decide('How do I create a task?', null, self::read(ImageIntent::OTHER), true));
    }

    public function test_what_to_leave_out_goes_to_the_engines_avoid_list(): void
    {
        [$scene, $avoid] = ImageRequest::negations('a white cotton t-shirt on a wooden table, no people');

        $this->assertSame('a white cotton t-shirt on a wooden table', $scene);
        $this->assertSame('people', $avoid);
        $this->assertSame(['a beach, no problem', ''], ImageRequest::negations('a beach, no problem'));
    }

    public function test_update_is_a_change_to_the_picture(): void
    {
        $this->assertSame(ImageRequest::REFINE, ImageRequest::parse('update the image like the image in the sea', true)['mode']);
    }

    public function test_a_name_in_a_typographic_request_is_set_as_words(): void
    {
        $plan = Lettering::plan('typographic image of 1971Co black and white color version', 'typography', 'please make a typographic image of 1971Co black and white color version');

        $this->assertNotNull($plan);
        $this->assertSame('1971Co', $plan['text']);
        $this->assertSame(Lettering::WORDMARK, $plan['layout']);
    }

    public function test_a_sketch_of_only_a_name_is_lettering(): void
    {
        $plan = Lettering::plan('pencil sketch of 1971CO', 'sketch', 'Create a pencil sketch of 1971CO');

        $this->assertNotNull($plan);
        $this->assertSame('1971CO', $plan['text']);
        $this->assertNull(Lettering::plan('a 3d render of a red car', '3d', 'a 3d render of a red car'));
    }
}
