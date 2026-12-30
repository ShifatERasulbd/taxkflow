<?php

namespace Tests\Unit\Services\AiAssistant;

use App\Services\AiAssistant\WebAnalysis;
use App\Services\AiAssistant\WebQuestion;
use PHPUnit\Framework\TestCase;

/** How web findings are read and checked before anything is answered from them (pages as Wikipedia gives them) */
final class WebAnalysisTest extends TestCase
{
    private const HTM_LIST = "HTM may refer to:\n\n\n== Computing ==\n.htm or .html, file extension for HTML\nHierarchical temporal memory, a machine learning model\n"
        ."Hierarchical triangular mesh, a compact spherical location encoding method\n\n\n== Other uses ==\nHeld to maturity, an accounting term\n"
        ."HTM Personenvervoer, The Hague, Netherlands, public transport company\n\n== See also ==\nHTML";

    private static function page(string $title, string $summary, bool $list = false, string $text = ''): array
    {
        return ['title' => $title, 'description' => '', 'summary' => $summary, 'url' => 'https://en.wikipedia.org/wiki/'.str_replace(' ', '_', $title), 'disambiguation' => $list, 'text' => $text];
    }

    private static function htm(): array
    {
        $question = WebQuestion::parse('what is the full meaning of HTM');
        $pages = [
            self::page('HTM', 'HTM may refer to:', true, self::HTM_LIST),
            self::page('HTMS Chakri Naruebet', 'HTMS Chakri Naruebet is an aircraft carrier of the Royal Thai Navy.'),
            self::page('HTML', 'Hypertext Markup Language (HTML) is the standard markup language for documents designed to be displayed in a web browser.'),
            self::page('Full employment', 'Full employment is a situation in which there is no cyclical or deficient-demand unemployment.'),
            self::page('Hierarchical temporal memory', 'Hierarchical temporal memory (HTM) is a biologically constrained machine intelligence technology developed by Numenta. It was described in 2004.'),
        ];

        return ['question' => $question, 'queries' => ['HTM']] + WebAnalysis::analyze($question, $pages);
    }

    public function test_pages_that_do_not_name_the_abbreviation_exactly_are_left_out(): void
    {
        $research = self::htm();
        $scores = array_column($research['sources'], 'score', 'title');
        // The results once shown for "full meaning of HTM": a ship, a flower and Full employment
        $this->assertSame(0.0, $scores['HTMS Chakri Naruebet']);
        $this->assertSame(0.0, $scores['HTML']);
        $this->assertSame(0.0, $scores['Full employment']);
        $this->assertGreaterThanOrEqual(WebAnalysis::RELEVANT, $scores['Hierarchical temporal memory']);
        $this->assertSame(WebAnalysis::HIGH, $research['confidence']);
    }

    public function test_a_list_of_pages_of_the_same_name_gives_the_meanings(): void
    {
        $meanings = self::htm()['meanings'];
        $this->assertSame('.htm or .html', $meanings[0]['name']);
        $this->assertSame('file extension for HTML', $meanings[0]['about']);
        $this->assertContains('Held to maturity', array_column($meanings, 'name'));
        // "See also" is not a meaning
        $this->assertNotContains('HTML', array_column($meanings, 'name'));
    }

    public function test_the_summary_lists_the_meanings_with_their_source(): void
    {
        $summary = WebAnalysis::summary(self::htm());
        $this->assertStringStartsWith('"HTM" can stand for several things [1]:', $summary);
        $this->assertStringContainsString('• Hierarchical temporal memory – a machine learning model', $summary);
        $this->assertStringNotContainsString('Full employment', $summary);
    }

    public function test_an_answer_that_picks_one_meaning_of_several_is_not_used(): void
    {
        $check = WebAnalysis::check('HTM stands for Hierarchical Temporal Memory, a machine learning model [1].', self::htm(), 'what is the full meaning of HTM');
        $this->assertFalse($check['ok']);

        $list = "HTM can stand for several things:\n- .htm or .html: file extension for HTML\n- Hierarchical temporal memory [1]\n- Held to maturity: an accounting term";
        $check = WebAnalysis::check($list."\n\nSources:\n- https://example.com", self::htm(), 'what is the full meaning of HTM');
        $this->assertTrue($check['ok']);
        $this->assertSame([1], $check['cited']);
        // The model's own sources list is replaced by the checked one
        $this->assertStringNotContainsString('example.com', $check['text']);
    }

    public function test_answers_that_do_not_hold_up(): void
    {
        $question = WebQuestion::parse('who is Rabindranath Tagore');
        $research = ['question' => $question, 'queries' => ['Rabindranath Tagore']] + WebAnalysis::analyze($question, [
            self::page('Rabindranath Tagore', 'Rabindranath Tagore (7 May 1861 – 7 August 1941) was a Bengali polymath. In 1913 he won the Nobel Prize in Literature.'),
        ]);

        // A number no source has
        $this->assertFalse(WebAnalysis::check('Rabindranath Tagore won the Nobel Prize in 1920 [1].', $research, 'who is Rabindranath Tagore')['ok']);
        // Talking about itself instead of the question (the Bengali reply once kept as an "approved answer")
        $this->assertFalse(WebAnalysis::check('আমি একটি টাস্ক ব্যবস্থাপনা ওয়েব অ্যাপের একটি এইচটিএম অ্যাসিস্টেন্ট।', $research, 'তুমি কে?')['ok']);
        // Saying the sources don't answer when they clearly do
        $this->assertFalse(WebAnalysis::check('The notes do not mention who Rabindranath Tagore is.', $research, 'who is Rabindranath Tagore')['ok']);

        $good = WebAnalysis::check('Rabindranath Tagore was a Bengali polymath who won the Nobel Prize in Literature in 1913 [1].', $research, 'who is Rabindranath Tagore');
        $this->assertTrue($good['ok']);
        $this->assertSame([1], $good['cited']);
        // Bengali digits are the same numbers
        $this->assertTrue(WebAnalysis::check('রবীন্দ্রনাথ ঠাকুর ১৯১৩ সালে নোবেল পুরস্কার পান [1]।', $research, 'রবীন্দ্রনাথ ঠাকুর কে?')['ok']);
    }

    public function test_pages_that_add_nothing_are_not_read(): void
    {
        $question = WebQuestion::parse('who is Rabindranath Tagore');
        $analysis = WebAnalysis::analyze($question, [
            self::page('Rabindranath Tagore', 'Rabindranath Tagore was a Bengali polymath.'),
            self::page('Stories by Rabindranath Tagore', 'Stories by Rabindranath Tagore is a 2015 Indian Hindi-language television series.'),
        ]);
        $this->assertSame(['Rabindranath Tagore'], array_column($analysis['relevant'], 'title'));
    }

    public function test_pronunciations_and_native_spellings_are_left_out_of_facts(): void
    {
        $this->assertSame(
            'Dhaka, formerly spelled as Dacca, is the capital and largest city of Bangladesh.',
            WebAnalysis::readable('Dhaka ( DAH-kə or DAK-ə; Bengali: ঢাকা, romanized: Ḍhākā, pronounced [ˈɖʱaka] ), formerly spelled as Dacca, is the capital and largest city of Bangladesh.'),
        );
        $this->assertSame(
            'Rabindranath Tagore (7 May 1861 – 7 August 1941) was a Bengali polymath.',
            WebAnalysis::readable('Rabindranath Tagore (Bengali: [ˈrobind̪ɾonat̪ʰ ˈʈʰakuɾ] ; 7 May 1861 – 7 August 1941) was a Bengali polymath.'),
        );
    }

    public function test_nothing_relevant_means_no_confidence(): void
    {
        $question = WebQuestion::parse('what is the full meaning of HTM');
        $analysis = WebAnalysis::analyze($question, [self::page('Full employment', 'Full employment is a situation with no unemployment.')]);
        $this->assertSame([], $analysis['relevant']);
        $this->assertSame(WebAnalysis::NONE, $analysis['confidence']);
    }
}
