<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business-initiated messages (approved templates), opt-out and feedback.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            // Set when the customer asks to stop notifications. Blocks every template.
            $table->timestamp('opted_out_at')->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('customer_name')->nullable()->after('customer_wa_id');
            // Checkbox at checkout: "receber atualizações do pedido no WhatsApp".
            $table->boolean('whatsapp_updates')->default(false)->after('customer_name');
            $table->string('rating')->nullable();
            $table->timestamp('rated_at')->nullable();
        });

        Schema::table('messages', function (Blueprint $table) {
            // "order:12:order_out_for_delivery" — one notification per order and event.
            $table->string('notification_key')->nullable()->unique()->after('in_reply_to_id');
        });
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn('notification_key'));
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['customer_name', 'whatsapp_updates', 'rating', 'rated_at']));
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn('opted_out_at'));
    }
};
