<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ConversationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ConversationResource;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ConversationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(ConversationStatus::class)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $conversations = Conversation::query()
            ->with(['contact', 'latestMessage'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['search'] ?? null, function ($q, string $search) {
                $digits = preg_replace('/\D/', '', $search);

                $q->whereHas('contact', fn ($c) => $c
                    ->whereRaw('lower(name) like ?', ['%'.mb_strtolower($search).'%'])
                    ->when($digits !== '', fn ($c) => $c->orWhere('wa_id', 'like', "%{$digits}%")));
            })
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(30);

        return ConversationResource::collection($conversations);
    }

    public function show(Conversation $conversation): ConversationResource
    {
        $conversation->load([
            'contact',
            'latestMessage',
            'messages' => fn ($q) => $q->latest('id')->limit(200),
        ]);

        // Loaded newest-first for the limit; the panel reads oldest-first.
        $conversation->setRelation('messages', $conversation->messages->reverse()->values());

        return new ConversationResource($conversation);
    }
}
