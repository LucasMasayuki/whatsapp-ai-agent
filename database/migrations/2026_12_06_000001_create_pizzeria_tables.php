<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Demo business data the agent can look up through its tools.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->string('category')->index();
            $table->string('name');
            $table->string('description')->nullable();
            $table->unsignedInteger('price_cents');
            $table->boolean('available')->default(true);
            $table->timestamps();
        });

        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->string('neighborhood');
            $table->string('normalized_name')->unique();
            $table->unsignedInteger('fee_cents');
            $table->unsignedSmallInteger('eta_minutes');
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('customer_wa_id')->index();
            $table->string('status');
            $table->json('items');
            $table->unsignedInteger('total_cents');
            $table->string('neighborhood')->nullable();
            $table->timestamp('placed_at');
            $table->timestamp('eta_at')->nullable();
            $table->timestamps();
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->string('handoff_reason')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', fn (Blueprint $table) => $table->dropColumn('handoff_reason'));
        Schema::dropIfExists('orders');
        Schema::dropIfExists('delivery_zones');
        Schema::dropIfExists('menu_items');
    }
};
