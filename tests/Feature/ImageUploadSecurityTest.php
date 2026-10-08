<?php

namespace Tests\Feature;

use App\Filament\Pages\CompositionEditor;
use App\Filament\Resources\Contents\Pages\CreateContent;
use App\Models\Content;
use App\Models\User;
use App\Rules\DisplayImage;
use App\Support\Preview\ImageRasterizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ImageUploadSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->actingAs(User::factory()->create());
    }

    /**
     * @return array<string, array{UploadedFile}>
     */
    public static function acceptedPictures(): array
    {
        return [
            'png' => [UploadedFile::fake()->image('a.png', 64, 32)],
            'jpeg' => [UploadedFile::fake()->image('a.jpg', 64, 32)],
            'gif' => [UploadedFile::fake()->image('a.gif', 64, 32)],
            'webp' => [UploadedFile::fake()->image('a.webp', 64, 32)],
            'at the side limit' => [UploadedFile::fake()->image('a.png', ImageRasterizer::MaxSide, 10)],
            'at the area limit' => [UploadedFile::fake()->image('a.png', 2000, 2000)],
        ];
    }

    #[Test]
    #[DataProvider('acceptedPictures')]
    public function an_ordinary_picture_is_accepted(UploadedFile $file): void
    {
        $this->assertTrue(DisplayImage::accepts($file));
    }

    /**
     * @return array<string, array{callable(): UploadedFile}>
     */
    public static function refusedFiles(): array
    {
        return [
            'too wide' => [fn () => UploadedFile::fake()->image('a.png', ImageRasterizer::MaxSide + 1, 10)],
            'too tall' => [fn () => UploadedFile::fake()->image('a.png', 10, ImageRasterizer::MaxSide + 1)],
            'too many pixels' => [fn () => UploadedFile::fake()->image('a.png', 2048, 2048)],
            'text named png' => [fn () => UploadedFile::fake()->createWithContent('a.png', 'just some text')],
            'php named png' => [fn () => UploadedFile::fake()->createWithContent('a.png', '<?php echo system($_GET["c"]);')],
            'svg' => [fn () => UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
            'svg named png' => [fn () => UploadedFile::fake()->createWithContent('a.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
            'empty' => [fn () => UploadedFile::fake()->createWithContent('a.png', '')],
            'bmp' => [fn () => UploadedFile::fake()->createWithContent('a.png', self::bmp())],
            'over 2 MB' => [fn () => UploadedFile::fake()->createWithContent('a.png', self::pngWithPadding(2 * 1024 * 1024 + 10))],
        ];
    }

    /**
     * @param  callable(): UploadedFile  $file
     */
    #[Test]
    #[DataProvider('refusedFiles')]
    public function a_dangerous_or_oversized_file_is_refused(callable $file): void
    {
        $this->assertFalse(DisplayImage::accepts($file()));
    }

    #[Test]
    public function something_that_is_not_a_file_is_refused(): void
    {
        $this->assertFalse(DisplayImage::accepts('display-images/a.png'));
        $this->assertFalse(DisplayImage::accepts(null));
    }

    #[Test]
    public function the_rasterizer_refuses_a_picture_too_big_to_decode_even_if_it_is_already_stored(): void
    {
        $disk = Storage::disk('local');
        $disk->put('display-images/big.png', UploadedFile::fake()->image('big.png', 2048, 2048)->getContent());
        $disk->put('display-images/side.png', UploadedFile::fake()->image('side.png', ImageRasterizer::MaxSide + 1, 4)->getContent());
        $disk->put('display-images/ok.png', self::coloredPng(40, 40));

        $rasterizer = app(ImageRasterizer::class);

        $this->assertNull($rasterizer->pixels('display-images/big.png', 64, 32, 'fill'));
        $this->assertNull($rasterizer->pixels('display-images/side.png', 64, 32, 'fill'));
        $this->assertNotNull($rasterizer->pixels('display-images/ok.png', 64, 32, 'fill'));
    }

    #[Test]
    public function the_content_form_refuses_a_picture_that_is_too_big(): void
    {
        Livewire::test(CreateContent::class)
            ->fillForm([
                'name' => 'Bombe',
                'preset' => 'picture',
                'enabled' => true,
                'parameters.path' => [UploadedFile::fake()->image('bomb.png', 2048, 2048)],
                'parameters.fit' => 'fill',
            ])
            ->call('create')
            ->assertHasFormErrors();

        $this->assertSame(0, Content::query()->where('name', 'Bombe')->count());
        $this->assertSame([], Storage::disk('local')->allFiles('display-images'));
    }

    #[Test]
    public function the_content_form_refuses_a_text_file_disguised_as_a_picture(): void
    {
        Livewire::test(CreateContent::class)
            ->fillForm([
                'name' => 'Faux',
                'preset' => 'picture',
                'enabled' => true,
                'parameters.path' => [UploadedFile::fake()->createWithContent('faux.png', '<?php phpinfo();')],
                'parameters.fit' => 'fill',
            ])
            ->call('create')
            ->assertHasFormErrors();

        $this->assertSame(0, Content::query()->where('name', 'Faux')->count());
    }

    #[Test]
    public function the_composition_editor_stores_a_picture_under_a_generated_name_whatever_the_client_called_it(): void
    {
        $component = Livewire::test(CompositionEditor::class)
            ->set('imageUpload', UploadedFile::fake()->image('../../evil.png', 30, 30));

        $path = $component->instance()->storeImage();

        $this->assertIsString($path);
        $this->assertMatchesRegularExpression('#^display-images/[A-Za-z0-9]+\.(png|jpg|jpeg)$#', $path);
        Storage::disk('local')->assertExists($path);
    }

    #[Test]
    public function the_composition_editor_refuses_a_picture_that_is_too_big_and_stores_nothing(): void
    {
        $component = Livewire::test(CompositionEditor::class)
            ->set('imageUpload', UploadedFile::fake()->image('bomb.png', 2048, 2048));

        $this->assertNull($component->instance()->storeImage());
        $this->assertSame([], Storage::disk('local')->allFiles('display-images'));
    }

    #[Test]
    public function the_composition_editor_refuses_a_disguised_script(): void
    {
        $component = Livewire::test(CompositionEditor::class)
            ->set('imageUpload', UploadedFile::fake()->createWithContent('a.png', '<?php system($_GET[0]);'));

        $this->assertNull($component->instance()->storeImage());
        $this->assertSame([], Storage::disk('local')->allFiles('display-images'));
    }

    private static function coloredPng(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, 0xFF8800);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private static function bmp(): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagebmp($image);

        return (string) ob_get_clean();
    }

    private static function pngWithPadding(int $bytes): string
    {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($image);

        return str_pad((string) ob_get_clean(), $bytes, "\0");
    }
}
