<?php

namespace App\Events\In;

use App\Events\Event;

class ReadMessage extends Event
{
    const TAG = 'ReadMessage';

    public int $userId;
    public int $messageId;
}
