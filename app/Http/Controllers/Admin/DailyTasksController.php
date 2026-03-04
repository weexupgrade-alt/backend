<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use App\Models\DailyTask;
use Illuminate\Support\Facades\DB;
use App\Console\Commands\Sys\Charge\AutoOutboundEveryday;
use App\Services\Business\BackendTask\BTaskDailyTaskAutoOutbound;
use App\Services\Business\BackendTask\BTaskDailyTaskAutoOutboundOn1;
use App\Console\Commands\Sys\Charge\AutoOutboundWaitingForSortAndSortingOrders;
use App\Exceptions\LogicException;

class DailyTasksController extends BaseController
{
    public function index(Request $request)
    {
        $query = DailyTask::query();

        // 过滤条件
        if ($request->has('type')) {
            $query->where('type', $request->input('type'));
        }
        if ($request->has('state')) {
            $query->where('state', $request->input('state'));
        }
        if ($request->has('admin_id')) {
            $query->where('admin_id', $request->input('admin_id'));
        }

        $perPage = $request->input('per_page', 50);
        $tasks = $query->orderBy('id', 'desc')->paginate($perPage);

        return $this->response($tasks);
    }
    /**
     * 每日自动出库
     */
    public function autoOutbound(Request $request)
    {
        $file = $request->input('file');

        if (!$file) {
            // @codingStandardsIgnoreLine
            throw new LogicException("请上传文件");
        }

        try {
            $verify = Artisan::call(AutoOutboundEveryday::class, [
                '--file' => Helper::ossUrl($file),
                '--verify' => true
            ]);
            $verifyResult = Artisan::output();
        } catch (\Throwable $e) {
            $verify = -1;
            $verifyResult = $e->getMessage();
        }

        $task = new DailyTask();
        $task->file_url = Helper::ossPath($file);
        $task->type = DailyTask::TYPE_AUTO_OUTBOUND;
        $task->admin_id = auth('admin')->id();
        $task->verify_result = $verifyResult;
        try {
            DB::transaction(function () use (&$task, $verify) {
                if ($verify != 0) {
                    $task->state = DailyTask::STATE_INVALID;
                    $task->save();
                    return;
                }

                $task->state = DailyTask::STATE_PROCESSING;
                $task->save();

                $admin = auth('admin')->user();

                DB::afterCommit(function () use ($task, $admin) {
                    $btask = BTaskDailyTaskAutoOutbound::makeNew([$task->id], $admin);
                    $btask->dispatch('backend_task_daily_task');
                });
            });

            return $this->response(['task' => $task]);
        } catch (\Throwable $e) {
            $task->state = DailyTask::STATE_FAILED;
            $task->execute_result = $e->getMessage();
            $task->save();

            // @codingStandardsIgnoreLine
            throw new LogicException("任务创建失败：" . $e->getMessage());
        }
    }

    /**
     * 每日自动出库 on1 仓库
     */
    public function autoOutboundOn1(Request $request)
    {
        $file = $request->input('file');

        if (!$file) {
            // @codingStandardsIgnoreLine
            throw new LogicException("请上传文件");
        }

        try {
            $verify = Artisan::call(AutoOutboundWaitingForSortAndSortingOrders::class, [
                '--file' => Helper::ossUrl($file),
                '--verify' => true
            ]);
            $verifyResult = Artisan::output();
        } catch (\Throwable $e) {
            $verify = -1;
            $verifyResult = $e->getMessage();
        }
        $task = new DailyTask();
        $task->file_url = Helper::ossPath($file);
        $task->type = DailyTask::TYPE_AUTO_OUTBOUND_ON1;
        $task->admin_id = auth('admin')->id();
        $task->verify_result = $verifyResult;
        try {
            DB::transaction(function () use (&$task, $verify) {
                if ($verify != 0) {
                    $task->state = DailyTask::STATE_INVALID;
                    $task->save();
                    return;
                }

                $task->state = DailyTask::STATE_PROCESSING;
                $task->save();

                $admin = auth('admin')->user();

                DB::afterCommit(function () use ($task, $admin) {
                    $btask = BTaskDailyTaskAutoOutboundOn1::makeNew([$task->id], $admin);
                    $btask->dispatch('backend_task_daily_task');
                });
            });

            return $this->response(['task' => $task]);
        } catch (\Throwable $e) {
            $task->state = DailyTask::STATE_FAILED;
            $task->execute_result = $e->getMessage();
            $task->save();

            // @codingStandardsIgnoreLine
            throw new LogicException("任务创建失败：" . $e->getMessage());
        }
    }
}
