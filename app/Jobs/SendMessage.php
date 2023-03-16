<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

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

    public function __construct($template, $userId, $params, $warehouseId = 0)
    {
        $this->template = $template;
        $this->userId = $userId;
        $this->params = $params;
        $this->warehouseId = $warehouseId;
    }

    public function handle()
    {
        \App\MessageHelper::doSendMessage($this->template, $this->userId, $this->params, $this->warehouseId);
    }
}
