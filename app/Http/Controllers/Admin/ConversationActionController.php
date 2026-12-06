<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\MessageResource;
use App\Jobs\SendOutboundMessage;
use App\Models\Conversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ConversationActionController extends Controller
{
    /**
     * A person takes over: the bot stops answering this conversation.
     */
    public function takeOver(Conversation $conversation): JsonResponse
    {
        $this->ensureOpen($conversation);

        $conversation->update([
            'status' => ConversationStatus::Human,
            'handoff_reason' => $conversation->handoff_reason ?? 'assumida no painel',
        ]);

        return response()->json(['status' => $conversation->status->value]);
    }

    public function handBack(Conversation $conversation): JsonResponse
    {
        $this->ensureOpen($conversation);

        $conversation->update(['status' => ConversationStatus::Bot, 'handoff_reason' => null]);

        return response()->json(['status' => $conversation->status->value]);
    }

    /**
     * The customer's next message starts a new conversation.
     */
    public function close(Conversation $conversation): JsonResponse
    {
        $conversation->update(['status' => ConversationStatus::Closed]);

        return response()->json(['status' => $conversation->status->value]);
    }

    /**
     * Message typed by a person. Sending also takes over the conversation,
     * so the bot and the person never answer at the same time.
     */
    public function sendMessage(Request $request, Conversation $conversation): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4096']]);

        $this->ensureOpen($conversation);

        if (! $conversation->isWithinServiceWindow()) {
            return response()->json([
                'message' => 'Mais de 24h desde a última mensagem do cliente: o WhatsApp só permite templates aprovados.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($conversation->botIsActive()) {
            $conversation->update(['status' => ConversationStatus::Human, 'handoff_reason' => 'assumida no painel']);
        }

        $message = $conversation->messages()->create([
            'direction' => MessageDirection::Outbound,
            'type' => 'text',
            'body' => trim($data['body']),
            'status' => MessageStatus::Pending,
        ]);

        SendOutboundMessage::dispatch($message->id);

        return (new MessageResource($message->fresh()))
            ->response()
            ->setStatusCode(Response::HTTP_ACCEPTED);
    }

    private function ensureOpen(Conversation $conversation): void
    {
        abort_if(
            $conversation->status === ConversationStatus::Closed,
            Response::HTTP_CONFLICT,
            'Conversa encerrada.',
        );
    }
}
