<?php

namespace Tests\Unit\Services\AiAssistant;

use App\Services\AiAssistant\ImageRequest;
use PHPUnit\Framework\TestCase;

final class ImageRequestTest extends TestCase
{
    public function test_instruction_reference_without_an_image_subject_asks_what_to_draw(): void
    {
        $request = ImageRequest::parse('can you create image as i instruct you', false);

        $this->assertNotNull($request);
        $this->assertSame(ImageRequest::ASK, $request['mode']);
        $this->assertSame('', $request['text']);
    }

    public function test_conditional_instruction_without_an_image_subject_asks_what_to_draw(): void
    {
        $request = ImageRequest::parse('can you make a image if i instruct you', false);

        $this->assertNotNull($request);
        $this->assertSame(ImageRequest::ASK, $request['mode']);
        $this->assertSame('', $request['text']);
    }

    public function test_conditional_guidance_without_an_image_subject_asks_what_to_draw(): void
    {
        $request = ImageRequest::parse('can you make a image if i guided you?', false);

        $this->assertNotNull($request);
        $this->assertSame(ImageRequest::ASK, $request['mode']);
        $this->assertSame('', $request['text']);
    }

    public function test_image_description_is_still_classified_as_create(): void
    {
        $request = ImageRequest::parse('can you create an image of a red bicycle', false);

        $this->assertNotNull($request);
        $this->assertSame(ImageRequest::CREATE, $request['mode']);
        $this->assertSame('a red bicycle', $request['text']);
    }
}
