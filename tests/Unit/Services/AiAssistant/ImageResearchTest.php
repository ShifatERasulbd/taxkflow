<?php

namespace Tests\Unit\Services\AiAssistant;

use App\Services\AiAssistant\ImageResearch;
use PHPUnit\Framework\TestCase;

/** What the picture maker looks up on the web when it doesn't understand: the parts that need no network */
final class ImageResearchTest extends TestCase
{
    /** A few words the image engine knows, as its vocab.json has them */
    private const KNOWN = ['woman</w>', 'wearing</w>', 'saree</w>', 'bed</w>', 'plate</w>', 'table</w>', 'street</w>', 'dhaka</w>', 'red</w>', 'bicycle</w>', 'leaning</w>', 'stone</w>', 'wall</w>', 'use</w>'];

    private static function known(): array
    {
        return array_flip(self::KNOWN);
    }

    public function test_words_the_engine_has_not_learned_are_found(): void
    {
        $this->assertSame(['jamdani'], ImageResearch::unfamiliarIn('a woman wearing a jamdani saree', self::known()));
        // Unknown words side by side are one thing
        $this->assertSame(['nakshi kantha'], ImageResearch::unfamiliarIn('a nakshi kantha on a bed', self::known()));
        // Plurals of known words are known
        $this->assertSame([], ImageResearch::unfamiliarIn('plates on a table', self::known()));
        $this->assertSame([], ImageResearch::unfamiliarIn('a red bicycle leaning on a stone wall', self::known()));
    }

    public function test_words_set_on_the_picture_and_style_words_are_not_looked_up(): void
    {
        $this->assertSame([], ImageResearch::unfamiliarIn('a typographic wordmark on a table', self::known()));
        $this->assertSame([], ImageResearch::unfamiliarIn('Zentaro on a table', self::known(), ['zentaro']));
        // Words in another script are translated by the local model, not looked up word by word
        $this->assertSame([], ImageResearch::unfamiliarIn('জামদানি শাড়ি', self::known()));
    }

    public function test_at_most_two_things_are_looked_up(): void
    {
        $this->assertCount(2, ImageResearch::unfamiliarIn('pitha and jamdani and kantha on a table', self::known()));
    }

    public function test_names_said_as_a_reference_are_found_with_what_to_search_them_by(): void
    {
        $this->assertSame([['Supreme', 'logo']], ImageResearch::references('make it look like the Supreme logo'));
        $this->assertSame([['Didot', 'typeface']], ImageResearch::references('use the Didot font'));
        $this->assertSame([['Helvetica', 'typeface']], ImageResearch::references('use Helvetica'));
        $this->assertSame([['Bauhaus', '']], ImageResearch::references('Bauhaus style'));
        $this->assertSame([['Coca-Cola', 'logo']], ImageResearch::references('in the style of Coca-Cola'));
    }

    public function test_plain_style_words_and_colours_are_no_reference(): void
    {
        $this->assertSame([], ImageResearch::references('make it like bold'));
        $this->assertSame([], ImageResearch::references('in Gold'));
        $this->assertSame([], ImageResearch::references('make the Co bigger'));
        $this->assertSame([], ImageResearch::references('use a leaf icon'));
    }

    public function test_the_look_found_uses_only_fonts_and_colours_the_app_has(): void
    {
        $plan = ['text' => '1971Co', 'font' => 'sans', 'ink' => null, 'paper' => null];

        $this->assertSame('serif', ImageResearch::restyle($plan, ['font' => 'serif', 'ink' => '', 'paper' => ''])['font']);
        $this->assertSame(['C8102E', 'FFFFFF'], array_values(array_intersect_key(ImageResearch::restyle($plan, ['font' => 'same', 'ink' => 'red', 'paper' => 'white']), ['ink' => 1, 'paper' => 1])));
        // Black on white is how it already looks; a colour the app doesn't have is no change
        $this->assertNull(ImageResearch::restyle($plan, ['font' => 'same', 'ink' => 'black', 'paper' => 'white']));
        $this->assertNull(ImageResearch::restyle($plan, ['font' => 'comic', 'ink' => 'denim', 'paper' => '']));
        // Letters never the colour of their ground
        $this->assertNull(ImageResearch::restyle($plan, ['font' => 'same', 'ink' => 'white', 'paper' => '']));
    }
}
