<?php

namespace Tests\Unit\Support\Display;

use App\Models\Content;
use App\Support\ContentType;
use App\Support\Display\DisplayPayload;
use App\Support\Preview\PixelBuffer;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DisplayPayloadTest extends TestCase
{
    #[Test]
    public function lit_pixels_are_sparse_coordinates_in_row_order(): void
    {
        $buffer = new PixelBuffer;
        $buffer->set(1, 0, '#ff0000');
        $buffer->set(0, 2, '00ff00');
        $buffer->set(-1, 0, '#FFFFFF');
        $buffer->set(0, 0, 'red');

        $this->assertSame([
            [1, 0, '#FF0000'],
            [0, 2, '#00FF00'],
        ], $buffer->litPixels());
    }

    #[Test]
    public function a_content_frame_matches_the_node_display_contract(): void
    {
        $buffer = new PixelBuffer;
        $buffer->set(10, 5, '#FF0000');
        $content = new Content(['content_type' => ContentType::Drawing, 'name' => 'Accueil']);

        $payload = DisplayPayload::fromContent($content, $buffer, 30, 'welcome-001');

        $this->assertSame([
            'type' => 'display',
            'protocol_version' => 1,
            'id' => 'welcome-001',
            'mode' => 'DISPLAY',
            'duration' => 30,
            'name' => 'Accueil',
            'width' => 64,
            'height' => 32,
            'pixels' => [
                [10, 5, '#FF0000'],
            ],
        ], $payload);
        $this->assertIsInt($payload['protocol_version']);
        $this->assertIsInt($payload['duration']);
        $this->assertIsInt($payload['pixels'][0][0]);
        $this->assertIsInt($payload['pixels'][0][1]);
    }

    #[Test]
    public function a_frame_without_a_content_name_leaves_the_name_out(): void
    {
        $payload = DisplayPayload::make(PixelBuffer::blank(), DisplayPayload::Display, 30);

        $this->assertArrayNotHasKey('name', $payload);
    }

    #[Test]
    public function an_alert_content_uses_the_alert_mode(): void
    {
        $content = new Content(['content_type' => ContentType::Alert]);

        $payload = DisplayPayload::fromContent($content, PixelBuffer::blank(), 8, 'alert-001');

        $this->assertSame('ALERT', $payload['mode']);
        $this->assertSame([], $payload['pixels']);
    }

    #[Test]
    public function a_frame_rejects_a_playlist_mode_a_non_positive_duration_and_the_wrong_size(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('DISPLAY or ALERT');

        DisplayPayload::make(PixelBuffer::blank(), 'static', 30);
    }

    #[Test]
    public function a_frame_rejects_a_non_positive_duration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('positive integer');

        DisplayPayload::make(PixelBuffer::blank(), DisplayPayload::Display, 0);
    }

    #[Test]
    public function a_frame_rejects_a_matrix_other_than_the_panel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('64×32');

        DisplayPayload::make(new PixelBuffer(32, 16), DisplayPayload::Display, 30);
    }

    #[Test]
    public function a_frame_rejects_an_empty_id(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('id');

        DisplayPayload::make(PixelBuffer::blank(), DisplayPayload::Display, 30, '');
    }
}
