<?php

namespace App\Http\Controllers\Home;

use Illuminate\Http\Request;

class MessagesController extends BaseController
{
    use \App\Http\Controllers\Traits\MessagesController;

    public function readall(Request $request)
    {
        $ids = $request->input('ids', []);

        if (empty($ids)) {
            throw new LogicException('选择阅读的站内信为空 无法阅读');
        }

        \DB::transaction(function () use ($ids) {
            foreach ($ids as $id) {
                $this->read($id);
            }
        });

        return $this->response([], '阅读成功');
    }
}
