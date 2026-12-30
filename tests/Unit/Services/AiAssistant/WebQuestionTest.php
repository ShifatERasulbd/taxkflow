<?php

namespace Tests\Unit\Services\AiAssistant;

use App\Services\AiAssistant\WebQuestion;
use PHPUnit\Framework\TestCase;

/** How a general question is read before it is searched */
final class WebQuestionTest extends TestCase
{
    public function test_an_abbreviation_asked_about_is_the_subject_as_written(): void
    {
        foreach (['what is the full meaning of HTM', 'what is the full form of htm?', 'HTM full form', 'what is HTM?'] as $question) {
            $read = WebQuestion::parse($question);
            $this->assertSame(WebQuestion::ACRONYM, $read['kind'], $question);
            $this->assertSame('HTM', $read['subject'], $question);
            $this->assertSame(['HTM'], $read['abbreviations'], $question);
        }
        $this->assertSame('NASA', WebQuestion::parse('what does NASA stand for?')['subject']);
    }

    public function test_full_meaning_is_never_what_is_searched(): void
    {
        // "full" once matched "Full employment" while "HTM" (three letters) was ignored
        $this->assertSame(['htm'], WebQuestion::parse('what is the full meaning of HTM')['keywords']);
    }

    public function test_kinds_and_subjects(): void
    {
        $this->assertSame(['definition', 'jamdani'], array_values(array_intersect_key(WebQuestion::parse('what is jamdani?'), ['kind' => 1, 'subject' => 1])));
        $this->assertSame(WebQuestion::PERSON, WebQuestion::parse('who is Rabindranath Tagore')['kind']);
        $this->assertSame('Rabindranath Tagore', WebQuestion::parse('who is Rabindranath Tagore')['subject']);
        $this->assertSame(WebQuestion::DEFINITION, WebQuestion::parse('do you know what is femdom')['kind']);
        $this->assertSame('serendipity', WebQuestion::parse('what does serendipity mean')['subject']);
    }

    public function test_a_long_question_must_be_about_the_names_in_it(): void
    {
        $read = WebQuestion::parse('how many people live in Dhaka?');
        $this->assertSame(['dhaka'], $read['terms']);
        $this->assertContains('people', $read['keywords']);
        // A Roman numeral after a name is part of it, not an abbreviation a page must name
        $this->assertSame([], WebQuestion::parse('when did World War II end?')['abbreviations']);
    }

    public function test_a_pronoun_names_nothing_to_search(): void
    {
        $this->assertSame('', WebQuestion::parse('what does it stand for')['subject']);
    }

    public function test_questions_about_the_assistant_itself(): void
    {
        foreach (['who are you', 'what is your name?', 'are you a bot', 'তুমি কে?', 'আপনি কে', 'তোমার নাম কি'] as $question) {
            $this->assertTrue(WebQuestion::aboutAssistant($question), $question);
        }
        foreach (['who is Rabindranath Tagore', 'what is the full meaning of HTM', 'তুমি কি জানো জামদানি কি?'] as $question) {
            $this->assertFalse(WebQuestion::aboutAssistant($question), $question);
        }
    }

    public function test_another_script_is_planned_by_the_model(): void
    {
        $this->assertFalse(WebQuestion::parse('এইচটিএম অ্যাসিস্টেন্ট মানে কি')['latin']);
        $this->assertTrue(WebQuestion::parse('what is jamdani?')['latin']);
        $this->assertSame('HTM', WebQuestion::latinWords('HTM মানে কি?'));
    }

    public function test_a_plan_from_the_model_has_the_same_shape(): void
    {
        $read = WebQuestion::fromPlan('এইচটিএম মানে কি?', 'htm', WebQuestion::ACRONYM);
        $this->assertSame('HTM', $read['subject']);
        $this->assertSame(['HTM'], $read['abbreviations']);
        $this->assertFalse($read['latin']);
    }
}
