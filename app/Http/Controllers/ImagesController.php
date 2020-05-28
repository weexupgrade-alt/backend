<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Traits\ImagesToPdf;
use App;

class ImagesController extends Controller
{
    use ImagesToPdf;

    public function toPdf(Request $request)
    {
        $imageUrls = $request->input('image-urls', null);
        if ($request->isJson()) {
            $imageUrls = $request->json('image-urls');
        }

        if (is_null($imageUrls) || count($imageUrls) == 0) {
            return response()->json('image urls be empty');
        }

        $file = $this->imagesToPdf($imageUrls);
        $redirect = '/labels-dir/' . basename($file);

        return $this->response(compact('redirect'));
    }
}
