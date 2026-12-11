<?php

namespace Tests\Unit\Catalog;

use App\Infrastructure\Catalog\Support\ProductImageVariantGenerator;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManagerStatic as Image;
use Tests\TestCase;

final class ProductImageVariantGeneratorTest extends TestCase
{
    public function test_variant_path_uses_suffix_and_webp(): void
    {
        $generator = new ProductImageVariantGenerator();

        $this->assertSame(
            'products/12/photo_w240.webp',
            $generator->variantPath('products/12/photo.jpg', 'thumb'),
        );
        $this->assertSame(
            'products/12/photo_w640.webp',
            $generator->variantPath('products/12/photo.png', 'medium'),
        );
    }

    public function test_generate_writes_thumb_and_medium(): void
    {
        Storage::fake('public');

        $original = 'products/7/sample.jpg';
        $img = Image::canvas(1200, 800, '#336699');
        Storage::disk('public')->put($original, (string) $img->encode('jpg', 90));

        $generator = new ProductImageVariantGenerator();
        $result = $generator->generate('public', $original, force: true);

        $this->assertSame('products/7/sample_w240.webp', $result['thumb']);
        $this->assertSame('products/7/sample_w640.webp', $result['medium']);
        Storage::disk('public')->assertExists($result['thumb']);
        Storage::disk('public')->assertExists($result['medium']);
    }
}
