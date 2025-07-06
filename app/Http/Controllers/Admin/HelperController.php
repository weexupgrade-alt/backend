<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\Http\Requests\Admin\HelperController\FormatTrackingRequest;

class HelperController extends BaseController
{
    public function formatTracking(FormatTrackingRequest $request)
    {
        $trackingNo = $request->input('trackingNo');

        $formatedTrackingNo = Helper::formatTracking($trackingNo);

        return $this->response($formatedTrackingNo);
    }
}
