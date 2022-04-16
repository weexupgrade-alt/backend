<?php

namespace App\Http\Controllers\Home;

use Illuminate\Http\Request;
use App\Exceptions\LogicException;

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

        \DB::transaction(function () use ($ids) {
            foreach ($ids as $id) {
                $this->read($id);
            }
        });

        $response = app('message_server')->getUnreadMessageCount($this->currentUserIdentification());
        $unreadMessageCount = $response ? $response['data'] : 0;

        return $this->response([
            'unreadMessageCount' => $unreadMessageCount,
        ], '阅读成功');
    }
}
