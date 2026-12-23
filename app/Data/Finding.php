<?php

namespace App\Data;

use App\Enums\Issue;

final readonly class Finding
{
    public function __construct(
        public Issue $issue,
        public string $message,
    ) {}

    /** @return array{issue: string, message: string} */
    public function toArray(): array
    {
        return ['issue' => $this->issue->value, 'message' => $this->message];
    }
}
