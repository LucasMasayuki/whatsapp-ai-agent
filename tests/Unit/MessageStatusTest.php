<?php

namespace Tests\Unit;

use App\Enums\MessageStatus;
use PHPUnit\Framework\TestCase;

class MessageStatusTest extends TestCase
{
    public function test_moves_forward(): void
    {
        $this->assertTrue(MessageStatus::Accepted->canTransitionTo(MessageStatus::Sent));
        $this->assertTrue(MessageStatus::Sent->canTransitionTo(MessageStatus::Read));
        $this->assertTrue(MessageStatus::Delivered->canTransitionTo(MessageStatus::Failed));
    }

    public function test_never_moves_backwards_or_repeats(): void
    {
        $this->assertFalse(MessageStatus::Delivered->canTransitionTo(MessageStatus::Sent));
        $this->assertFalse(MessageStatus::Delivered->canTransitionTo(MessageStatus::Delivered));
    }

    public function test_read_and_failed_are_terminal(): void
    {
        $this->assertFalse(MessageStatus::Read->canTransitionTo(MessageStatus::Failed));
        $this->assertFalse(MessageStatus::Failed->canTransitionTo(MessageStatus::Read));
    }
}
