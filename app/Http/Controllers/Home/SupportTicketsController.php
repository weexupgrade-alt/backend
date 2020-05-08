<?php

/**
 * Created by PhpStorm.
 * User: iannil
 * Date: 2017/8/6
 * Time: 下午10:28
 */

namespace App\Http\Controllers\Home;

use App\SupportTicket;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SupportTicketsController extends BaseController
{
    public function index(Request $request)
    {
        $user = \Auth::user();

        if (!$user->support_tickets) {
            return view('bulk.index.deny');
        }

        $queryUserId = $request->input('queryUserId');
        $queryStatus = $request->input('queryStatus');
        $queryTicketId = $request->input('queryTicketId');
        $queryDateRange = $request->input('queryDateRange');
        $queryCatgory = $request->input('queryCatgory');

        $query = SupportTicket::select(
            \DB::raw("DISTINCT ON (ticket_id) *")
        )->where('user_id', $user->id);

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

        return view('home.support-tickets.index', compact(
            'tickets',
            'queryUserId',
            'queryStatus',
            'queryDateRange',
            'queryTicketId',
            'startDate',
            'endDate',
            'queryCatgory'
        ));
    }

    public function show($id)
    {
        $last_ticket = SupportTicket::where('user_id', \Auth::user()->id)->find($id);
        $ticket = SupportTicket::where('ticket_id', $last_ticket->ticket_id)
            ->orderBy('created_at', 'DESC')
            ->get();

        return view('home.support-tickets.show', compact('ticket', 'last_ticket'));
    }

    public function create()
    {
        $user = \Auth::user();

        if (!$user->support_tickets) {
            return view('bulk.index.deny');
        }

        $list = config('support_tickets_category');
        return view('home.support-tickets.create');
    }

    public function store(Request $request)
    {
        $data = $request->all();
        $ticketId = SupportTicket::calcTicketId(\Auth::user()->id);

        if ($request->hasFile('images')) {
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
            'user_id' => \Auth::user()->id,
            'sender_id' => \Auth::user()->id,
            'receiver_id' => 'system',
            'ticket_id' => $ticketId,
        ]);

        SupportTicket::create($data);

        return back()->with('message', '创建成功');
    }

    public function reply(Request $request)
    {
        $data = $request->only(['content', 'ticket_id']);

        $ticket = SupportTicket::ticketGroup($data['ticket_id'])
            ->where('user_id', \Auth::user()->id)
            ->firstOrFail();

        if ($request->hasFile('images')) {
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
            'sender_id' => $ticket->user_id,
            'receiver_id' => 'system',
            'ticket_id' => $ticket->ticket_id,
            'title' => $ticket->title
        ]);

        SupportTicket::create($data);
        SupportTicket::ticketGroup($data['ticket_id'])->update([
            'status' => SupportTicket::TICKET_CLIENT_REPLY
        ]);

        return back()->with('message', '回复成功');
    }

    public function close(Request $request)
    {
        $last_ticket = SupportTicket::where('user_id', \Auth::user()->id)->find($request->input('id'));
        SupportTicket::ticketGroup($last_ticket->ticket_id)->update([
            'status' => SupportTicket::TICKET_CLOSED
        ]);

        return back()->with('message', '关闭成功');
    }

    public function reopen(Request $request)
    {
        $last_ticket = SupportTicket::where('user_id', \Auth::user()->id)->find($request->input('id'));
        SupportTicket::ticketGroup($last_ticket->ticket_id)->update([
            'status' => SupportTicket::TICKET_CREATED
        ]);

        return back()->with('message', '重新打开成功');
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
                return response()->json($val);
            }
        }
    }
}
