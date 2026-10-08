<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Content;
use App\Models\ContentElement;
use App\Models\User;
use App\Support\Filament\InitialsAvatarProvider;
use App\Support\Preview\PanelPreview;
use App\Support\Preview\PixelBuffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function pages(): array
    {
        return [
            'login page' => ['/admin/login'],
            'redirect' => ['/'],
            'api' => ['/api/alerts'],
            '404' => ['/nothing-here'],
        ];
    }

    #[Test]
    #[DataProvider('pages')]
    public function every_response_carries_the_security_headers(string $url): void
    {
        $response = $this->get($url);

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'same-origin');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));
        $response->assertHeaderMissing('X-Powered-By');
    }

    #[Test]
    public function the_content_security_policy_only_trusts_the_app_itself(): void
    {
        $policy = $this->get('/admin/login')->headers->get('Content-Security-Policy');

        foreach (["default-src 'self'", "object-src 'none'", "frame-src 'none'", "frame-ancestors 'self'", "base-uri 'self'", "form-action 'self'", "connect-src 'self'"] as $directive) {
            $this->assertStringContainsString($directive, $policy);
        }

        $this->assertStringNotContainsString('http:', $policy);
        $this->assertStringNotContainsString('https:', $policy);
        $this->assertStringNotContainsString('*', $policy);
    }

    #[Test]
    public function the_admin_pages_load_nothing_from_another_site(): void
    {
        $html = $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertOk()->getContent();

        preg_match_all('#(?:src|href)="(https?://[^"/]+)#i', $html, $matches);
        $hosts = array_unique(array_filter($matches[1], fn (string $origin): bool => ! str_starts_with($origin, 'http://localhost')));

        $this->assertSame([], array_values($hosts), 'The admin loads an external resource that the Content-Security-Policy would block.');
        $this->assertStringNotContainsString('ui-avatars.com', $html);
    }

    #[Test]
    public function the_avatar_is_drawn_locally_and_escapes_the_name(): void
    {
        $user = User::factory()->make(['name' => 'Ada <script>alert(1)</script> Lovelace']);
        $uri = (new InitialsAvatarProvider)->get($user);

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $uri);
        $svg = base64_decode(substr($uri, strlen('data:image/svg+xml;base64,')));
        $this->assertStringNotContainsString('<script', $svg);
        $this->assertStringContainsString('>A&lt;</text>', $svg, 'the second initial is escaped, not interpreted');
    }

    #[Test]
    public function hsts_is_only_sent_over_https(): void
    {
        $this->get('/admin/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/admin/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    #[Test]
    public function the_policy_can_be_reported_instead_of_enforced_or_switched_off(): void
    {
        config(['security.csp' => 'report-only']);
        $this->get('/admin/login')->assertHeaderMissing('Content-Security-Policy')->assertHeader('Content-Security-Policy-Report-Only', SecurityHeaders::Policy);

        config(['security.csp' => 'off']);
        $this->get('/admin/login')->assertHeaderMissing('Content-Security-Policy')->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    #[Test]
    public function all_the_headers_can_be_switched_off(): void
    {
        config(['security.headers' => false]);

        $this->get('/admin/login')->assertHeaderMissing('X-Frame-Options')->assertHeaderMissing('Content-Security-Policy');
    }

    // --- The SVG the previews inject without escaping ---

    /**
     * @return array<string, array{string}>
     */
    public static function hostileColors(): array
    {
        return [
            'attribute break' => ['"/><script>alert(1)</script><rect fill="'],
            'event handler' => ['#FF0000" onload="alert(1)'],
            'url' => ['url(javascript:alert(1))'],
            'entity' => ['&#x22;onload=alert(1)'],
            'style' => ['red;}</style><script>'],
            'long hex' => ['#FF0000FF00'],
            'empty' => [''],
        ];
    }

    #[Test]
    #[DataProvider('hostileColors')]
    public function a_hostile_colour_never_reaches_the_svg(string $color): void
    {
        $buffer = new PixelBuffer(4, 4);
        $buffer->set(1, 1, $color);
        $buffer->set(2, 2, '#00ff00');

        $this->assertOnlyRectsAndHexFills($buffer->toSvg());
    }

    #[Test]
    public function text_typed_by_an_administrator_is_drawn_as_pixels_never_as_markup(): void
    {
        $content = Content::factory()->create();
        ContentElement::factory()->create([
            'content_id' => $content->id,
            'element_type' => 'text',
            'data' => ['text' => '<script>alert(1)</script><img src=x onerror=alert(1)>"\'&'],
            'position_x' => 0,
            'position_y' => 0,
            'width' => 64,
            'height' => 32,
            'color' => '#FFFFFF',
        ]);

        $svg = app(PanelPreview::class)->renderContent($content->fresh())->toSvg(256, 128);

        $this->assertOnlyRectsAndHexFills($svg);
        $this->assertStringNotContainsString('script', $svg);
        $this->assertStringContainsString('<rect x=', $svg, 'the text was drawn');
    }

    private function assertOnlyRectsAndHexFills(string $svg): void
    {
        $this->assertMatchesRegularExpression('#^<svg xmlns="http://www\.w3\.org/2000/svg" viewBox="0 0 \d+ \d+" width="\d+" height="\d+" shape-rendering="crispEdges">(<rect( x="\d+" y="\d+")?( width="\d+" height="\d+")? fill="\#[0-9A-Fa-f]{6}"/>)*</svg>$#', $svg);
    }
}
