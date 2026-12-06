<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('demo:order {wa_id : Your WhatsApp number in international format, digits only (e.g. 5511999990000)} {--status=received} {--name=Cliente Demo} {--no-updates : Order placed without WhatsApp updates opt-in}')]
#[Description('Create a fictional order for a WhatsApp number, so the agent has something to look up')]
class CreateDemoOrder extends Command
{
    public function handle(): int
    {
        $status = (string) $this->option('status');

        if (! array_key_exists($status, Order::STATUSES)) {
            $this->error('Status must be one of: '.implode(', ', array_keys(Order::STATUSES)));

            return self::FAILURE;
        }

        $order = Order::create([
            'code' => 'FD-'.random_int(1000, 9999),
            'customer_wa_id' => preg_replace('/\D/', '', (string) $this->argument('wa_id')),
            'customer_name' => (string) $this->option('name'),
            'whatsapp_updates' => ! $this->option('no-updates'),
            'status' => $status,
            'items' => ['1x Pizza Margherita', '1x Refrigerante 2 L'],
            'total_cents' => 6900 + 1500 + 500,
            'neighborhood' => 'Vila Demo',
            'placed_at' => now()->subMinutes(15),
            'eta_at' => now()->addMinutes(25),
        ]);

        $this->info("Order {$order->code} created ({$order->statusLabel()}).");
        $this->line("Ask the bot \"cadê meu pedido?\", or move it along: php artisan demo:order-status {$order->code} out_for_delivery");

        return self::SUCCESS;
    }
}
