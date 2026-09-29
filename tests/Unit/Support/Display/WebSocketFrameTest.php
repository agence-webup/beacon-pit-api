<?php

namespace Tests\Unit\Support\Display;

use App\Support\Display\WebSocketFrame;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WebSocketFrameTest extends TestCase
{
    #[Test]
    public function masked_text_frame_roundtrips(): void
    {
        $encoded = WebSocketFrame::encode(
            WebSocketFrame::OpcodeText,
            '{"type":"hello"}',
            masked: true,
            maskKey: 'mask',
        );
        $buffer = $encoded;

        $frame = WebSocketFrame::tryDecode($buffer);

        $this->assertSame('', $buffer);
        $this->assertSame([
            'fin' => true,
            'opcode' => WebSocketFrame::OpcodeText,
            'masked' => true,
            'payload' => '{"type":"hello"}',
        ], $frame);
    }

    #[Test]
    public function extended_payload_length_roundtrips(): void
    {
        $payload = str_repeat('a', 200);
        $buffer = WebSocketFrame::encode(WebSocketFrame::OpcodeText, $payload);

        $frame = WebSocketFrame::tryDecode($buffer);

        $this->assertSame($payload, $frame['payload'] ?? null);
        $this->assertFalse($frame['masked'] ?? true);
    }

    #[Test]
    public function incomplete_frame_leaves_the_buffer_untouched(): void
    {
        $encoded = WebSocketFrame::encode(WebSocketFrame::OpcodeText, 'hello', masked: true, maskKey: 'mask');
        $buffer = substr($encoded, 0, 3);

        $this->assertNull(WebSocketFrame::tryDecode($buffer));
        $this->assertSame(substr($encoded, 0, 3), $buffer);
    }

    #[Test]
    public function concatenated_frames_decode_one_after_another(): void
    {
        $buffer = WebSocketFrame::encode(WebSocketFrame::OpcodeText, 'one', masked: true, maskKey: 'mask')
            .WebSocketFrame::encode(WebSocketFrame::OpcodeText, 'two', masked: true, maskKey: 'mask');

        $first = WebSocketFrame::tryDecode($buffer);
        $second = WebSocketFrame::tryDecode($buffer);

        $this->assertSame('one', $first['payload'] ?? null);
        $this->assertSame('two', $second['payload'] ?? null);
        $this->assertSame('', $buffer);
    }

    #[Test]
    public function reserved_bits_are_rejected(): void
    {
        $buffer = chr(0xC1).chr(0x80).'mask';

        $this->expectException(InvalidArgumentException::class);

        WebSocketFrame::tryDecode($buffer);
    }

    #[Test]
    public function oversized_payload_length_is_rejected_before_the_body_arrives(): void
    {
        $buffer = chr(0x81).chr(0xFF).pack('J', WebSocketFrame::MaxPayload + 1);

        $this->expectException(InvalidArgumentException::class);

        WebSocketFrame::tryDecode($buffer);
    }
}
