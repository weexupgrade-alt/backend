<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendMessage implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    protected $template;
    protected $userId;
    protected $params;
    protected $warehouseId;
    protected $recipientType;

    public function __construct($template, $userId, $params, $recipientType, $warehouseId = 0)
    {
        $this->template = $template;
        $this->userId = $userId;
        $this->params = $params;
        $this->warehouseId = $warehouseId;
        $this->recipientType = $recipientType;
    }

    public function handle()
    {
        \App\MessageHelper::doSendMessage($this->template, $this->userId, $this->params, $this->recipientType, $this->warehouseId);
    }
}
