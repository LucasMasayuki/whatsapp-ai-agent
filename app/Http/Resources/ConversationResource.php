<?php

namespace App\Http\Resources;

use App\Enums\MessageDirection;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Conversation
 */
class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'handoff_reason' => $this->handoff_reason,
            'contact' => [
                'name' => $this->contact->name,
                'wa_id' => $this->contact->wa_id,
                'opted_out' => $this->contact->opted_out_at !== null,
            ],
            'last_message' => $this->latestMessage ? [
                'body' => $this->latestMessage->body,
                'type' => $this->latestMessage->type,
                'direction' => $this->latestMessage->direction->value,
                'author' => MessageResource::authorOf($this->latestMessage),
                'created_at' => $this->latestMessage->created_at->toIso8601String(),
            ] : null,
            // Customer spoke last and nobody answered yet.
            'awaiting_reply' => $this->latestMessage?->direction === MessageDirection::Inbound,
            'within_service_window' => $this->isWithinServiceWindow(),
            'service_window_ends_at' => $this->last_inbound_at
                ?->addHours(config('whatsapp.service_window_hours'))
                ->toIso8601String(),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'messages' => MessageResource::collection($this->whenLoaded('messages')),
        ];
    }
}
