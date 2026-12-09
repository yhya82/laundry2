<?php

namespace App\Events;

use App\Models\Payment;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PaymentReceived implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public float $amount;

    public bool $isToday;

    /** Which revenue line it belongs to on the dashboard chart: orders | subscriptions. */
    public string $kind;

    public function __construct(Payment $payment)
    {
        $this->amount = (float) $payment->amount;
        $this->isToday = $payment->created_at->isToday();
        $this->kind = $payment->order_id !== null ? 'orders' : 'subscriptions';
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('dashboard')];
    }

    public function broadcastAs(): string
    {
        return 'payment.received';
    }

    public function broadcastWith(): array
    {
        return [
            'amount' => $this->amount,
            'isToday' => $this->isToday,
            'kind' => $this->kind,
        ];
    }
}
