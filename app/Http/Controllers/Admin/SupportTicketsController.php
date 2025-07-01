<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/6
 * Time: 下午10:28
 */

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\Http\Controllers\Traits\SupportTicketsController as TraitsSupportTicketsController;
use App\MessageHelper;
use App\SupportTicket;
use App\User;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SupportTicketsController extends BaseController
{
    use TraitsSupportTicketsController;

    public function index(Request $request)
    {
        $this->validate($request, [
            'userId' => 'integer',
        ]);
        $userId = $request->input('userId');
        $queryStatus = $request->input('queryStatus');
        $queryTicketIds = $request->input('queryTicketIds');
        $queryDateRange = $request->input('queryDateRange');
        $queryCatgory = $request->input('queryCatgory');
        $perPage = (int) $request->input('perPage', 20);


        $query  = SupportTicket::query()
            ->where('main_ticket', true);

        $startDate = null;
        $endDate = null;

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $query->whereBetween('created_at', [$from, $to]);
        }

        if ($userId && is_numeric($userId)) {
            $query->where('user_id', $userId);
        }

        if ($queryStatus) {
            $query->where('status', $queryStatus);
        }

        if ($queryTicketIds) {
            $query->whereIn('ticket_id', explode(',', $queryTicketIds));
        }

        if ($queryCatgory) {
            $query->where(function ($query) use ($queryCatgory) {
                $query->where('catgory', $queryCatgory)->orWhere('subcatgory', $queryCatgory);
            });
        }

        $tickets = $query->orderBy('ticket_id', 'desc')->paginate($perPage);
        return $this->response($tickets);
    }

    public function show($id)
    {
        /** @var SupportTicket $last_ticket */
        $last_ticket = SupportTicket::query()->find($id);

        $ticket = SupportTicket::query()->ticketGroup($last_ticket->ticket_id)
            ->orderBy('created_at', 'DESC')
            ->get();

        return $this->response(compact('ticket', 'last_ticket'));
    }

    public function reply(Request $request)
    {
        $data = $request->only(['content', 'ticket_id', 'images']);

        if (empty($data['content'])) {
            return $this->response([], Helper::trans('support-tickets.reply.content-required'), 422);
        }

        $ticket = SupportTicket::query()->ticketGroup($data['ticket_id'])->firstOrFail();

        if ($ticket->subcatgory && $ticket->subcatgory == Helper::trans('support-ticket.categories.commodity-operation-photograph')) {
            $ticket->imageCount = count($data['images']);
        }

        $data = array_merge($data, [
            'user_id' => $ticket->user_id,
            'sender_id' => 'system',
            'receiver_id' => $ticket->user_id,
            'ticket_id' => $ticket->ticket_id,
            'title' => $ticket->title,
            'tracking_number' => $ticket->tracking_number,
            'order_number' => $ticket->order_number,
            'serial_number' => $ticket->serial_number,
        ]);

        SupportTicket::create($data);
        SupportTicket::query()->ticketGroup($data['ticket_id'])->update([
            'status' => SupportTicket::TICKET_SYSTEM_REPLY
        ]);

        MessageHelper::createNewSupportTicketReplyMessage($ticket->user_id);

        return $this->response();
    }

    public function close(Request $request)
    {
        /** @var SupportTicket $last_ticket */
        $last_ticket = SupportTicket::find($request->input('id'));
        SupportTicket::query()->ticketGroup($last_ticket->ticket_id)->each(function ($item) {
            $item->status = SupportTicket::TICKET_CLOSED;
            $item->save();
        });
        return $this->response();
    }


    public function changeStatus(Request $request)
    {
        /** @var SupportTicket $last_ticket */
        $last_ticket = SupportTicket::query()->find($request->input('id'));
        $status = $request->status;

        SupportTicket::query()->ticketGroup($last_ticket->ticket_id)
            ->update([
                'status' => $status
            ]);
        return $this->response();
    }

    public function compensate(Request $request, $id)
    {
        /** @var SupportTicket $ticket */
        $ticket = SupportTicket::query()->find($id);

        if ($request->isMethod('post')) {
            if ($ticket->status == SupportTicket::TICKET_CLOSED) {
                return $this->response([], Helper::trans('support-tickets.compensate.ticket-closed'), 422);
            }

            $user = User::find($ticket->user_id);
            $amount = $request->get('money');
            $currency = $request->get('currency');
            if (empty($currency)) {
                return $this->response([], Helper::trans('support-tickets.compensate.currency-required'), 422);
            }
            if (!in_array($currency, Warehouse::getCurrencyList())) {
                return $this->response([], Helper::trans('support-tickets.compensate.currency-invalid'), 422);
            }

            $remark = Helper::trans('support-tickets.compensate.remark.support-ticket') . "：" . $ticket->ticket_id . ", ";
            if ($ticket->order_number) {
                $remark .= Helper::trans('support-tickets.compensate.remark.order-number') . "：" . $ticket->order_number;
            }

            if ($ticket->serial_number) {
                $remark .= Helper::trans('support-tickets.compensate.remark.serial-number') . "：" . $ticket->serial_number;
            }

            $remark .= Helper::trans('support-tickets.compensate.remark.compensate');

            $user->addBalance($amount, $remark, $currency, false, null);

            $ticket->compensate_status = 1;
            $ticket->compensate_time = Carbon::now()->toDateTimeString();
            $ticket->save();
            return $this->response();
        } else {
            return $this->response([
                'ticket' => $ticket
            ]);
        }
    }
}
