<?php

namespace App\Http\Controllers\Admin\Auth;

use App\AdminUser;
use App\Http\Controllers\Controller;
use App\Models\AdminLogin;
use App\User;
use App\Helper;
use App\Http\Requests\Admin\Auth\LoginController\LoginAsOtherAdminRequest;
use Auth;
use Illuminate\Http\Request;

class LoginController extends Controller
{
    public function login(Request $request)
    {
        $credentials = request(['username', 'password']);
        $source = $request->headers->get('Zipto-Source') == 'PDA' ? 'App' : 'Web';

        if ($source == 'App') { // APP 端登录超时为 30 分钟
            /** @psalm-suppress UndefinedInterfaceMethod  */
            $token = auth('admin')->claims(['exp' => now()->addMinutes(30)])->attempt($credentials);// @phpstan-ignore-line
        } else {
            /** @psalm-suppress UndefinedInterfaceMethod */
            $token = auth('admin')->attempt($credentials);
        }

        if (!$token) {
            return response()->json(['errors' => 'Unauthorized'], 401);
        }

        /** @var AdminUser $admin */
        $admin = auth('admin')->user();
        /** @psalm-suppress UndefinedInterfaceMethod  */
        $payload = auth('admin')->payload(); // @phpstan-ignore-line
        $jti = $payload->get('jti');

        AdminLogin::updateOrCreate(
            [
                'admin_id' => $admin['id'],
                'source' => $source
            ],
            [
                'last_login' => now(), // IssuedAt JWT签发时间
                'jwt_id' => $jti, // JWT唯一标识
            ]
        );

        return $this->respondWithToken($token);
    }

    public function loginAsUser($id)
    {
        $user = User::find($id);

        if (!$token = auth()->guard('web')->login($user)) {
            return response()->json(['errors' => 'Unauthorized'], 401);
        }

        return $this->respondWithToken($token, $user);
    }

    public function loginAsOtherAdmin(LoginAsOtherAdminRequest $request)
    {
        $adminUser = $request->input('adminUser');

        /** @psalm-suppress UndefinedInterfaceMethod */
        if (!$token = auth('admin')->login($adminUser)) { /** @phpstan-ignore-line */
            return response()->json(['errors' => 'Unauthorized'], 401);
        }

        /** @var AdminUser $admin */
        $admin = auth('admin')->user(); // @phpstan-ignore-line
        /** @psalm-suppress UndefinedInterfaceMethod  */
        $payload = auth('admin')->payload();
        $jti = $payload->get('jti');

        AdminLogin::query()->updateOrCreate(
            [
                'admin_id' => $admin['id'],
                'source' => 'Web'
            ],
            [
                'last_login' => now(), // IssuedAt JWT签发时间
                'jwt_id' => $jti, // JWT唯一标识
            ]
        );

        return $this->respondWithToken($token, $adminUser);
    }

    public function me()
    {
        return response()->json(auth('admin')->user());
    }

    public function logout()
    {
        /** @psalm-suppress UndefinedInterfaceMethod */
        auth('admin')->logout();
        return response()->json(['message' => Helper::trans('admin.logout.success')]);
    }

    public function refresh()
    {
        return $this->respondWithToken(auth('admin')->refresh());
    }

    protected function respondWithToken($token, $user = null)
    {
        $user = $user ?: Auth::guard('admin')->user();

        /** @psalm-suppress UndefinedInterfaceMethod */
        return response()->json([
            'access_token' => $token,
            'user' => $user,
            'token_type' => 'bearer',
            'expires_in' => auth('admin')->factory()->getTTL() * 60
        ]);
    }
}
