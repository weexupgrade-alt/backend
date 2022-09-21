<?php

namespace App\Events\In;

use App\Events\Event;

class ReceiveReadMessage extends Event
{
    const TAG = 'ReceiveReadMessage';

    public int $userId;
    public int $messageId;
}
