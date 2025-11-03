<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/6
 * Time: 下午10:28
 */

namespace App\Http\Controllers\Home;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\SupportTicketsController as TraitsSupportTicketsController;
use App\Http\Requests\Home\SupportTicketsController\IndexRequest;
use App\Http\Requests\Home\SupportTicketsController\ShowRequest;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\SupportTicket;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SupportTicketsController extends BaseController
{
    use TraitsSupportTicketsController;

    public function index(IndexRequest $request)
    {
        /** @var \App\User $user */
        $user = \Auth::user();

        if (!$user->support_tickets) {
            return $this->response(['redirect' => 'user.dashboard'], __("exceptions.unactivated-support-ticket-service"), 422);
        }

        $queryUserId = $request->input('queryUserId');
        $queryStatus = $request->input('queryStatus');
        $queryTicketIds = $request->input('queryTicketIds');
        $queryDateRange = $request->input('queryDateRange');
        $queryCatgory = $request->input('queryCatgory');

        // 精确查询移除时间限制
        $removeTime = false;

        // 默认时间查询范围：最近三个月
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

        $query = SupportTicket::query()
            ->where('main_ticket', true)
            ->where('user_id', $user->id);

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $fromDate = Carbon::parse($startDate)->startOfDay();
            $toDate = Carbon::parse($endDate)->endOfDay();

            // 限制最大查询范围为3个月
            if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                throw new LogicException(Helper::trans('support-tickets.index.time-range-exceeded'));
            }
        }

        if ($queryUserId && is_numeric($queryUserId)) {
            $query->where('user_id', $queryUserId);
        }

        if ($queryStatus) {
            $query->where('status', $queryStatus);
        }

        if ($queryTicketIds) {
            $query->whereIn('ticket_id', explode(',', $queryTicketIds));
            // 根据工单ID查询，属于精确查询，不用限制时间了
            $removeTime = true;
        }

        // 应用时间过滤：如果不是精准查询，则应用时间范围限制
        if (!$removeTime) {
            $query->whereBetween('created_at', [$fromDate, $toDate]);
        }

        if ($queryCatgory) {
            $query->where(function ($query) use ($queryCatgory) {
                $query->where('catgory', $queryCatgory)->orWhere('subcatgory', $queryCatgory);
            });
        }

        $tickets = $query->orderBy('ticket_id', 'desc')->paginate(request('perPage', 20));

        return $this->response($tickets);
    }

    public function show($id, ShowRequest $request)
    {
        /** @var \App\User $user */
        $user = \Auth::user();
        /** @var SupportTicket $last_ticket */
        $last_ticket = SupportTicket::query()->where('user_id', $user->id)->find($id);
        $ticket = SupportTicket::where('ticket_id', $last_ticket->ticket_id)
            ->orderBy('created_at', 'DESC')
            ->get();

        return $this->response(compact('ticket', 'last_ticket'));
    }

    public function create()
    {
        /** @var \App\User $user */
        $user = \Auth::user();

        if (!$user->support_tickets) {
            return $this->response(['redirect' => 'user.dashboard'], __("exceptions.unactivated-support-ticket-service"), 422);
        }

        return $this->response();
    }

    public function store(Request $request)
    {
        /** @var \App\User $user */
        $user = \Auth::user();
        // 验证下追踪号的准确性
        $request->validate(
            GeneralParameterValidationParams::validateTrackingNumber()['rule'],
            GeneralParameterValidationParams::validateTrackingNumber()['message']
        );
        $data = $request->all();
        $ticketId = SupportTicket::calcTicketId($user->id);

        $data = array_merge($data, [
            'user_id' => $user->id,
            'sender_id' => $user->id,
            'receiver_id' => 'system',
            'ticket_id' => $ticketId,
            'main_ticket' => true
        ]);

        SupportTicket::create($data);

        return $this->response();
    }

    public function reply(Request $request)
    {
        /** @var \App\User $user */
        $user = \Auth::user();
        $data = $request->only(['content', 'images', 'ticket_id']);

        $ticket = SupportTicket::ticketGroup($data['ticket_id'])
            ->where('user_id', $user->id)
            ->firstOrFail();

        $data = array_merge($data, [
            'user_id' => $ticket->user_id,
            'sender_id' => $ticket->user_id,
            'receiver_id' => 'system',
            'ticket_id' => $ticket->ticket_id,
            'title' => $ticket->title,
            'tracking_number' => $ticket->tracking_number,
            'order_number' => $ticket->order_number,
            'serial_number' => $ticket->serial_number,
        ]);

        SupportTicket::create($data);
        SupportTicket::ticketGroup($data['ticket_id'])->update([
            'status' => SupportTicket::TICKET_CLIENT_REPLY
        ]);

        return $this->response();
    }

    public function close(Request $request)
    {
        /** @var \App\User $user */
        $user = \Auth::user();
        /** @var SupportTicket $last_ticket */
        $last_ticket = SupportTicket::query()->where('user_id', $user->id)->find($request->input('id'));

        SupportTicket::ticketGroup($last_ticket->ticket_id)->each(function ($item) {
            $item->status = SupportTicket::TICKET_CLOSED;
            $item->save();
        });

        return $this->response();
    }

    public function reopen(Request $request)
    {
        /** @var \App\User $user */
        $user =  \Auth::user();
        /** @var SupportTicket $last_ticket */
        $last_ticket = SupportTicket::query()->where('user_id', $user->id)->find($request->input('id'));
        SupportTicket::ticketGroup($last_ticket->ticket_id)->update([
            'status' => SupportTicket::TICKET_CREATED
        ]);

        return $this->response();
    }


    /**
     * 分类选择
     * @param Request $request
     * @param         $category
     *
     * @return \Illuminate\Http\JsonResponse
     */
    protected function chooseCategory(Request $request, $category)
    {
        $subCategory = config('support_tickets_category.sub_catgory');

        foreach ($subCategory as $key => $val) {
            if ($key == $category) {
                return $this->response($val);
            }
        }
    }
}
