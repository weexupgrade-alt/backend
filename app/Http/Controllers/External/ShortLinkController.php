<?php

namespace App\Http\Controllers\External;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Models\ExternalShortLink;

class ShortLinkController extends Controller
{
    protected function getLink($code)
    {
        if (empty($code)) {
            throw new LogicException('Code无效');
        }
        ExternalShortLink::setOutdatedInvalid();
        $link = ExternalShortLink::where('code', $code)->first();
        if (empty($link) || !$link->isValid()) {
            throw new LogicException('链接无效或已过期');
        }

        return $link;
    }
    public function index($code)
    {
        $link = $this->getLink($code);
        if (empty($link->redirect_to)) {
            throw new LogicException('该链接无法跳转');
        }
        return redirect($link->redirect_to);
    }
}
