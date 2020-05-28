<?php

namespace App\Http\Controllers\ReturnPlan;

use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Exceptions\ChargeException;
use App\Helper;
use App\ReturnPlanEntryError;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class ReturnPlanEntryErrorsController extends Controller
{
    public function index(Request $request)
    {
        $state = $request->input('state', 'waiting_for_process');

        $query = ReturnPlanEntryError::query()->with('entry.boxes')
            ->where('user_id', \Auth::user()->id)
            ->orderBy('created_at', 'desc');

        if ($state == 'waiting_for_process') {
            $query->waitingForProcess();
        } else {
            $query->finished();
        }

        $errors = $query->paginate();

        return $this->response(compact('errors', 'state'));
    }

    public function show($id)
    {
        $error = ReturnPlanEntryError::query()->where('user_id', \Auth::user()->id)->find($id);
        return $this->response(compact('error'));
    }

    public function update($id, Request $request)
    {
        $action = $request->input('action');

        $entryError = ReturnPlanEntryError::query()->where('user_id', \Auth::user()->id)->find($id);

        try {
            if ($action == 'discard') {
                $entryError->discard();
            }

            if ($action == 'change-barcode') {
                $entryError->changeBarcode($request->input('new_barcode'));
            }

            if ($action == 'take-photo') {
                $entryError->requestTakePhoto();
            }
        } catch (UserStatementException | ChargeException | LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        }

        return $this->response();
    }
}
