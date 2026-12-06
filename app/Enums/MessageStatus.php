<?php

namespace App\Enums;

/**
 * Delivery lifecycle of an outbound message.
 *
 * Meta status webhooks can arrive out of order (e.g. "read" before
 * "delivered"), so a status only moves forward. "failed" is terminal.
 */
enum MessageStatus: string
{
    case Pending = 'pending';     // row created, not yet accepted by Meta
    case Accepted = 'accepted';   // Meta returned a message id
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';
    case Received = 'received';   // inbound messages

    public function rank(): int
    {
        return match ($this) {
            self::Received, self::Pending => 0,
            self::Accepted => 1,
            self::Sent => 2,
            self::Delivered => 3,
            self::Read => 4,
            self::Failed => 5,
        };
    }

    public function canTransitionTo(self $next): bool
    {
        if ($this === self::Failed || $this === self::Read) {
            return false;
        }

        return $next->rank() > $this->rank();
    }
}
