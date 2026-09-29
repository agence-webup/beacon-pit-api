<?php

namespace App\Support\Display;

final class DisplayWebSocketReply
{
    /**
     * @param  list<array<string, mixed>>  $messages
     */
    public function __construct(
        public array $messages = [],
        public bool $close = false,
    ) {}

    public static function none(): self
    {
        return new self;
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     */
    public static function messages(array $messages, bool $close = false): self
    {
        return new self($messages, $close);
    }
}
