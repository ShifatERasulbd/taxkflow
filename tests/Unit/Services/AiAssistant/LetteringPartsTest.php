<?php

namespace Tests\Unit\Services\AiAssistant;

use App\Services\AiAssistant\ImageIntent;
use App\Services\AiAssistant\ImagePlanner;
use App\Services\AiAssistant\ImageRequest;
use App\Services\AiAssistant\Lettering;
use App\Services\AiAssistant\LetteringParts;
use PHPUnit\Framework\TestCase;

/** Outlined ("not filled") letters and part of the words in its own colour, as asked for in the chat */
final class LetteringPartsTest extends TestCase
{
    /** A typographic picture of "1971Co" as kept before outlines existed */
    private const PLAN = ['layout' => 'wordmark', 'logo' => false, 'text' => '1971Co', 'ink' => null, 'paper' => null, 'font' => 'sans', 'place' => 'bottom', 'idea' => 'typographic image', 'symbol' => ''];

    private static function part(?array $plan, int $n = 0): ?array
    {
        return $plan['parts'][$n] ?? null;
    }

    public function test_part_of_the_words_can_be_left_unfilled(): void
    {
        foreach (['make the Co not filled', 'outline the Co', 'Co outlined', 'hollow Co', 'the Co part should be unfilled', 'make the last two letters hollow', 'make "Co" outlined'] as $change) {
            $revised = Lettering::revise(self::PLAN, $change);

            $this->assertNotNull($revised, $change);
            $this->assertSame('1971Co', $revised['text'], $change);
            $this->assertFalse($revised['outline'], $change);
            $this->assertSame(['text' => 'Co', 'at' => 4, 'ink' => null, 'outline' => true], self::part($revised), $change);
        }
    }

    public function test_all_the_letters_can_be_outlined_and_filled_again(): void
    {
        foreach (['make it outlined', 'not filled', 'outlined letters', 'make the text hollow'] as $change) {
            $revised = Lettering::revise(self::PLAN, $change);

            $this->assertTrue($revised['outline'] ?? null, $change);
            $this->assertSame([], $revised['parts'], $change);
        }

        $outlined = Lettering::revise(self::PLAN, 'make the Co not filled');
        $this->assertSame([], Lettering::revise($outlined, 'fill the Co')['parts']);
        $this->assertSame([], Lettering::revise($outlined, 'make it all filled again')['parts']);
    }

    public function test_part_of_the_words_can_have_its_own_colour(): void
    {
        $gold = Lettering::revise(self::PLAN, 'make the Co gold');

        $this->assertNull($gold['ink'], 'the rest of the words keep their colour');
        $this->assertSame('C9A227', self::part($gold)['ink']);
        $this->assertSame(['ink' => 'C9A227', 'outline' => true], array_intersect_key(self::part(Lettering::revise(self::PLAN, 'Co outlined in gold')), ['ink' => 1, 'outline' => 1]));
        $this->assertSame('"Co" outlined and in gold', LetteringParts::describe(Lettering::revise(self::PLAN, 'Co outlined in gold')));
    }

    public function test_a_part_survives_all_caps_and_goes_with_a_new_name(): void
    {
        $outlined = Lettering::revise(self::PLAN, 'make the Co not filled');

        $caps = Lettering::revise($outlined, 'all caps');
        $this->assertSame('1971CO', $caps['text']);
        $this->assertSame('Co', self::part($caps)['text']);
        $this->assertTrue(LetteringParts::looks($caps, '1971CO')[5]['outline']);

        $this->assertSame([], Lettering::revise($outlined, 'change the name to Arbella')['parts']);
    }

    public function test_changes_it_cannot_make_are_not_taken_for_outlines(): void
    {
        $this->assertNull(Lettering::revise(self::PLAN, 'make the Co bigger'));
        $this->assertNull(Lettering::revise(self::PLAN, 'make the background not filled'));
        $this->assertSame('111111', Lettering::revise(self::PLAN, 'white on black')['paper']);
    }

    public function test_a_vague_request_for_other_colours_uses_a_clear_alternative_palette(): void
    {
        $revised = Lettering::revise(self::PLAN, 'use other color instead of black and white');

        $this->assertNotNull($revised);
        $this->assertSame('C9A227', $revised['ink']);
        $this->assertSame('14213D', $revised['paper']);
        $this->assertStringContainsString('gold on navy', Lettering::describe($revised));
    }

    public function test_an_explicit_colour_wins_over_the_generic_alternative_palette(): void
    {
        $revised = Lettering::revise(self::PLAN, 'use another color, like teal, instead of black and white');

        $this->assertNotNull($revised);
        $this->assertSame('0F7C7C', $revised['ink']);
    }

    public function test_a_request_with_a_part_unfilled_sets_only_the_name(): void
    {
        $plan = Lettering::plan('typographic image of 1971Co Co not filled', 'typography', 'make a typographic image of 1971Co   Co not filled');

        $this->assertSame('1971Co', $plan['text']);
        $this->assertSame(Lettering::WORDMARK, $plan['layout']);
        $this->assertSame('Co', self::part($plan)['text']);
        $this->assertTrue(self::part($plan)['outline']);
    }

    public function test_a_name_said_with_outlined_is_all_outlined(): void
    {
        $plan = Lettering::plan('typography of Arbella Fashion outlined', 'typography', 'typography of Arbella Fashion outlined');

        $this->assertSame('Arbella Fashion', $plan['text']);
        $this->assertTrue($plan['outline']);
        $this->assertSame([], $plan['parts']);

        $part = Lettering::plan('typography of Arbella Fashion with Fashion in outline', 'typography', 'typography of Arbella Fashion with Fashion in outline');
        $this->assertSame('Arbella Fashion', $part['text']);
        $this->assertSame('Fashion', self::part($part)['text']);
    }

    public function test_colours_and_pictures_in_a_request_keep_their_meaning(): void
    {
        $pink = Lettering::plan('logo for Sweet Crumbs in pink', 'logo', 'make a logo for Sweet Crumbs in pink');
        $this->assertSame('E75480', $pink['ink']);
        $this->assertSame([], $pink['parts']);

        $poster = Lettering::plan('poster that says Halloween, a hollow tree at night', 'poster', 'make a poster that says Halloween, a hollow tree at night');
        $this->assertSame('Halloween', $poster['text']);
        $this->assertStringContainsString('hollow tree', $poster['idea']);
        $this->assertFalse($poster['outline']);
    }

    public function test_an_unfilled_part_is_routed_as_a_change(): void
    {
        $this->assertSame(ImageRequest::REFINE, ImageRequest::parse('make the Co not filled', true)['mode'] ?? null);
        $this->assertSame(ImageRequest::REFINE, ImageRequest::parse('make the Co gold', true)['mode'] ?? null);
        $this->assertSame(ImageRequest::CREATE, ImageRequest::parse('make a typographic image of 1971Co   Co not filled', true)['mode'] ?? null);
        // Everyday words are no change to the picture
        $this->assertNull(ImageRequest::parse("that's a solid answer, thanks", true));
        $this->assertNull(ImageRequest::parse('the room was empty inside', true));
    }

    public function test_a_new_request_stays_new_when_the_model_calls_it_a_change(): void
    {
        $message = 'make a typographic image of 1971Co   Co not filled';
        $decision = ImagePlanner::decide($message, ImageRequest::parse($message, true), ['action' => ImageIntent::CHANGE, 'picture' => '', 'words' => ''], true);

        $this->assertSame(ImageRequest::CREATE, $decision['request']['mode']);
        $this->assertTrue(ImageRequest::asksForNew($message));
        $this->assertFalse(ImageRequest::asksForNew('make it a sketch'));
        $this->assertFalse(ImageRequest::asksForNew('make a sketch of it'));
    }

    public function test_outlined_letters_are_drawn_hollow(): void
    {
        $filled = Lettering::wordmark(self::PLAN, 512, 512);
        $outlined = Lettering::wordmark(Lettering::revise(self::PLAN, 'make the Co not filled'), 512, 512);
        if ($filled === null || $outlined === null) {
            $this->markTestSkipped('No font on this server');
        }

        // The left half ("1971") is the same; the right half ("Co") has far less ink
        $this->assertSame(self::ink($filled['bytes'], 0, 256), self::ink($outlined['bytes'], 0, 256));
        $this->assertLessThan(self::ink($filled['bytes'], 290, 512) * 0.7, self::ink($outlined['bytes'], 290, 512));
    }

    /** Dark pixels between columns $from and $to */
    private static function ink(string $png, int $from, int $to): int
    {
        $image = imagecreatefromstring($png);
        $dark = 0;
        for ($x = $from; $x < $to; $x++) {
            for ($y = 0; $y < imagesy($image); $y++) {
                $dark += (imagecolorat($image, $x, $y) & 0xFF) < 128 ? 1 : 0;
            }
        }

        return $dark;
    }
}
