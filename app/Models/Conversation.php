<?php

namespace App\Models;

use App\Enums\ConversationStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conversation extends Model
{
    use HasFactory;

    protected $fillable = ['contact_id', 'status', 'handoff_reason', 'last_inbound_at', 'last_message_at'];

    protected function casts(): array
    {
        return [
            'status' => ConversationStatus::class,
            'last_inbound_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany('id');
    }

    /**
     * Free-form messages are allowed only within the customer service window
     * (24h after the customer's last message). Outside it: templates only.
     */
    public function isWithinServiceWindow(): bool
    {
        return $this->last_inbound_at !== null
            && $this->last_inbound_at->gt(now()->subHours(config('whatsapp.service_window_hours')));
    }

    public function botIsActive(): bool
    {
        return $this->status === ConversationStatus::Bot;
    }
}
