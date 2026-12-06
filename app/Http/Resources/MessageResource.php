<?php

namespace App\Http\Resources;

use App\Enums\MessageDirection;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Message
 */
class MessageResource extends JsonResource
{
    /**
     * Notifications carry a notification key; bot replies are linked to the
     * inbound message they answer; messages typed in the panel are neither.
     */
    public static function authorOf(Message $message): string
    {
        return match (true) {
            $message->direction === MessageDirection::Inbound => 'customer',
            $message->notification_key !== null => 'system',
            $message->in_reply_to_id !== null => 'bot',
            default => 'agent',
        };
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'direction' => $this->direction->value,
            'type' => $this->type,
            'body' => $this->body,
            'status' => $this->status->value,
            'error' => $this->error['message'] ?? ($this->error[0]['title'] ?? null),
            'author' => self::authorOf($this->resource),
            'template' => $this->type === 'template' ? [
                'name' => $this->payload['template'] ?? null,
                'category' => $this->payload['category'] ?? null,
                'buttons' => array_column($this->payload['buttons'] ?? [], 'label'),
            ] : null,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
