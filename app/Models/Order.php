<?php

namespace App\Models;

use App\Jobs\NotifyOrderStatus;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    public const STATUSES = [
        'received' => 'Pedido recebido',
        'preparing' => 'Em preparo',
        'out_for_delivery' => 'Saiu para entrega',
        'delivered' => 'Entregue',
        'canceled' => 'Cancelado',
    ];

    public const RATINGS = ['good' => 'Ótimo', 'ok' => 'Ok', 'bad' => 'Ruim'];

    protected $fillable = [
        'code', 'customer_wa_id', 'customer_name', 'whatsapp_updates', 'status', 'items', 'total_cents',
        'neighborhood', 'placed_at', 'eta_at', 'rating', 'rated_at',
    ];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'total_cents' => 'integer',
            'whatsapp_updates' => 'boolean',
            'placed_at' => 'datetime',
            'eta_at' => 'datetime',
            'rated_at' => 'datetime',
        ];
    }

    /**
     * A status change may trigger a WhatsApp notification. Dispatched after
     * commit, so the job never runs against a rolled-back status.
     */
    protected static function booted(): void
    {
        static::saved(function (self $order) {
            if (! $order->wasRecentlyCreated && ! $order->wasChanged('status')) {
                return;
            }

            $event = config("whatsapp_templates.order_events.{$order->status}");

            if (! $event) {
                return;
            }

            $job = NotifyOrderStatus::dispatch($order->id, $event, $order->status)->afterCommit();

            if ($event === 'order_feedback') {
                $job->delay(now()->addMinutes(config('whatsapp_templates.feedback_delay_minutes')));
            }
        });
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
