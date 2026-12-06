<?php

namespace App\Jobs;

use App\Models\Order;
use App\Outbound\OrderNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class NotifyOrderStatus implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $orderId,
        public readonly string $event,
        public readonly string $expectedStatus,
    ) {}

    public function handle(OrderNotifier $notifier): void
    {
        $order = Order::find($this->orderId);

        // A delayed job (feedback) is dropped if the order moved on meanwhile.
        if ($order && $order->status === $this->expectedStatus) {
            $notifier->notify($order, $this->event);
        }
    }
}
