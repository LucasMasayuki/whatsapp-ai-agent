<?php

namespace App\WhatsApp\Data;

use App\Enums\MessageStatus;
use Carbon\CarbonImmutable;

final readonly class StatusUpdate
{
    public function __construct(
        public string $waMessageId,
        public MessageStatus $status,
        public CarbonImmutable $timestamp,
        public ?array $errors,
    ) {}
}
