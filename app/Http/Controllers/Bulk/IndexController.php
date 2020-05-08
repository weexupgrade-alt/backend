<?php

namespace App\Http\Controllers\Bulk;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class IndexController extends Controller
{
    public function index()
    {
        $user = \Auth::user();

        if ($user->can_use_bulk_service) {
            return view('bulk.index.index', [
                'user' => $user
            ]);
        }

        return view('bulk.index.deny');
    }
}
