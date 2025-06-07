<?php

namespace App\Http\Controllers\External;

use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Models\ExternalShortLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use App\Helper;

class ShortLinkController extends Controller
{
    protected function getLink(string $code): ExternalShortLink
    {
        ExternalShortLink::setOutdatedInvalid();
        $link = ExternalShortLink::where('code', $code)->first();
        if (empty($link) || !$link->isValid()) {
            throw new LogicException(Helper::trans('short-link.get-link.invalid-or-expired'));
        }
        return $link;
    }
    public function index(string $code): RedirectResponse|Redirector
    {
        $link = $this->getLink($code);
        if (empty($link->redirect_to)) {
            throw new LogicException(Helper::trans('short-link.index.cannot-redirect'));
        }
        return redirect($link->redirect_to);
    }
}
