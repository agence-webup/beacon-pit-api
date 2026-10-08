<?php

namespace App\Support\Display;

/**
 * A freshly accepted socket whose HTTP upgrade request is still arriving.
 *
 * It is read without ever blocking, so a peer that sends nothing (or one byte at a time)
 * cannot stall the loop that serves the connected panels.
 */
final class PendingHandshake
{
    private const MaxHeaderBytes = 16384;

    private string $buffer = '';

    /**
     * @param  resource  $stream
     */
    public function __construct(
        private $stream,
        private readonly string $peerIp,
        private readonly float $startedAt,
    ) {
        stream_set_blocking($this->stream, false);
    }

    /**
     * @return resource
     */
    public function stream()
    {
        return $this->stream;
    }

    public function peerIp(): string
    {
        return $this->peerIp;
    }

    public function isOlderThan(float $seconds, float $now): bool
    {
        return ($now - $this->startedAt) > $seconds;
    }

    /**
     * Reads what is available.
     *
     * @return string|null|false The complete request head and any bytes after it, null while it is incomplete,
     *                           false when the peer is gone or sent something that cannot be a request.
     */
    public function read(): string|null|false
    {
        $chunk = @fread($this->stream, 2048);

        if (is_string($chunk) && $chunk !== '') {
            $this->buffer .= $chunk;
        } elseif ($chunk === false || feof($this->stream)) {
            return false;
        }

        if (str_contains($this->buffer, "\r\n\r\n")) {
            return $this->buffer;
        }

        return strlen($this->buffer) > self::MaxHeaderBytes ? false : null;
    }

    public function close(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
    }
}
