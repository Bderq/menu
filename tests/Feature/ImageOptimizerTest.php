<?php

namespace Tests\Feature;

use App\Support\ImageOptimizer;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Tests\TestCase;

class ImageOptimizerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
    }

    /** A textured JPEG (smooth gradient + speckle): compresses poorly, like a real photo. */
    private function upload(int $width = 800, int $height = 1100): TemporaryUploadedFile
    {
        $image = imagecreatetruecolor($width, $height);

        for ($y = 0; $y < $height; $y++) {
            imageline($image, 0, $y, $width, $y, imagecolorallocate($image, 20, (int) ($y / $height * 120), 160));
        }
        mt_srand(7);
        for ($i = 0; $i < $width * $height / 6; $i++) {
            imagesetpixel($image, mt_rand(0, $width - 1), mt_rand(0, $height - 1), imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }

        $path = FileUploadConfiguration::path('photo.jpg');
        Storage::disk('local')->makeDirectory(dirname($path));
        imagejpeg($image, Storage::disk('local')->path($path), 95);

        return new TemporaryUploadedFile('photo.jpg', 'local');
    }

    public function test_image_wider_than_target_is_scaled_down_and_original_is_kept(): void
    {
        $path = ImageOptimizer::store($this->upload(), 'posters', 'p', targetWidth: 400);

        $this->assertSame('posters/p.webp', $path);
        $this->assertSame(400, getimagesize(Storage::disk('public')->path($path))[0]);
        $this->assertCount(1, Storage::disk('public')->files('posters/originals'));
    }

    public function test_size_budget_steps_quality_down_until_the_file_fits(): void
    {
        $plain = ImageOptimizer::store($this->upload(), 'posters', 'plain', targetWidth: 600);
        $plainBytes = Storage::disk('public')->size($plain);

        $budgetKb = (int) floor($plainBytes / 1024 * 0.8);
        $fitted = ImageOptimizer::store($this->upload(), 'posters', 'fitted', targetWidth: 600, maxKb: $budgetKb);

        $this->assertLessThanOrEqual($budgetKb * 1024, Storage::disk('public')->size($fitted));
        $this->assertLessThan($plainBytes, Storage::disk('public')->size($fitted));
    }

    public function test_impossible_budget_stops_at_the_quality_floor_instead_of_looping(): void
    {
        $path = ImageOptimizer::store($this->upload(), 'posters', 'floor', targetWidth: 600, maxKb: 1);

        $this->assertFileExists(Storage::disk('public')->path($path));
        $this->assertGreaterThan(1024, Storage::disk('public')->size($path));
    }
}
