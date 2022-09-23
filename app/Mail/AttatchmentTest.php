<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Queue\ShouldQueue;

class AttatchmentTest extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     *
     * @return void
     */


    public function __construct()
    {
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
                'userName' => 'test',
                'code' => 123456,
            ])
            ->attach(storage_path('app/123.pdf'), [
                'as' => 'testing.pdf',
                'mime' => 'application/pdf',
            ]);
        ;
    }
}
