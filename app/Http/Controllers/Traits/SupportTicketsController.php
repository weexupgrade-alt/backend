<?php

namespace App\Http\Controllers\Traits;

use App\SupportTicket;

trait SupportTicketsController
{
    use ControllerHelpers;
    use ResponseJSON;

    public function categories()
    {
        return $this->response(SupportTicket::categories());
    }
}
