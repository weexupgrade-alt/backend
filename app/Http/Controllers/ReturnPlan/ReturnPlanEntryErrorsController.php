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

        return view('return-plan.errors.index', compact('errors', 'state'));
    }

    public function show($id)
    {
        $error = ReturnPlanEntryError::query()->where('user_id', \Auth::user()->id)->find($id);
        return view('return-plan.errors.show', compact('error'));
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
            Helper::flashMessage($e->getMessage(), 'danger');
            return back();
        }

        Helper::flashMessage('处理成功');
        return back();
    }
}
