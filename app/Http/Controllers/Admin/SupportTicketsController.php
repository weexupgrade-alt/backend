<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/6
 * Time: 下午10:28
 */

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\MessageHelper;
use App\SupportTicket;
use App\User;
use Carbon\Carbon;
use App\Services\Charge\Manager\ChargeManager;
use Illuminate\Http\Request;

class SupportTicketsController extends BaseController
{
    public function index(Request $request)
    {
        $queryUserId = $request->input('queryUserId');
        $queryStatus = $request->input('queryStatus');
        $queryTicketId = $request->input('queryTicketId');
        $queryDateRange = $request->input('queryDateRange');
        $queryCatgory = $request->input('queryCatgory');
        $query  = SupportTicket::select(
            \DB::raw("DISTINCT ON (ticket_id) *")
        );

        $startDate = null;
        $endDate = null;

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $query->whereBetween('created_at', [$from, $to]);
        }

        if ($queryUserId && is_numeric($queryUserId)) {
            $query->where('user_id', $queryUserId);
        }

        if ($queryStatus) {
            $query->where('status', $queryStatus);
        }

        if ($queryTicketId) {
            $query->where('ticket_id', $queryTicketId);
        }

        if ($queryCatgory) {
            $query->where(function ($query) use ($queryCatgory) {
                $query->where('catgory', $queryCatgory)->orWhere('subcatgory', $queryCatgory);
            });
        }

        $tickets = $query->orderBy('ticket_id', 'desc')->paginate(20);
        return view('admin.support-tickets.index', compact('tickets', 'queryUserId', 'queryStatus', 'queryDateRange', 'queryTicketId', 'startDate', 'endDate', 'queryCatgory'));
    }

    public function show($id)
    {
        $last_ticket = SupportTicket::find($id);

        $ticket = SupportTicket::ticketGroup($last_ticket->ticket_id)
            ->orderBy('created_at', 'DESC')
            ->get();

        return view('admin.support-tickets.show', compact('ticket', 'last_ticket'));
    }

    public function reply(Request $request)
    {
        $data = $request->only(['content', 'ticket_id']);

        if (empty($data['content'])) {
            Helper::flashMessage('请填写回复内容', 'danger');
            return back();
        }

        $ticket = SupportTicket::ticketGroup($data['ticket_id'])->firstOrFail();

        if ($request->hasFile('images')) {
            if ($ticket->subcatgory && $ticket->subcatgory == '产品拍照') {
                $ticket->imageCount = count($request->images);

                $chargeManager = $ticket->getChargeManager();
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_MUTIPLE, true);
            }

            foreach ($request->images as $image) {
                $data['images'][] = $image->store('images', 'qiniu');
            }
        }

        if (isset($data['images'])) {
            foreach ($data['images'] as $key => $val) {
                if (is_object($val)) {
                    unset($data['images'][$key]);
                }
            }
        }

        $data = array_merge($data, [
            'user_id' => $ticket->user_id,
            'sender_id' => 'system',
            'receiver_id' => $ticket->user_id,
            'ticket_id' => $ticket->ticket_id,
            'title' => $ticket->title
        ]);

        SupportTicket::create($data);
        SupportTicket::ticketGroup($data['ticket_id'])->update([
            'status' => SupportTicket::TICKET_SYSTEM_REPLY
        ]);

        MessageHelper::createNewSupportTicketReplyMessage($ticket->user_id);

        return back()->with('message', '回复成功');
    }

    public function close(Request $request)
    {
        $last_ticket = SupportTicket::find($request->input('id'));
        SupportTicket::ticketGroup($last_ticket->ticket_id)->update([
            'status' => SupportTicket::TICKET_CLOSED
        ]);

        return back()->with('message', '关闭成功');
    }


    public function changeStatus(Request $request)
    {
        $last_ticket = SupportTicket::find($request->input('id'));
        $status = $request->status;

        SupportTicket::ticketGroup($last_ticket->ticket_id)
            ->update([
                'status' => $status
            ]);
        return back()->with('message', '操作成功');
    }

    public function compensate(Request $request, $id)
    {
        $ticket = SupportTicket::find($id);

        if ($request->isMethod('post')) {
            $user = User::find($ticket->user_id);
            $amount = $request->get('money');
            $remark = "工单：" . $ticket->ticket_id . ", ";
            if ($ticket->order_number) {
                $remark .= "订单：" . $ticket->order_number;
            }

            if ($ticket->serial_number) {
                $remark .= "流水单：" . $ticket->serial_number;
            }

            $remark .= "赔付";

            $user->addBalance($amount, $remark, null);

            $ticket->compensate_status = 1;
            $ticket->compensate_time = Carbon::now()->toDateTimeString();
            $ticket->save();
            return back()->with('message', '赔付成功');
        } else {
            return view('admin.support-tickets.compensate', [
                'ticket' => $ticket
            ]);
        }
    }
}
