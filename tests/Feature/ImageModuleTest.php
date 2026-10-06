<?php

namespace Tests\Feature;

use App\Filament\Resources\Contents\Pages\CreateContent;
use App\Filament\Resources\Contents\Pages\EditContent;
use App\Models\Content;
use App\Models\User;
use App\Support\Modules\ContentModuleFormState;
use App\Support\Modules\ContentModuleSync;
use App\Support\Preview\ImageRasterizer;
use App\Support\Preview\PanelPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ImageModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    #[Test]
    public function a_wide_image_fills_the_panel_and_keeps_its_colors(): void
    {
        $this->store('wide.png', $this->png(128, 64, [[0, 0, 64, 64, [255, 0, 0]], [64, 0, 64, 64, [0, 0, 255]]]));

        $pixels = $this->grid(app(ImageRasterizer::class)->pixels('wide.png', 64, 32, 'contain'));

        $this->assertCount(64 * 32, $pixels);
        $this->assertSame('#FF0000', $pixels['5,10']);
        $this->assertSame('#0000FF', $pixels['58,10']);
    }

    #[Test]
    public function contain_keeps_the_ratio_and_centers_the_image(): void
    {
        $this->store('square.png', $this->png(40, 40, [[0, 0, 40, 40, [0, 255, 0]]]));

        $pixels = $this->grid(app(ImageRasterizer::class)->pixels('square.png', 64, 32, 'contain'));

        $this->assertCount(32 * 32, $pixels);
        $this->assertArrayNotHasKey('5,10', $pixels);
        $this->assertArrayNotHasKey('60,10', $pixels);
        $this->assertSame('#00FF00', $pixels['16,0']);
        $this->assertSame('#00FF00', $pixels['47,31']);
    }

    #[Test]
    public function cover_fills_the_box_and_crops_the_overflow(): void
    {
        // A tall image: top third red, middle blue, bottom third green. Covering a wide box keeps the middle.
        $this->store('tall.png', $this->png(32, 96, [[0, 0, 32, 32, [255, 0, 0]], [0, 32, 32, 32, [0, 0, 255]], [0, 64, 32, 32, [0, 255, 0]]]));

        $pixels = $this->grid(app(ImageRasterizer::class)->pixels('tall.png', 64, 32, 'cover'));

        $this->assertCount(64 * 32, $pixels);
        $this->assertSame('#0000FF', $pixels['32,16']);
        $this->assertSame('#0000FF', $pixels['0,0']);
    }

    #[Test]
    public function fill_stretches_the_image_and_none_keeps_the_real_size_centered(): void
    {
        $this->store('small.png', $this->png(10, 10, [[0, 0, 10, 10, [255, 255, 255]]]));
        $rasterizer = app(ImageRasterizer::class);

        $this->assertCount(64 * 32, $rasterizer->pixels('small.png', 64, 32, 'fill'));

        $none = $this->grid($rasterizer->pixels('small.png', 64, 32, 'none'));
        $this->assertCount(100, $none);
        $this->assertArrayHasKey('27,11', $none);
        $this->assertArrayHasKey('36,20', $none);
    }

    #[Test]
    public function a_transparent_area_stays_unlit_and_black_pixels_are_left_out(): void
    {
        $image = imagecreatetruecolor(8, 8);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 0, 0, 127));
        imagefilledrectangle($image, 0, 0, 3, 7, imagecolorallocatealpha($image, 255, 0, 0, 0));
        ob_start();
        imagepng($image);
        $this->store('alpha.png', (string) ob_get_clean());

        $pixels = $this->grid(app(ImageRasterizer::class)->pixels('alpha.png', 8, 8, 'fill'));

        $this->assertCount(32, $pixels);
        $this->assertSame('#FF0000', $pixels['1,1']);
        $this->assertArrayNotHasKey('6,1', $pixels);
    }

    #[Test]
    public function an_unreadable_file_gives_nothing(): void
    {
        $rasterizer = app(ImageRasterizer::class);
        $this->store('notes.txt', 'not an image');

        $this->assertNull($rasterizer->pixels('missing.png', 64, 32, 'contain'));
        $this->assertNull($rasterizer->pixels('notes.txt', 64, 32, 'contain'));
        $this->assertNull($rasterizer->pixels('../.env', 64, 32, 'contain'));
        $this->assertNull($rasterizer->pixels('/etc/passwd', 64, 32, 'contain'));
        $this->assertNull($rasterizer->pixels('', 64, 32, 'contain'));
    }

    #[Test]
    public function an_oversized_image_is_refused(): void
    {
        $this->store('huge.png', $this->png(4097, 4, [[0, 0, 4097, 4, [255, 255, 255]]]));

        $this->assertNull(app(ImageRasterizer::class)->pixels('huge.png', 64, 32, 'contain'));
    }

    #[Test]
    public function a_replaced_file_is_converted_again(): void
    {
        $rasterizer = app(ImageRasterizer::class);
        $this->store('logo.png', $this->png(20, 10, [[0, 0, 20, 10, [255, 0, 0]]]));
        $first = $rasterizer->pixels('logo.png', 64, 32, 'fill');

        $this->store('logo.png', $this->png(21, 10, [[0, 0, 21, 10, [0, 255, 0]]]));
        $second = $rasterizer->pixels('logo.png', 64, 32, 'fill');

        $this->assertSame('#FF0000', $first[0][2]);
        $this->assertSame('#00FF00', $second[0][2]);
    }

    #[Test]
    public function an_image_content_shows_the_converted_picture_and_falls_back_to_a_frame(): void
    {
        $this->store('logo.png', $this->png(64, 32, [[0, 0, 64, 32, [255, 0, 0]]]));
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(), 'image', ['path' => 'logo.png', 'fit' => 'fill']);

        $buffer = app(PanelPreview::class)->renderContent($content->fresh());

        $this->assertCount(64 * 32, $buffer->litPixels());
        $this->assertSame('#FF0000', $buffer->get(32, 16));

        $missing = app(ContentModuleSync::class)->sync(Content::factory()->create(), 'image', ['path' => 'gone.png']);
        $frame = app(PanelPreview::class)->renderContent($missing->fresh());

        $this->assertNotEmpty($frame->litPixels());
        $this->assertLessThan(64 * 32, count($frame->litPixels()));
        $this->assertNotNull($frame->get(0, 0));
    }

    #[Test]
    public function without_a_picture_the_module_keeps_its_small_frame(): void
    {
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(), 'image', []);

        $this->assertSame(48, $content->fresh()->elements->sole()->width);
        $this->assertNull(app(PanelPreview::class)->renderContent($content->fresh())->get(0, 0));
    }

    #[Test]
    public function an_image_can_be_uploaded_from_the_content_form(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateContent::class)
            ->fillForm([
                'name' => 'Logo',
                'preset' => 'picture',
                'enabled' => true,
                'parameters.path' => [UploadedFile::fake()->image('logo.png', 64, 32)],
                'parameters.fit' => 'fill',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $content = Content::query()->where('name', 'Logo')->sole();
        $path = $content->moduleSettings()->parameters['path'];

        $this->assertIsString($path);
        $this->assertStringStartsWith('display-images/', $path);
        Storage::disk('local')->assertExists($path);
        $this->assertGreaterThan(100, count(app(PanelPreview::class)->renderContent($content)->litPixels()));

        Livewire::test(EditContent::class, ['record' => $content->getRouteKey()])->assertHasNoFormErrors();
    }

    #[Test]
    public function an_image_saved_before_the_rotation_existed_still_shows_its_settings(): void
    {
        $this->actingAs(User::factory()->create());
        $content = app(ContentModuleSync::class)->sync(Content::factory()->create(), 'image', ['path' => 'display-images/old.png', 'fit' => 'contain']);
        $content->update(['settings' => ['module' => 'image', 'parameters' => ['fit' => 'contain', 'path' => 'display-images/old.png', 'color' => '#FFFFFF']]]);

        Storage::disk('local')->put('display-images/old.png', UploadedFile::fake()->image('old.png', 64, 32)->getContent());

        Livewire::test(EditContent::class, ['record' => $content->getRouteKey()])
            ->assertSee('Ajustement')->assertSee('Couleur du cadre')->assertSee('Pivoter vers la gauche')
            ->assertFormSet(['preset' => 'picture', 'module' => 'image', 'parameters.fit' => 'contain'])
            ->assertFormFieldExists('parameters.fit')
            ->assertFormFieldExists('parameters.rotation')
            ->assertFormFieldExists('parameters.path');
    }

    #[Test]
    public function the_form_keeps_only_the_path_of_a_stored_file(): void
    {
        $formState = app(ContentModuleFormState::class);

        $stored = $formState->resolve('picture', null, ['path' => ['abc' => 'display-images/x.png']]);
        $pending = $formState->resolve('picture', null, ['path' => ['abc' => new \stdClass]]);

        $this->assertSame('display-images/x.png', $stored['parameters']['path']);
        $this->assertNull($pending['parameters']['path']);
    }

    private function store(string $path, string $contents): void
    {
        Storage::disk('local')->put($path, $contents);
    }

    /**
     * @param  list<array{0: int, 1: int, 2: int, 3: int, 4: array{0: int, 1: int, 2: int}}>  $rectangles  x, y, width, height, rgb.
     */
    private function png(int $width, int $height, array $rectangles): string
    {
        $image = imagecreatetruecolor($width, $height);

        foreach ($rectangles as [$x, $y, $w, $h, $rgb]) {
            imagefilledrectangle($image, $x, $y, $x + $w - 1, $y + $h - 1, imagecolorallocate($image, ...$rgb));
        }

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * @param  list<array{0: int, 1: int, 2: string}>|null  $pixels
     * @return array<string, string>
     */
    private function grid(?array $pixels): array
    {
        $this->assertNotNull($pixels);

        $grid = [];

        foreach ($pixels as [$x, $y, $color]) {
            $grid["{$x},{$y}"] = $color;
        }

        return $grid;
    }
}
