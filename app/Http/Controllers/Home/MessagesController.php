<?php

namespace App\Http\Controllers\Home;

use App\Message;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use Illuminate\Support\Facades\Auth;

class MessagesController extends BaseController
{
    use \App\Http\Controllers\Traits\MessagesController;

    public function readall(Request $request)
    {
        $ids = $request->input('ids', []);

        if (empty($ids)) {
            throw new LogicException('选择阅读的站内信为空 无法阅读');
        }

        if (!is_array($ids) && str_contains($ids, ',')) {
            $ids = str_replace(' ', '', $ids);
            $ids = explode(',', $ids);
        }

        Message::query()
            ->where('recipient_id', Auth::user()->id)
            ->whereIn('id', $ids)
            ->get()
            ->each(function ($message) {
                $message->status = Message::STATUS_READ;
                $message->save();
            });

        $unreadMessageCount = Message::query()->where('recipient_id', Auth::user()->id)->count();

        return $this->response([
            'unreadMessageCount' => $unreadMessageCount,
        ], '阅读成功');
    }
}
