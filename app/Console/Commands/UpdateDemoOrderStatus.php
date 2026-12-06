<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('demo:order-status {code : Order code, e.g. FD-1042} {status : received, preparing, out_for_delivery, delivered or canceled}')]
#[Description('Change a demo order status; notifying statuses send a WhatsApp template')]
class UpdateDemoOrderStatus extends Command
{
    public function handle(): int
    {
        $status = (string) $this->argument('status');

        if (! array_key_exists($status, Order::STATUSES)) {
            $this->error('Status must be one of: '.implode(', ', array_keys(Order::STATUSES)));

            return self::FAILURE;
        }

        $order = Order::where('code', strtoupper((string) $this->argument('code')))->first();

        if (! $order) {
            $this->error('Order not found.');

            return self::FAILURE;
        }

        $order->update(['status' => $status]);

        $event = config("whatsapp_templates.order_events.{$status}");
        $this->info("{$order->code}: {$order->statusLabel()}".($event ? " → template {$event} queued" : ' (no notification for this status)'));

        return self::SUCCESS;
    }
}
