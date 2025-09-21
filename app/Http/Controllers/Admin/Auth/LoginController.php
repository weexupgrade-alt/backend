<?php

namespace App\Http\Controllers\Admin\Auth;

use App\AdminUser;
use App\Commodity;
use App\Http\Controllers\Controller;
use App\Models\AdminLogin;
use App\User;
use App\Helper;
use App\Http\Requests\Admin\Auth\LoginController\LoginAsOtherAdminRequest;
use App\Warehouse;
use Auth;
use Illuminate\Http\Request;

class LoginController extends Controller
{
    public function login(Request $request)
    {
        $credentials = request(['username', 'password']);
        $source = $request->headers->get('Zipto-Source') == 'PDA' ? 'App' : 'Web';

        /** @psalm-suppress UndefinedInterfaceMethod */
        $token = auth('admin')->attempt($credentials);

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
        /** @var AdminUser $userInfo */
        $userInfo = auth('admin')->user();

        // 获取可用菜单
        $currentWarehouse =  Warehouse::query()->find(Commodity::currentWarehouse());
        /** @psalm-suppress UndefinedMagicPropertyFetch */
        $menuData = $userInfo->role->menues;
        $userInfo->role->makeHidden('menu_keys');

        // 多语言，当前语言为中文时返回 name，英文时返回 name_en
        if (app()->getLocale() == 'en_US') {
            $menuData = array_map(function ($item) {
                $item['children'] = array_map(function ($child) {
                    $child['name'] = $child['name_en'];
                    return $child;
                }, $item['children']);

                $item['name'] = $item['name_en'];
                return $item;
            }, $menuData);
        }

        // 菜单服务过滤配置
        $serviceMenuMap = [
            'has_robot_service' => 'robot-management',
            'has_hybrid_picking' => 'new-sorting-outbound',
            'has_truck_service' => 'truck-service',
        ];
        foreach ($serviceMenuMap as $property => $menuKey) {
            $menuData = $this->filterMenuByService($currentWarehouse, $property, $menuKey, $menuData);
        }
        // 重置数组索引
        $menuData = array_values($menuData);

        /** @psalm-suppress UndefinedInterfaceMethod */
        $userInfo->menuData = $menuData;

        return response()->json($userInfo);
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

    /**
     * 根据服务状态过滤菜单
     */
    private function filterMenuByService($currentWarehouse, $serviceProperty, $menuKey, $menuData)
    {
        if (!$currentWarehouse->$serviceProperty) {
            $menuData = array_filter($menuData, function ($item) use ($menuKey) {
                return $item['key'] != $menuKey;
            });
        }
        return $menuData;
    }
}
