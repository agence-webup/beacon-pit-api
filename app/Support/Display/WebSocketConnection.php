<?php

namespace App\Support\Display;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * One upgraded WebSocket connection speaking display protocol v1.
 */
final class WebSocketConnection
{
    private string $buffer = '';

    private string $fragmentPayload = '';

    private ?int $fragmentOpcode = null;

    private bool $closed = false;

    private bool $authenticationFailed = false;

    private float $lastApplicationPingAt = 0;

    private float $lastReceivedAt = 0;

    private float $lastAuthorizationCheckAt = 0;

    /**
     * @param  resource  $stream
     */
    private function __construct(
        private $stream,
        private DisplayWebSocketSession $session,
        private string $clientIp = '',
        private float $connectedAt = 0,
    ) {}

    /**
     * Reads the upgrade request, waiting for it, then upgrades. For a socket in blocking mode only: the server
     * itself reads the request without blocking through {@see PendingHandshake} and calls {@see upgrade()}.
     *
     * @param  resource  $stream
     */
    public static function accept($stream, string $expectedPath): ?self
    {
        $raw = self::readHeaders($stream);

        if ($raw === null) {
            return null;
        }

        return self::upgrade($stream, $raw, $expectedPath);
    }

    /**
     * Answers an upgrade request already read in full (the head, possibly followed by the first frames).
     * Closing the stream when it is refused is left to the caller.
     *
     * @param  resource  $stream
     * @param  list<string>  $trustedProxies  Addresses or CIDR ranges of reverse proxies whose X-Forwarded-For is believed.
     */
    public static function upgrade($stream, string $raw, string $expectedPath, string $peerIp = '', ?float $now = null, array $trustedProxies = []): ?self
    {
        $splitAt = strpos($raw, "\r\n\r\n");
        $head = substr($raw, 0, $splitAt);
        $rest = substr($raw, $splitAt + 4);
        $request = self::parseRequest($head);

        if ($request === null) {
            self::reject($stream, 400, 'Bad Request');

            return null;
        }

        if ($request['path'] !== $expectedPath) {
            self::reject($stream, 404, 'Not Found');

            return null;
        }

        if (! self::isWebSocketUpgrade($request['headers'])) {
            self::reject($stream, 400, 'Bad Request');

            return null;
        }

        $accept = base64_encode(sha1(
            $request['headers']['sec-websocket-key'].'258EAFA5-E914-47DA-95CA-C5AB0DC85B11',
            true,
        ));

        self::writeAll($stream, implode("\r\n", [
            'HTTP/1.1 101 Switching Protocols',
            'Upgrade: websocket',
            'Connection: Upgrade',
            'Sec-WebSocket-Accept: '.$accept,
            '',
            '',
        ]));

        $connection = new self($stream, new DisplayWebSocketSession, self::clientAddress($peerIp, $request['headers'], $trustedProxies), $now ?? microtime(true));

        if ($rest !== '') {
            $connection->consume($rest);
        }

        return $connection;
    }

    /**
     * @param  resource  $stream
     */
    public function stream()
    {
        return $this->stream;
    }

    /**
     * The address of the panel: the socket peer, or the client a trusted reverse proxy says it forwards.
     */
    public function clientIp(): string
    {
        return $this->clientIp;
    }

    /**
     * Whether this socket sent a refused authentication since the last call (reported once).
     */
    public function takeAuthenticationFailure(): bool
    {
        $failed = $this->authenticationFailed;
        $this->authenticationFailed = false;

        return $failed;
    }

    public function isOlderThan(float $seconds, float $now): bool
    {
        return ($now - $this->connectedAt) > $seconds;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }

    public function isAuthenticated(): bool
    {
        return $this->session->isAuthenticated();
    }

    public function displayId(): ?int
    {
        $display = $this->session->display();

        return $display === null ? null : (int) $display->id;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    public function sendMessage(array $message): bool
    {
        if ($this->closed || ! $this->session->isAuthenticated()) {
            return false;
        }

        $this->sendText((string) json_encode($message, JSON_THROW_ON_ERROR));

        return true;
    }

    public function readIncoming(): void
    {
        if ($this->closed) {
            return;
        }

        $chunk = fread($this->stream, 65536);

        if (! is_string($chunk) || $chunk === '') {
            if (feof($this->stream)) {
                $this->shutdown();
            }

            return;
        }

        $this->consume($chunk);
    }

    public function consume(string $chunk): void
    {
        if ($this->closed) {
            return;
        }

        $this->buffer .= $chunk;
        $this->lastReceivedAt = microtime(true);

        if (strlen($this->buffer) > WebSocketFrame::MaxPayload + 14) {
            $this->close();

            return;
        }

        while (! $this->closed) {
            $before = strlen($this->buffer);

            try {
                $frame = WebSocketFrame::tryDecode($this->buffer);
            } catch (InvalidArgumentException) {
                $this->close();

                return;
            }

            if ($frame === null) {
                return;
            }

            // A decoded frame always uses up bytes. If it did not, the decoder and the buffer disagree: stop here
            // rather than read the same frame for ever and freeze every panel behind this loop.
            if (strlen($this->buffer) >= $before) {
                $this->close();

                return;
            }

            $this->handleFrame($frame);
        }
    }

    /**
     * Whether this authenticated socket has sent nothing for `$seconds`. A panel answers every ping, so a long silence
     * means a half-open connection (Wi-Fi dropped without a FIN), which would otherwise live on beside its replacement.
     */
    public function isSilentFor(float $seconds, float $now): bool
    {
        return $this->session->isAuthenticated()
            && $this->lastReceivedAt > 0
            && ($now - $this->lastReceivedAt) > $seconds;
    }

    /**
     * Drops the socket of a panel that was disabled, deleted, expired or given another token since its hello,
     * telling it why. This is not a refused authentication: it is never counted towards a ban.
     */
    public function dropIfRevoked(float $intervalSeconds, float $now): void
    {
        if ($this->closed || ! $this->session->isAuthenticated() || ($now - $this->lastAuthorizationCheckAt) < $intervalSeconds) {
            return;
        }

        $this->lastAuthorizationCheckAt = $now;
        $reason = $this->session->revocationReason();

        if ($reason === null) {
            return;
        }

        Log::info('Display WebSocket: closing the connection of a panel no longer allowed', [
            'display_id' => $this->displayId(),
            'reason' => $reason,
        ]);

        foreach ($this->session->unauthorized($reason)->messages as $message) {
            $this->sendText((string) json_encode($message, JSON_THROW_ON_ERROR));
        }

        $this->close();
    }

    public function sendApplicationPingIfDue(int $intervalSeconds, float $now): void
    {
        if (! $this->applicationPingIsDue($intervalSeconds, $now)) {
            return;
        }

        $this->sendText((string) json_encode(
            $this->session->applicationPing(),
            JSON_THROW_ON_ERROR,
        ));
        $this->lastApplicationPingAt = $now;
    }

    public function applicationPingIsDue(int $intervalSeconds, float $now): bool
    {
        if (! $this->session->isAuthenticated() || $intervalSeconds <= 0) {
            return false;
        }

        return ($now - $this->lastApplicationPingAt) >= $intervalSeconds;
    }

    public function close(): void
    {
        if ($this->closed) {
            return;
        }

        $this->write(WebSocketFrame::encode(WebSocketFrame::OpcodeClose, ''));
        $this->shutdown();
    }

    public function shutdown(): void
    {
        if ($this->closed) {
            return;
        }

        $this->closed = true;

        if (is_resource($this->stream)) {
            fclose($this->stream);
        }
    }

    /**
     * @param  array{fin: bool, opcode: int, masked: bool, payload: string}  $frame
     */
    private function handleFrame(array $frame): void
    {
        if (! $frame['masked']) {
            $this->close();

            return;
        }

        $opcode = $frame['opcode'];
        $payload = $frame['payload'];
        $fin = $frame['fin'];

        if ($opcode === WebSocketFrame::OpcodePing) {
            if (! $fin) {
                $this->close();

                return;
            }

            $this->write(WebSocketFrame::encode(WebSocketFrame::OpcodePong, $payload));

            return;
        }

        if ($opcode === WebSocketFrame::OpcodePong) {
            return;
        }

        if ($opcode === WebSocketFrame::OpcodeClose) {
            $this->close();

            return;
        }

        if ($opcode === WebSocketFrame::OpcodeContinuation) {
            if ($this->fragmentOpcode !== WebSocketFrame::OpcodeText) {
                $this->close();

                return;
            }

            if (strlen($this->fragmentPayload) + strlen($payload) > WebSocketFrame::MaxPayload) {
                $this->close();

                return;
            }

            $this->fragmentPayload .= $payload;

            if ($fin) {
                $complete = $this->fragmentPayload;
                $this->fragmentPayload = '';
                $this->fragmentOpcode = null;
                $this->handleText($complete);
            }

            return;
        }

        if ($opcode !== WebSocketFrame::OpcodeText) {
            $this->close();

            return;
        }

        if ($this->fragmentOpcode !== null) {
            $this->close();

            return;
        }

        if (! $fin) {
            $this->fragmentOpcode = WebSocketFrame::OpcodeText;
            $this->fragmentPayload = $payload;

            return;
        }

        $this->handleText($payload);
    }

    private function handleText(string $payload): void
    {
        $message = json_decode($payload, true);

        if (! is_array($message)) {
            if (! $this->session->isAuthenticated()) {
                $this->dispatch($this->session->unauthorized());
            }

            return;
        }

        $wasAuthenticated = $this->session->isAuthenticated();
        $reply = $this->session->receive($message);

        if (! $wasAuthenticated && $this->session->isAuthenticated()) {
            $display = $this->session->display();
            $this->lastApplicationPingAt = microtime(true);
            $this->lastAuthorizationCheckAt = $this->lastApplicationPingAt;

            Log::info('Display authenticated', [
                'display_id' => $display?->id,
                'identifier' => $display?->identifier,
            ]);
        }

        if ($reply->close) {
            Log::info('Display authentication rejected');
        }

        $this->recordFeedback($message);
        $this->dispatch($reply);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function recordFeedback(array $message): void
    {
        if (! $this->session->isAuthenticated()) {
            return;
        }

        $type = $message['type'] ?? null;
        $receipt = new DisplayFrameReceipt;

        if ($type === 'display.ack') {
            $receipt->acknowledged($this->session->display(), $message);
        }

        if ($type === 'error') {
            $receipt->rejected($this->session->display(), $message);
        }
    }

    private function dispatch(DisplayWebSocketReply $reply): void
    {
        if ($reply->close && ! $this->session->isAuthenticated()) {
            $this->authenticationFailed = true;
        }

        foreach ($reply->messages as $message) {
            $this->sendText((string) json_encode($message, JSON_THROW_ON_ERROR));
        }

        if ($reply->close) {
            $this->close();
        }
    }

    private function sendText(string $payload): void
    {
        $this->write(WebSocketFrame::encode(WebSocketFrame::OpcodeText, $payload));
    }

    private function write(string $payload): void
    {
        if ($this->closed) {
            return;
        }

        // A panel that is gone, or too slow to take a whole frame, is dropped: half a frame on the wire would
        // corrupt everything after it, and a failed write must never escape as an exception into the server loop.
        if (! self::writeAll($this->stream, $payload)) {
            $this->shutdown();
        }
    }

    /**
     * Only a trusted proxy may name the client: it appends the address it saw as the last X-Forwarded-For entry,
     * so the entries before it, which anyone can forge, are ignored.
     *
     * @param  array<string, string>  $headers
     * @param  list<string>  $trustedProxies
     */
    public static function clientAddress(string $peerIp, array $headers, array $trustedProxies): string
    {
        if ($peerIp === '' || $trustedProxies === [] || ! IpUtils::checkIp($peerIp, $trustedProxies)) {
            return $peerIp;
        }

        $forwarded = array_map('trim', explode(',', $headers['x-forwarded-for'] ?? ''));
        $last = end($forwarded);

        return is_string($last) && filter_var($last, FILTER_VALIDATE_IP) !== false ? $last : $peerIp;
    }

    /**
     * @param  resource  $stream
     */
    private static function readHeaders($stream): ?string
    {
        $data = '';

        while (! str_contains($data, "\r\n\r\n")) {
            $chunk = fread($stream, 2048);

            if (! is_string($chunk) || $chunk === '') {
                return null;
            }

            $data .= $chunk;

            if (strlen($data) > 16384) {
                return null;
            }
        }

        return $data;
    }

    /**
     * @return array{path: string, headers: array<string, string>}|null
     */
    private static function parseRequest(string $head): ?array
    {
        $lines = explode("\r\n", $head);
        $requestLine = $lines[0] ?? '';

        if (preg_match('#^GET (\S+) HTTP/1\.[01]$#', $requestLine, $matches) !== 1) {
            return null;
        }

        $path = parse_url($matches[1], PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            return null;
        }

        $headers = [];

        foreach (array_slice($lines, 1) as $line) {
            if (! str_contains($line, ':')) {
                continue;
            }

            [$name, $value] = explode(':', $line, 2);
            $headers[strtolower(trim($name))] = trim($value);
        }

        return [
            'path' => $path,
            'headers' => $headers,
        ];
    }

    /**
     * @param  array<string, string>  $headers
     */
    private static function isWebSocketUpgrade(array $headers): bool
    {
        $upgrade = strtolower($headers['upgrade'] ?? '');
        $connection = strtolower($headers['connection'] ?? '');
        $version = $headers['sec-websocket-version'] ?? '';
        $key = $headers['sec-websocket-key'] ?? '';

        return $upgrade === 'websocket'
            && str_contains($connection, 'upgrade')
            && $version === '13'
            && $key !== '';
    }

    /**
     * @param  resource  $stream
     */
    private static function reject($stream, int $status, string $reason): void
    {
        self::writeAll($stream, implode("\r\n", [
            "HTTP/1.1 {$status} {$reason}",
            'Connection: close',
            'Content-Length: 0',
            '',
            '',
        ]));
    }

    /**
     * @param  resource  $stream
     */
    private static function writeAll($stream, string $payload): bool
    {
        if (! is_resource($stream)) {
            return false;
        }

        $length = strlen($payload);
        $written = 0;

        while ($written < $length) {
            // Silenced on purpose: a peer that hung up makes fwrite() warn ("Broken pipe"), and Laravel turns every
            // warning into an exception that would crash the loop serving all the other panels.
            $sent = @fwrite($stream, substr($payload, $written));

            if ($sent === false || $sent === 0) {
                return false;
            }

            $written += $sent;
        }

        @fflush($stream);

        return true;
    }
}
