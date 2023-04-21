<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Queue\ShouldQueue;

class CodeVerify extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */

    protected $userName;
    protected $code;

    public function __construct($userName, $code)
    {
        $this->userName = $userName;
        $this->code = $code;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->view('emails.user.code')
            ->subject('zipto邮件验证码')
            ->with([
                'userName' => $this->userName,
                'code' => $this->code,
            ]);
        ;
    }
}
