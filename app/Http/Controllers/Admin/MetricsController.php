<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\JsonResponse;

/**
 * Last 24 hours at a glance.
 */
class MetricsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $since = now()->subDay();

        $active = Conversation::where('last_message_at', '>=', $since);
        $activeCount = (clone $active)->count();
        $handedOff = (clone $active)->whereNotNull('handoff_reason')->count();

        return response()->json([
            'period_hours' => 24,
            'active_conversations' => $activeCount,
            'waiting_for_human' => Conversation::where('status', ConversationStatus::Human)
                ->whereHas('latestMessage', fn ($q) => $q->where('direction', MessageDirection::Inbound))
                ->count(),
            'resolved_by_bot_rate' => $activeCount > 0
                ? round(($activeCount - $handedOff) / $activeCount, 2)
                : null,
            'messages_received' => Message::where('direction', MessageDirection::Inbound)
                ->where('created_at', '>=', $since)->count(),
            'messages_sent' => Message::where('direction', MessageDirection::Outbound)
                ->where('created_at', '>=', $since)
                ->whereNotIn('status', [MessageStatus::Pending, MessageStatus::Failed])->count(),
            'failed_messages' => Message::where('status', MessageStatus::Failed)
                ->where('created_at', '>=', $since)->count(),
        ]);
    }
}
