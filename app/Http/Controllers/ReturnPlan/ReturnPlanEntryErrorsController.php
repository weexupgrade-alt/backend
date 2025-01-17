<?php

namespace App\Http\Controllers\ReturnPlan;

use App\Exceptions\ChargeException;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReturnPlan\ReturnPlanEntryErrorsController\IndexRequest;
use App\Http\Requests\ReturnPlan\ReturnPlanEntryErrorsController\ShowRequest;
use App\Http\Requests\ReturnPlan\ReturnPlanEntryErrorsController\UpdateRequest;
use App\ReturnPlanEntryError;
use Illuminate\Http\Request;

class ReturnPlanEntryErrorsController extends Controller
{
    public function index(IndexRequest $request)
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

        return $this->response($errors);
    }

    public function show($id, ShowRequest $request)
    {
        $error = ReturnPlanEntryError::query()->where('user_id', \Auth::user()->id)->find($id);
        return $this->response($error);
    }

    public function update($id, UpdateRequest $request)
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
