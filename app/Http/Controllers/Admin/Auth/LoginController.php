<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Helper;
use Auth;
use JWTAuth;
use App\User;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Exceptions\JWTException;

class LoginController extends Controller
{
    public function login(Request $request)
    {
        $credentials = request(['username', 'password']);

        if (!$token = auth('admin')->attempt($credentials)) {
            return response()->json(['errors' => 'Unauthorized'], 401);
        }

        Helper::writeLog('zpc-login-log', $token);
        return $this->respondWithToken($token);
    }

    public function loginAsUser($id)
    {
        $user = User::find($id);

        if (!$token = auth()->login($user)) {
            return response()->json(['errors' => 'Unauthorized'], 401);
        }

        return $this->respondWithToken($token, $user);
    }

    public function me()
    {
        return response()->json(auth('admin')->user());
    }

    public function logout()
    {
        auth('admin')->logout();
        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function refresh()
    {
        return $this->respondWithToken(auth('admin')->refresh());
    }

    protected function respondWithToken($token, $user = null)
    {
        $user = $user ?: Auth::guard('admin')->user();

        return response()->json([
            'access_token' => $token,
            'user' => $user,
            'token_type' => 'bearer',
            'expires_in' => auth('admin')->factory()->getTTL() * 60
        ]);
    }
}
