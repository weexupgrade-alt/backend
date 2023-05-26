<?php

namespace App\Http\Controllers\External;

use App\Http\Controllers\Controller;
use App\Exceptions\LogicException;
use App\Models\ExternalShortLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;

class ShortLinkController extends Controller
{
    protected function getLink(string $code): ExternalShortLink
    {
        ExternalShortLink::setOutdatedInvalid();
        $link = ExternalShortLink::where('code', $code)->first();
        if (empty($link) || !$link->isValid()) {
            throw new LogicException('链接无效或已过期');
        }
        return $link;
    }
    public function index(string $code): RedirectResponse|Redirector
    {
        $link = $this->getLink($code);
        if (empty($link->redirect_to)) {
            throw new LogicException('该链接无法跳转');
        }
        return redirect($link->redirect_to);
    }
}
