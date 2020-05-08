<?php

namespace App\Http\Controllers;

use App\Helper;
use App\MessageHelper;
use App\SupportTicket;
use App\User;
use Illuminate\Support\Facades\Auth;

class SupportTicketController extends Controller
{
    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $tickets = SupportTicket::select(
            \DB::raw("DISTINCT ON (ticket_id) *")
        )->where('notice_status', 0)->orderBy('ticket_id', 'desc')->get();


        foreach ($tickets as $key => $ticket) {
            $t = SupportTicket::where('ticket_id', $ticket->ticket_id)->where('notice_status', 1)->first();

            if (!$t && time() - strtotime($ticket->created_at) > 1800) {
                MessageHelper::sendSupportNotice($ticket->user_id);
                $ticket->notice_status = 1;
                $ticket->save();
            }
        }
    }
}
