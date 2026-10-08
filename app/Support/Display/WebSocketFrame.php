<?php

namespace App\Support\Display;

use InvalidArgumentException;

/**
 * RFC 6455 data frames for the display socket.
 *
 * Client frames are masked. Server frames are not.
 */
final class WebSocketFrame
{
    public const OpcodeContinuation = 0x0;

    public const OpcodeText = 0x1;

    public const OpcodeClose = 0x8;

    public const OpcodePing = 0x9;

    public const OpcodePong = 0xA;

    public const MaxPayload = 1_048_576;

    /**
     * @return array{fin: bool, opcode: int, masked: bool, payload: string}|null
     */
    public static function tryDecode(string &$buffer): ?array
    {
        if (strlen($buffer) < 2) {
            return null;
        }

        $first = ord($buffer[0]);
        $second = ord($buffer[1]);

        if (($first & 0x70) !== 0) {
            throw new InvalidArgumentException('WebSocket extensions are not supported.');
        }

        $fin = ($first & 0x80) !== 0;
        $opcode = $first & 0x0F;
        $masked = ($second & 0x80) !== 0;
        $length = $second & 0x7F;
        $offset = 2;

        if ($length === 126) {
            if (strlen($buffer) < 4) {
                return null;
            }

            $length = unpack('n', substr($buffer, 2, 2))[1];
            $offset = 4;
        } elseif ($length === 127) {
            if (strlen($buffer) < 10) {
                return null;
            }

            $length = unpack('J', substr($buffer, 2, 8))[1];
            $offset = 10;
        }

        // A 64-bit length with its top bit set unpacks to a negative PHP integer: it would pass the size check, make
        // the frame "complete" with a negative end, and leave the buffer untouched for ever.
        if ($length < 0 || $length > self::MaxPayload) {
            throw new InvalidArgumentException('WebSocket payload length is invalid or too large.');
        }

        // RFC 6455 §5.5: a control frame (close, ping, pong) is never fragmented and carries at most 125 bytes.
        if (($opcode & 0x08) !== 0 && (! $fin || $length > 125)) {
            throw new InvalidArgumentException('WebSocket control frame is fragmented or too long.');
        }

        $maskLength = $masked ? 4 : 0;
        $total = $offset + $maskLength + $length;

        if (strlen($buffer) < $total) {
            return null;
        }

        $payload = substr($buffer, $offset + $maskLength, $length);

        if ($masked) {
            $key = substr($buffer, $offset, 4);
            $unmasked = '';

            for ($index = 0; $index < $length; $index++) {
                $unmasked .= $payload[$index] ^ $key[$index % 4];
            }

            $payload = $unmasked;
        }

        $buffer = substr($buffer, $total);

        return [
            'fin' => $fin,
            'opcode' => $opcode,
            'masked' => $masked,
            'payload' => $payload,
        ];
    }

    public static function encode(int $opcode, string $payload, bool $masked = false, bool $fin = true, ?string $maskKey = null): string
    {
        $length = strlen($payload);

        if ($length > self::MaxPayload) {
            throw new InvalidArgumentException('WebSocket payload is too large.');
        }

        $header = chr(($fin ? 0x80 : 0x00) | ($opcode & 0x0F));

        if ($length < 126) {
            $header .= chr(($masked ? 0x80 : 0x00) | $length);
        } elseif ($length < 65536) {
            $header .= chr(($masked ? 0x80 : 0x00) | 126).pack('n', $length);
        } else {
            $header .= chr(($masked ? 0x80 : 0x00) | 127).pack('J', $length);
        }

        if (! $masked) {
            return $header.$payload;
        }

        $key = $maskKey ?? random_bytes(4);

        if (strlen($key) !== 4) {
            throw new InvalidArgumentException('WebSocket mask key must be 4 bytes.');
        }

        $maskedPayload = '';

        for ($index = 0; $index < $length; $index++) {
            $maskedPayload .= $payload[$index] ^ $key[$index % 4];
        }

        return $header.$key.$maskedPayload;
    }
}
