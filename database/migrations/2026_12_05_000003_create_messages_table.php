<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();

            // Meta's id ("wamid..."). Unique = webhook dedupe: Meta retries deliveries.
            $table->string('wa_message_id')->nullable()->unique();

            // Outbound reply to a given inbound message. Unique = a retried
            // reply job never sends the same answer twice.
            $table->foreignId('in_reply_to_id')->nullable()->unique()
                ->constrained('messages')->nullOnDelete();

            $table->string('direction');
            $table->string('type')->default('text');
            $table->text('body')->nullable();
            $table->string('status');
            $table->json('error')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('wa_timestamp')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
