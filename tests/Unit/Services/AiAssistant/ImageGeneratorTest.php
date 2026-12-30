<?php

namespace Tests\Unit\Services\AiAssistant;

use App\Services\AiAssistant\ImageGenerationException;
use App\Services\AiAssistant\ImageGenerator;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\TestCase;

final class ImageGeneratorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $app = require dirname(__DIR__, 4).DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
        $app->make(Kernel::class)->bootstrap();
        Facade::setFacadeApplication($app);
        config(['services.image_engine.enabled' => true]);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);

        parent::tearDown();
    }

    public function test_unreachable_local_engine_is_reported_instead_of_falling_back(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        try {
            (new ImageGenerator())->submit('a red bicycle', 512, 512, 42);
            $this->fail('An unavailable local image engine should not silently fall back.');
        } catch (ImageGenerationException $exception) {
            $this->assertSame(503, $exception->status);
            $this->assertStringContainsString('could not be reached', $exception->getMessage());
        }
    }

    public function test_engine_validation_errors_are_shown_to_the_user(): void
    {
        Http::fake(['*' => Http::response(['detail' => 'Image aspect ratio cannot exceed 4:1.'], 422)]);

        try {
            (new ImageGenerator())->submit('a red bicycle', 512, 512, 42);
            $this->fail('An invalid image request should be reported.');
        } catch (ImageGenerationException $exception) {
            $this->assertSame(422, $exception->status);
            $this->assertSame('Image aspect ratio cannot exceed 4:1.', $exception->getMessage());
        }
    }
}
