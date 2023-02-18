<?php

namespace App\Http\Controllers\External;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Models\ExternalShortLink;

class ShortLinkController extends Controller
{
    protected function getLink($code, $setInvalid = true)
    {
        if (empty($code)) {
            throw new LogicException('Invalid link');
        }
        ExternalShortLink::setOutdatedInvalid();
        $link = ExternalShortLink::where('code', $code)->first();
        if (empty($link) || !$link->isValid()) {
            throw new LogicException('Link invalid or Outdated');
        }

        if ($setInvalid) {
            // 短链接失效
            $link->valid = false;
            $link->save();
        }

        return $link;
    }
    public function index($code)
    {
        $link = $this->getLink($code, false);
        if (empty($link->redirect_to)) {
            throw new LogicException('Link can not be redirected');
        }
        return redirect($link->redirect_to);
    }
}
