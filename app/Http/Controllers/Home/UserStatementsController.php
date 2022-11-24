<?php

namespace App\Http\Controllers\Home;

use Illuminate\Http\Request;
use Auth;

class UserStatementsController extends BaseController
{
    public function index(Request $request)
    {
        $service = app('user_panel');

        $warehouse_id   = $request->input('warehouse_id');
        $statement_id   = $request->input('statement_id');
        $order_id       = $request->input('order_id');
        $direction      = $request->input('direction');
        $created_from   = $request->input('created_from');
        $created_to     = $request->input('created_to');
        $page           = $request->input('page', 1);
        $per_page       = $request->input('per_page', 50);

        $query = [
            'user_id'   => Auth::user()->id,
            'page'      => $page,
            'per_page'  => $per_page,
        ];
        $warehouse_id && $query['warehouse_id'] = $warehouse_id;
        $statement_id && $query['statement_id'] = $statement_id;
        $order_id && $query['order_id'] = $order_id;
        $direction && $query['direction'] = $direction;
        if ($created_from && $created_to) {
            $query['created_from'] = $created_from;
            $query['created_to'] = $created_to;
        }
        $res = $service->getStatements($query);

        return $this->response([
            'data' => $res['statements'],
            'meta' => [
                'total' => $res['total_count'],
                'type' => 'pagination',
            ],
        ]);
    }

    public function export(Request $request)
    {
        $service = app('user_panel');

        $warehouse_id   = $request->input('warehouse_id');
        $statement_id   = $request->input('statement_id');
        $order_id       = $request->input('order_id');
        $direction      = $request->input('direction');
        $created_from   = $request->input('created_from');
        $created_to     = $request->input('created_to');
        $page           = $request->input('page');
        $per_page       = $request->input('per_page');

        $query = [
            'user_id'   => Auth::user()->id
        ];

        $warehouse_id   && $query['warehouse_id'] = $warehouse_id;
        $statement_id   && $query['statement_id'] = $statement_id;
        $order_id       && $query['order_id'] = $order_id;
        $direction      && $query['direction'] = $direction;
        $page           && $query['page'] = $page;
        $per_page       && $query['per_page'] = $per_page;

        if ($created_from && $created_to) {
            $query['created_from']  = $created_from;
            $query['created_to']    = $created_to;
        }

        $fileName = $query['user_id'];
        foreach ($query as $k => $v) {
            if (!in_array($k, ['page', 'per_page', 'user_id'])) {
                $fileName .= '-'.$v;
            }
        }
        $fileName .= '-statements.csv';
        $res = $service->statementsExport($query);

        return \response()->streamDownload(function () use ($res)
        {
            echo $res;
        }, $fileName);
    }



    public function bill(Request $request)
    {
        $service = app('user_panel');

        $has_paid           = $request->input('has_paid');
        $period_started_at  = $request->input('period_started_at');
        $period_ended_at    = $request->input('period_ended_at');
        $billed_started_at  = $request->input('billed_started_at');
        $billed_ended_at    = $request->input('billed_ended_at');
        $page               = $request->input('page', 1);
        $per_page           = $request->input('per_page', 50);

        $query = [
            'user_id'   => Auth::user()->id,
            'page'      => $page,
            'per_page'  => $per_page,
        ];
        null != $has_paid && $query['has_paid'] = (bool)$has_paid;
        if ($period_started_at && $period_ended_at) {
            $query['period_started_at'] = $period_started_at;
            $query['period_ended_at'] = $period_ended_at;
        }
        if ($billed_started_at && $billed_ended_at) {
            $query['billed_started_at'] = $billed_started_at;
            $query['billed_ended_at'] = $billed_ended_at;
        }

        $res = $service->getBills($query);

        return $this->response([
            'data' => $res['bills'],
            'meta' => [
                'total' => $res['total_count'],
                'type' => 'pagination',
            ],
        ]);
    }

    public function invoicesExportByUuid(Request $request)
    {
        $service = app('user_panel');

        $bill_uuid = $request->bill_uuid;

        $res = $service->invoicesExportByUuid($bill_uuid);

        return $res->getBody();
    }
}
