<?php

namespace App\WhatsApp\Data;

use Carbon\CarbonImmutable;

final readonly class InboundMessage
{
    public function __construct(
        public string $waMessageId,
        public string $from,
        public ?string $contactName,
        public string $type,
        public ?string $body,
        public CarbonImmutable $timestamp,
        public array $raw,
    ) {}
}
