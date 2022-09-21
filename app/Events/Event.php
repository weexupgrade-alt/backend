<?php

namespace App\Events;

use Illuminate\Queue\SerializesModels;

class Event
{
    use SerializesModels;
    const TAG = 'Event';

    protected string $traceId;

    public function getTags(): string
    {
        return static::TAG;
    }
}
