<?php

namespace App\Support;

/** The key the assistant runs on: the platform's ANTHROPIC_API_KEY. */
class AiKey
{
    public function __construct(public string $key) {}

    public static function for(): ?self
    {
        $key = config('services.anthropic.key');

        return filled($key) ? new self($key) : null;
    }
}
