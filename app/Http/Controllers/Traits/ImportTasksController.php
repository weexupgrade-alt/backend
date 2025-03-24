<?php

namespace App\Http\Controllers\Traits;

use App\Http\Requests\Traits\ImportTasksController\ShowRequest;
use App\Http\Requests\Traits\ImportTasksController\StoreRequest;
use App\ImportTask;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

trait ImportTasksController
{
    public function store(StoreRequest $request)
    {
        $task = $this->buildImportTaskFromRequest($request);
        $task->save();

        return response()->json([
            'id' => $task->id
        ]);
    }

    public function show($id, ShowRequest $request)
    {
        $task = ImportTask::query()->findOrFail($id);

        return response()->json([
            'status' => $task->status,
            'started_at' => $task->started_at,
            'terminate_message' => $task->terminate_message,
            'ended_at' => $task->ended_at
        ]);
    }

    /**
     * @param Request $request
     * @return ImportTask
     */
    protected function buildImportTaskFromRequest(Request $request)
    {
        $type = $request->input('type');
        $file = $request->file('file');

        $path = Storage::disk('local')->put('imports', $file);

        $task = new ImportTask();
        $task->type = $type;
        $task->file_path = $path;

        if ($params = $request->input('params')) {
            $task->params = json_decode($params);
        }

        return $task;
    }
}
