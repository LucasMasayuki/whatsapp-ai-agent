<?php

namespace App\Enums;

enum ConversationStatus: string
{
    case Bot = 'bot';       // the agent answers
    case Human = 'human';   // a person took over; the agent stays quiet
    case Closed = 'closed';
}
