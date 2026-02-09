<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\UserPanel\ConfirmDiscountsTransferRequest;
use App\Http\Requests\Admin\UserPanel\ConfirmDiscountTestsTransferRequest;
use App\Http\Requests\Admin\UserPanel\ConfirmVendorsTransferRequest;
use App\Http\Requests\Admin\UserPanel\DeleteChargeItemsTransferRequest;
use App\Http\Requests\Admin\UserPanel\ExportStatementsTransferRequest;
use App\Http\Requests\Admin\UserPanel\GetChargeItemsTransferRequest;
use App\Http\Requests\Admin\UserPanel\GetChargePackagesTransferRequest;
use App\Http\Requests\Admin\UserPanel\GetUsersTransferRequest;
use App\Http\Requests\Admin\UserPanel\ResetVendorsTransferRequest;
use App\Http\Requests\Admin\UserPanel\RestDiscountsTransferRequest;
use App\Http\Requests\Admin\UserPanel\SaveChargeItemsTransferRequest;
use App\Http\Requests\Admin\UserPanel\SaveChargePackagesTransferRequest;
use App\Http\Requests\Admin\UserPanel\SaveDiscountsTransferRequest;
use App\Http\Requests\Admin\UserPanel\SaveDiscountTestsTransferRequest;
use App\Http\Requests\Admin\UserPanel\SaveProductsTransferRequest;
use App\Http\Requests\Admin\UserPanel\SaveTruckChargesTransferRequest;
use App\Http\Requests\Admin\UserPanel\SaveUsersTransferRequest;
use App\Http\Requests\Admin\UserPanel\SaveVendorsTransferRequest;
use App\Http\Requests\Admin\UserPanel\TakeDiscountsTransferRequest;
use App\Http\Requests\Admin\UserPanel\TakeDiscountTestsTransferRequest;
use App\Http\Requests\Admin\UserPanel\TakeInvoicesToBillsTransferRequest;
use App\Http\Requests\Admin\UserPanel\TakeProductsTransferRequest;
use App\Http\Requests\Admin\UserPanel\TakeStatementsTransferRequest;
use App\Http\Requests\Admin\UserPanel\TakeTruckChargesTransferRequest;
use App\Http\Requests\Admin\UserPanel\TakeVendorsTransferRequest;
use App\Http\Requests\Admin\UserPanel\UpdateChargeItemsTransferRequest;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\User\HostUserStatementsExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\User\UserPanelExportWriter;
use App\Services\Global\QueryFilter\FeatureFilter\TimeRangeFilter;
use App\Services\Global\SnowflakeService;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use App\Services\Internal\UserPanel\UserPanelService;
use App\User;
use Exception;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class UserPanelController extends BaseController
{
    /** @var UserPanelService $userPanel */
    private $userPanel;

    public function __construct()
    {
        parent::__construct();
        $this->userPanel = app('user_panel');
    }

    /**
     * @apiGroup UserPanel
     * @api {get} /admin/user-panel/discounts/u/{id} 拿取用户折扣-转发前端请求
     * @apidescription 拿取用户折扣-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiParam {int} id 用户id
     * @apiParam {string="shipping","handle","packing","storage","transport_storage","storage_busy_season_addtion","change_barcode","pickup_self","live_unloading"} name
     * @apiParam {int} [warehouse_id]
     * @apiParam {string="default","by_month","by_vendor","by_cargo"} [mode]
     * @apiParam {string="common_commodity"} [product_type]
     *
     * @apiSuccessExample {json} Success-Response:
     * HTTP/1.1 200 OK
     * {
     *      "id": 4,
     *      "name": "storage",
     *      "warehouse_id": "1",
     *      "product_type": "commodity",
     *      "mode": "by_cargo",
     *      "config": {
     *          "T_LRG": {
     *              "(0-30": "0.3"
     *          },
     *          "T_STD": {
     *              "(0-30": "0.8",
     *              "(30-60": "0.8",
     *              "(60-90": "0.8"
     *          },
     *          "T_Oversize": {
     *              "(0-30": "0.8",
     *              "(30-60": "0.8",
     *              "(60-90": "0.8"
     *          }
     *      },
     *      "config_draft": null,
     *      "verify_status": "confirm",
     *      "remark": null,
     *      "createdAt": "2023-03-09T15:56:28.294Z",
     *      "updatedAt": "2023-03-22T14:47:21.133Z",
     *      "deletedAt": null,
     *      "user_id": 80000,
     *      "discount_test_id": 1,
     *      "DiscountTestId": 1
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     *     "message": "warehouse id 的最小长度为 0 位",
     *     "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     *    "message": "The given data was invalid.",
     *    "code": 422,
     * }
     */

    /**
     * 拿取用户折扣-转发前端请求
     * @param TakeDiscountsTransferRequest $request
     * @param int $id 用户id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function takeDiscountsTransfer(TakeDiscountsTransferRequest $request, int $id): JsonResponse
    {
        $retData = $this->userPanel->getOneDiscountForTransfer($id, $request->validated());
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {post} /admin/user-panel/discounts/u/{id}/save 保存用户折扣-转发前端请求
     * @apidescription 保存用户折扣-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiParam {int} id 用户id
     * @apiBody {array} config_draft
     * @apiBody {string="shipping","handle","packing","storage","transport_storage","storage_busy_season_addtion","change_barcode","pickup_self","live_unloading"} [name]
     * @apiBody {string="default","by_month","by_vendor","by_cargo"} [mode]
     * @apiBody {string="common_commodity"} [product_type]
     * @apiBody {int} [warehouse_id]
     *
     * @apiSuccessExample {json} Success-Response:
     * http/1.1 200 ok
     * {
     *      "id": 4,
     *      "name": "storage",
     *      "warehouse_id": "1",
     *      "product_type": "commodity",
     *      "mode": "by_cargo",
     *      "config": {
     *          "T_LRG": {
     *             "(0-30": "0.3"
     *          },
     *          "T_STD": {
     *              "(0-30": "0.8",
     *              "(30-60": "0.8",
     *              "(60-90": "0.8"
     *          },
     *          "T_Oversize": {
     *              "(0-30": "0.8",
     *              "(30-60": "0.8",
     *              "(60-90": "0.8"
     *          }
     *      },
     *      "config_draft": {
     *          "T_LRG": {
     *              "(0-30": "0.3"
     *          }
     *      },
     *      "verify_status": "confirm",
     *      "remark": null,
     *      "createdAt": "2023-03-09T15:56:28.294Z",
     *      "updatedAt": "2023-03-22T14:47:21.133Z",
     *      "deletedAt": null,
     *      "user_id": 80000,
     *      "discount_test_id": 1,
     *      "DiscountTestId": 1
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     *    "message": "warehouse id 的最小长度为 0 位",
     *   "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     *   "message": "The given data was invalid.",
     *   "code": 422,
     * }
     */
    /**
     * 保存用户折扣-转发前端请求
     * @param SaveDiscountsTransferRequest $request
     * @param int $id 用户id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function saveDiscountsTransfer(SaveDiscountsTransferRequest $request, int $id)
    {
        $data = $request->validated();
        $this->userPanel->beforeRequestGetCurrenyForWarehouse($data['warehouse_id'], $data);

        $retData = $this->userPanel->postDiscountSaveForTransfer($id, $data);
        if ($retData['code'] == 200 && isset($retData['data']['user_id'])) {
            $user = User::find($retData['data']['user_id']);
            /** @psalm-suppress NoInterfaceProperties */
            $user->updateDiscount(Auth::guard('admin')->user()->id);
        }

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {post} /admin/user-panel/discounts/confirm 确认用户折扣
     * @apidescription 确认审核用户折扣-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiBody {number} discount_id 折扣id
     * @apiBody {string="confirm","reject"} verify_status 状态
     * @apiBody {string} [remark] 备注
     *
     * @apiSuccessExample {json} Success-Response:
     * http/1.1 200 ok
     * {
     *      "id": 4,
     *      "name": "storage",
     *      "warehouse_id": "1",
     *      "product_type": "commodity",
     *      "mode": "by_cargo",
     *      "config": {
     *          "T_LRG": {
     *             "(0-30": "0.3"
     *          },
     *          "T_STD": {
     *              "(0-30": "0.8",
     *              "(30-60": "0.8",
     *              "(60-90": "0.8"
     *          },
     *          "T_Oversize": {
     *              "(0-30": "0.8",
     *              "(30-60": "0.8",
     *              "(60-90": "0.8"
     *          }
     *      },
     *      "config_draft": {
     *          "T_LRG": {
     *              "(0-30": "0.3"
     *          }
     *      },
     *      "verify_status": "confirm",
     *      "remark": null,
     *      "createdAt": "2023-03-09T15:56:28.294Z",
     *      "updatedAt": "2023-03-22T14:47:21.133Z",
     *      "deletedAt": null,
     *      "user_id": 80000,
     *      "discount_test_id": 1,
     *      "DiscountTestId": 1
     * }
     *
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     *    "message": "折扣id不能为空",
     *    "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     *   "message": "折扣id必须是数字",
     *   "code": 422
     * }
     */

    /**
     * 确认审核用户折扣-转发前端请求
     * @param ConfirmDiscountsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function confirmDiscountsTransfer(ConfirmDiscountsTransferRequest $request)
    {
        $retData = $this->userPanel->postDiscountConfirmForTransfer($request->validated());
        if ($retData['code'] == 200 && isset($retData['data']['user_id'])) {
            $user = User::find($retData['data']['user_id']);
            /** @psalm-suppress NoInterfaceProperties */
            $user->reviewDiscount(Auth::guard('admin')->user()->id);
        }
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {post} /admin/user-panel/discounts/reset 重置删除用户折扣
     * @apidescription 重置删除用户折扣-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiBody {number} discount_id 折扣id
     * @apiBody {string} [key] 配置key
     *
     * @apiSuccessExample {json} Success-Response:
     * http/1.1 200 ok
     *   {
     *       "data": {
     *           "id": 5,
     *           "name": "packing",
     *           "warehouse_id": "0",
     *           "product_type": "virtual_commodity",
     *           "mode": "default",
     *           "config": {
     *               "mode": "all",
     *               "name": "all",
     *               "product_type": "all"
     *           },
     *           "config_draft": [],
     *           "verify_status": "confirm",
     *           "remark": null,
     *           "createdAt": "2023-03-31T03:12:51.492Z",
     *           "updatedAt": "2023-04-06T15:40:58.742Z",
     *           "deletedAt": null,
     *           "user_id": 80000,
     *           "discount_test_id": null,
     *           "DiscountTestId": null
     *       },
     *       "meta": [],
     *       "message": "OK",
     *       "code": 200
     *   }
     *
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     *    "message": "折扣id不能为空",
     *    "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     *   "message": "折扣id必须是数字",
     *   "code": 422
     * }
     */

    /**
     * 重置删除用户折扣-转发前端请求
     * @param RestDiscountsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function resetDiscountsTransfer(RestDiscountsTransferRequest $request)
    {
        $retData = $this->userPanel->deleteRestDiscountForTransfer($request->validated());
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /***
     * @apiGroup UserPanel
     * @api {get} /admin/user-panel/vendors/u/{id} 获取用户渠道配置数据
     * @apidescription 获取用户渠道配置数据-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiParam {integer} id 用户id
     * @apiParam {string} [name] Name
     * @apiParam {number} [warehouse_id] 仓库id
     * @apiParam {string="shipping","common_commodity"} [mode] Mode
     * @apiParam {string} [key] Key
     *
     * @apiSuccessExample {json} Success-Response:
     * http/1.1 200 ok
     *   [
     *       {
     *           "id": 2,
     *           "name": "UPS_Grd",
     *           "warehouse_id": "1",
     *           "mode": "shipping",
     *           "config": {
     *               "disabled": false,
     *               "zone_table": [
     *                   {
     *                       "Zone": "°¢Ë¹¶Ù",
     *                       "ZipCode": 234
     *                   }
     *               ],
     *               "zone_table_file": "https://zipto-stage.oss-cn-hongkong.aliyuncs.com/2023/03/1-1679498522836-zone-table-UPS_Grd.csv"
     *           },
     *           "createdAt": "2023-03-22T15:22:04.840Z",
     *           "updatedAt": "2023-03-22T15:49:36.913Z",
     *           "deletedAt": null,
     *           "user_id": 80000
     *       }
     *   ]
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     *   "message": "用户id不能为空",
     *   "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     *  "message": "用户id必须是数字",
     *  "code": 422
     * }
     */

    /**
     * 获取用户渠道配置数据-转发前端请求
     * @param TakeVendorsTransferRequest $request
     * @param int $id 用户id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function takeVendorsTransfer(TakeVendorsTransferRequest $request, int $id)
    {
        $retData = $this->userPanel->getVendorsForTransfer($id, $request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {post} /admin/user-panel/vendors/u/{id}/save 保存用户渠道配置数据
     * @apidescription 保存用户渠道配置数据-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiParam {integer} id 用户id
     *
     * @apiBody {string} name Name
     * @apiBody {number} warehouse_id 仓库id
     * @apiBody {string="shipping","common_commodity"} mode "Mode"
     * @apiBody {array} config 配置数据
     *
     * @apiSuccessExample {json} Success-Response:
     * http/1.1 200 ok
     *   {
     *       "data": {
     *           "id": 2,
     *           "name": "UPS_Grd",
     *           "warehouse_id": "1",
     *           "mode": "shipping",
     *           "config": {
     *               "disabled": false,
     *               "zone_table": [
     *                   {
     *                       "Zone": "°¢Ë¹¶Ù",
     *                       "ZipCode": 234
     *                   }
     *               ],
     *               "zone_table_file": "https://zipto-stage.oss-cn-hongkong.aliyuncs.com/2023/03/1-1679498522836-zone-table-UPS_Grd.csv"
     *           },
     *           "createdAt": "2023-03-22T15:22:04.840Z",
     *           "updatedAt": "2023-03-25T08:54:13.802Z",
     *           "deletedAt": null,
     *           "user_id": 80000
     *       },
     *       "meta": [],
     *       "message": "OK",
     *       "code": 200
     *   }
     *
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     *  "message": "用户id不能为空",
     *  "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     *  "message": "用户id必须是数字",
     *  "code": 422
     * }
     */

    /**
     * 保存用户渠道配置数据-转发前端请求
     *
     * @param  SaveVendorsTransferRequest  $request
     * @param  int                         $id
     *
     * @return JsonResponse
     * @throws GuzzleException
     * @throws LogicException
     */
    public function saveVendorsTransfer(SaveVendorsTransferRequest $request, int $id)
    {
        $data = $request->validated();
        $this->userPanel->beforeRequestGetCurrenyForWarehouse($data['warehouse_id'], $data);

        // 渠道 分区表 价格表(物流渠道价格表,非转运仓租价格表) 都会走这个接口转发到用户面板保存 && 提交的是全参数提交 这里需要根据不同的mode来做不同的处理
        if (($data['mode'] ?? '') === 'shipping') {
            //在这里根据不同的type来做不同的过滤处理
            $payload = $data['config_draft'] ?? [];
            $canEditPayload = $payload;
            switch ($data['type'] ?? '') {
                case 'channel_config':
                    // 这里为全参数提交进行参数检查和过滤
                    $canEditPayload = Helper::getEditPayload($payload, 'userPanel');
                    // 渠道配置文件里禁止更新 zone_table price_table 这里多加一层检查
                    unset($canEditPayload['zone_table'], $canEditPayload['price_table']);
                    // 面板不支持更新 enabled_parameters
                    unset($canEditPayload['enabled_parameters']);
                    break;
                case 'zone_table':
                    if (empty($canEditPayload['zone_table']) || empty($canEditPayload['zone_table_file'])) {
                        throw new LogicException(Helper::trans('shipping-channels.user-panel.missing-zone-table'));
                    }
                    // 直接清空数组
                    $canEditPayload = [];
                    // 重新设置 只保留要提交的值
                    $canEditPayload['zone_table'] = $payload['zone_table'];
                    $canEditPayload['zone_table_file'] = $payload['zone_table_file'];
                    break;
                case 'price_table':
                    if (empty($canEditPayload['price_table']) || empty($canEditPayload['price_table_file'])) {
                        throw new LogicException(Helper::trans('shipping-channels.user-panel.missing-price-table'));
                    }
                    // 直接清空数组
                    $canEditPayload = [];
                    // 重新设置 只保留要提交的值
                    $canEditPayload['price_table'] = $payload['price_table'];
                    $canEditPayload['price_table_file'] = $payload['price_table_file'];
                    break;
            }
            $data['config_draft'] = $canEditPayload;
        }

        $retData = $this->userPanel->postVendorsSaveForTransfer($id, $data);
        if ($retData['code'] == 200 && isset($retData['data']['user_id'])) {
            $user = User::find($retData['data']['user_id']);
            /** @psalm-suppress NoInterfaceProperties */
            $user->updateVendor(Auth::guard('admin')->user()->id);
        }

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * 确认审核渠道配置-转发前端请求
     * @param ConfirmVendorsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function confirmVendorsTransfer(ConfirmVendorsTransferRequest $request)
    {
        $retData = $this->userPanel->postVendorsConfirmForTransfer($request->validated());
        if ($retData['code'] == 200 && isset($retData['data']['user_id'])) {
            $user = User::find($retData['data']['user_id']);
            /** @psalm-suppress NoInterfaceProperties */
            $user->reviewVendor(Auth::guard('admin')->user()->id);
        }
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * 重置删除渠道配置-转发前端请求
     * @param ResetVendorsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function resetVendorsTransfer(ResetVendorsTransferRequest $request)
    {
        $retData = $this->userPanel->postVendorsResetForTransfer($request->validated());
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {get} /admin/user-panel/products/u/{id} 获取用户产品配置数据
     * @apidescription 获取用户产品配置数据-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiParam {integer} id 用户id
     * @apiParam {string} name "Name"
     * @apiParam {number} [warehouse_id] 仓库id
     * @apiParam {string="common_commodity"} [mode] "Mode"
     * @apiParam {string} [key] "Key"
     *
     * @apiSuccessExample {json} Success-Response:
     * http/1.1 200 ok
     *   {
     *       "data": [
     *           {
     *               "id": 1,
     *               "name": "commodity",
     *               "warehouse_id": "1",
     *               "mode": "commodity",
     *               "config": {
     *                   "has_battery": false,
     *                   "tranform_to_bulk_commodity": false
     *               },
     *               "createdAt": "2023-03-25T09:10:53.110Z",
     *               "updatedAt": "2023-03-25T09:10:53.110Z",
     *               "deletedAt": null,
     *               "user_id": 80000
     *           }
     *       ],
     *       "meta": [],
     *       "message": "OK",
     *       "code": 200
     *   }
     *
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     *  "message": "用户id不能为空",
     *  "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     *  "message": "用户id必须是数字",
     *  "code": 422
     * }
     */
    /**
     * 获取用户产品配置数据-转发前端请求
     * @param TakeProductsTransferRequest $request
     * @param int $id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function takeProductsTransfer(TakeProductsTransferRequest $request, int $id)
    {
        $retData = $this->userPanel->getProductsForTransfer($id, $request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {post} /admin/user-panel/products/u/{id}/save 保存用户产品配置数据
     * @apidescription 保存用户产品配置数据-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiParam {integer} id 用户id
     *
     * @apiBody {array} config 产品配置数据
     * @apiBody {string} name "Name"
     * @apiBody {number} [warehouse_id] 仓库id
     * @apiBody {string="common_commodity"} [mode] "Mode"
     *
     * @apiSuccessExample {json} Success-Response:
     * http/1.1 200 ok
     *   {
     *       "data": {
     *           "id": 1,
     *           "name": "commodity",
     *           "warehouse_id": "1",
     *           "mode": "commodity",
     *           "config": {
     *               "has_battery": false,
     *               "tranform_to_bulk_commodity": false
     *           },
     *           "createdAt": "2023-03-25T09:10:53.110Z",
     *           "updatedAt": "2023-03-25T09:20:53.988Z",
     *           "deletedAt": null,
     *           "user_id": 80000
     *       },
     *       "meta": [],
     *       "message": "OK",
     *       "code": 200
     *   }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     *  "message": "用户id不能为空",
     *  "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     *  "message": "用户id必须是数字",
     *  "code": 422
     * }
     *
     */
    /**
     * 保存用户产品配置数据-转发前端请求
     * @param SaveProductsTransferRequest $request
     * @param int $id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function saveProductsTransfer(SaveProductsTransferRequest $request, int $id)
    {
        $data = $request->validated();
        $this->userPanel->beforeRequestGetCurrenyForWarehouse($data['warehouse_id'], $data);

        $retData = $this->userPanel->postProductsSaveForTransfer($id, $data);
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {get} /admin/user-panel/discount_tests/u/{id} 获取用户考核参数
     * @apidescription 获取用户考核参数-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiParam {integer} id 用户id
     * @apiParam {string="shipping", "storage", "transport_storage", "storage_busy_season_addtion", "handle", "change_barcode", "packing", "tray", "pickup_self"} [name] 考核参数名称
     * @apiParam {string="commodity", "bulk_commodity", "virtual_commodity"} [product_type] 产品类型
     *
     * @apiSuccessExample {json} Success-Response:
     * http/1.1 200 ok
     *   {
     *       "data": [
     *           {
     *               "id": 4,
     *               "name": "storage",
     *               "product_type": "commodity",
     *               "user_id": 80000,
     *               "discount_test_id": 1,
     *               "discount_test": {
     *                   "next_tested_at": "2023-03-27T08:20:32+00:00",
     *                   "id": 1,
     *                   "last_updated_at": "2023-03-25T08:20:32.487Z",
     *                   "protected_term": 1,
     *                   "last_tested_at": "2023-03-26T08:20:32.487Z",
     *                   "test_term": 1,
     *                   "test_amount": "1.00",
     *                   "config_draft": null,
     *                   "verify_status": "confirm",
     *                   "remark": "123",
     *                   "meta": null,
     *                   "createdAt": "2023-03-10T07:52:45.936Z",
     *                   "updatedAt": "2023-03-31T03:12:59.965Z",
     *                   "deletedAt": null
     *               }
     *           }
     *       ],
     *       "meta": [],
     *       "message": "OK",
     *       "code": 200
     *   }
     *
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     * "message": "用户id不能为空",
     * "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     * "message": "用户id必须是数字",
     * "code": 422
     * }
     */
    /**
     * 获取用户考核参数-转发前端请求
     * @param TakeDiscountTestsTransferRequest $request
     * @param int $id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function takeDiscountTestsTransfer(TakeDiscountTestsTransferRequest $request, int $id)
    {
        $retData = $this->userPanel->getDiscountTestsForTransfer($id, $request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * 保存用户考核参数-转发前端请求
     * @param SaveDiscountTestsTransferRequest $request
     * @param int $id
     * @return JsonResponse
     * @throws GuzzleException
     * @throws LogicException
     */
    public function saveDiscountTestsTransfer(SaveDiscountTestsTransferRequest $request, int $id)
    {
        $retData = $this->userPanel->postSaveDiscountTestsForTransfer($id, $request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {post} /admin/user-panel/discount_tests/confirm 确认用户考核参数
     * @apidescription 确认用户考核参数-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiBody {string="confirm","reject"} verify_status 状态
     * @apiBody {number} discount_test_id 考核参数id
     * @apiBody {string} [remark] 备注
     *
     * @apiSuccessExample {json} Success-Response:
     * http/1.1 200 ok
     *   {
     *       "data": {
     *           "next_tested_at": "2023-03-27T08:20:32+00:00",
     *           "id": 1,
     *           "last_updated_at": "2023-03-25T08:20:32.487Z",
     *           "protected_term": 1,
     *           "last_tested_at": "2023-03-26T08:20:32.487Z",
     *           "test_term": 1,
     *           "test_amount": 1,
     *           "config_draft": null,
     *           "verify_status": "confirm",
     *           "meta": null,
     *           "createdAt": "2023-03-10T07:52:45.936Z",
     *           "updatedAt": "2023-03-25T09:35:25.677Z",
     *           "deletedAt": null
     *       },
     *       "meta": [],
     *       "message": "OK",
     *       "code": 200
     *   }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     *  "message": "考核参数id不能为空",
     *  "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     * "message": "考核参数id必须是数字",
     *  "code": 422
     * }
     */

    /**
     * 确认考核参数-转发前端请求
     * @param ConfirmDiscountTestsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function confirmDiscountTestsTransfer(ConfirmDiscountTestsTransferRequest $request)
    {
        $retData = $this->userPanel->postConfirmDiscountTestsForTransfer($request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {post} /admin/user-panel/users/{id} 获取用户账期设置
     * @apidescription 获取用户账期设置-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiParam {integer} id 用户id
     *
     * @apiSuccessExample {json} Success-Response:
     * http/1.1 200 ok
     *   {
     *       "data": {
     *           "bill_term_type": "none",
     *           "current_period_start": "2023-03-25T00:00:00.000Z",
     *           "current_period_end": "2023-03-25T00:00:00Z",
     *           "scope": [
     *               "profile"
     *           ],
     *           "id": 80000,
     *           "username": "test_user",
     *           "email": "test_user@gmail.com",
     *           "password": null,
     *           "late_fee_rate": "0.10",
     *           "latest_billed_at": "2023-03-25T00:00:00.000Z",
     *           "latest_period_start": "2023-03-24T00:00:00.000Z",
     *           "latest_period_end": "2023-03-25T00:00:00.000Z",
     *           "bill_term": 0,
     *           "dead_term": 0,
     *           "credit": "0.00",
     *           "balance": "9657.25",
     *           "billed_balance": "-342.75",
     *           "status": "active",
     *           "currency": "dollar",
     *           "meta": null,
     *           "createdAt": "2023-02-27T14:07:51.643Z",
     *           "updatedAt": "2023-03-25T06:00:00.316Z",
     *           "deletedAt": null
     *       },
     *       "meta": [],
     *       "message": "OK",
     *       "code": 200
     *   }
     *
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     *  "message": "用户id不能为空",
     *  "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     *  "message": "用户id必须是数字",
     *  "code": 422
     * }
     */
    /**
     * 获取用户账期设置-转发前端请求
     * @param int $id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function getUsersTransfer(int $id, GetUsersTransferRequest $request)
    {
        $retData = $this->userPanel->getUsersForTransfer($id);

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {post} /admin/user-panel/users/{id}/save 保存用户账期设置
     * @apidescription 保存用户账期设置-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiParam {integer} id 用户id
     * @apiBody {number} bill_term 账期
     * @apiBody {string="cycled", "monthly", "none"} bill_term_type 账期类型
     * @apiBody {number} dead_term 逾期天数
     * @apiBody {number} credit 信用额度
     *
     * @apiSuccessExample {json} Success-Response:
     * http/1.1 200 ok
     *   {
     *       "data": [
     *           1
     *       ],
     *       "meta": [],
     *       "message": "OK",
     *       "code": 200
     *   }
     *
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     *  "message": "用户id不能为空",
     *  "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     *  "message": "用户id必须是数字",
     *  "code": 422
     * }
     */

    /**
     * 保存用户账期设置-转发前端请求
     * @param SaveUsersTransferRequest $request
     * @param int $id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function saveUsersTransfer(SaveUsersTransferRequest $request, int $id)
    {
        $retData = $this->userPanel->saveUsersForTransfer($id, $request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {post} /admin/user-panel/invoices/{bill_uuid}/export 导出账单
     * @apidescription 导出账单-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiParam {string} bill_uuid 账单uuid
     *
     * @apiSuccessExample {json} Success-Response:
     * http/1.1 200 ok
     *
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     * "message": "账单uuid不能为空",
     * "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     * "message": "账单uuid格式不正确",
     * "code": 422
     * }
     */
    /**
     * 导出账单-转发前端请求
     * @param $bill_uuid
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function exportInvoicesTransfer($bill_uuid)
    {
        $retData = $this->userPanel->postExportInvoicesForTransfer($bill_uuid);
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {get} /admin/user-panel/invoices/to_bills 获取账单列表
     * @apidescription 获取账单列表-转发前端请求
     *
     * @apiHeader {string} Authorization Bearer token
     *
     * @apiParam {number} user_id 用户id
     * @apiParam {number} [page] 页码
     * @apiParam {number} [per_page] 每页数量
     * @apiParam {string} has_paid 是否已支付
     * @apiParam {string} [period_started_at] 周期开始时间
     * @apiParam {string} [period_ended_at] 周期结束时间
     * @apiParam {string} [billed_started_at] 计费开始时间
     * @apiParam {string} [billed_ended_at] 计费结束时间
     *
     * @apiSuccessExample {json} Success-Response:
     * http/1.1 200 ok
     *   {
     *       "data": {
     *           "page": 1,
     *           "per_page": 50,
     *           "total_count": 4,
     *           "bills": [
     *               {
     *                   "id": 4,
     *                   "user_id": 80000,
     *                   "username": "test_user",
     *                   "bill_uuid": "f864a021-005d-45ed-b769-79fcc4450608",
     *                   "billed_at": "2023-03-11T00:00:00.000Z",
     *                   "dead_at": "2023-03-11T00:00:00.000Z",
     *                   "paid_at": "2023-03-11T03:20:00.304Z",
     *                   "unpaid_amount": "0.00",
     *                   "total_amount": "-2.28",
     *                   "init_balance": "-340.47",
     *                   "final_balance": "-342.75",
     *                   "period_started_at": "2023-03-10T00:00:00.000Z",
     *                   "period_ended_at": "2023-03-11T00:00:00.000Z",
     *                   "createdAt": "2023-03-11T03:20:00.308Z",
     *                   "updatedAt": "2023-03-11T03:20:00.308Z",
     *                   "deletedAt": null
     *               },
     *               {
     *                   "id": 3,
     *                   "user_id": 80000,
     *                   "username": "test_user",
     *                   "bill_uuid": "a9de25d0-5d0e-46af-b2b5-31d7cbf2caa5",
     *                   "billed_at": "2023-03-10T00:00:00.000Z",
     *                   "dead_at": "2023-03-10T00:00:00.000Z",
     *                   "paid_at": "2023-03-10T07:30:00.310Z",
     *                   "unpaid_amount": "0.00",
     *                   "total_amount": "-309.25",
     *                   "init_balance": "-31.22",
     *                   "final_balance": "-340.47",
     *                   "period_started_at": "2023-03-09T00:00:00.000Z",
     *                   "period_ended_at": "2023-03-10T00:00:00.000Z",
     *                   "createdAt": "2023-03-10T07:30:00.314Z",
     *                   "updatedAt": "2023-03-10T07:30:00.314Z",
     *                   "deletedAt": null
     *               },
     *               {
     *                   "id": 2,
     *                   "user_id": 80000,
     *                   "username": "test_user",
     *                   "bill_uuid": "cbdec817-b77a-4a7a-ab59-4d9e7d4e0ff2",
     *                   "billed_at": "2023-03-02T00:00:00.000Z",
     *                   "dead_at": "2023-03-02T00:00:00.000Z",
     *                   "paid_at": "2023-03-02T08:10:00.355Z",
     *                   "unpaid_amount": "0.00",
     *                   "total_amount": "-15.61",
     *                   "init_balance": "-15.61",
     *                   "final_balance": "-31.22",
     *                   "period_started_at": "2023-03-01T00:00:00.000Z",
     *                   "period_ended_at": "2023-03-02T00:00:00.000Z",
     *                   "createdAt": "2023-03-02T08:10:00.358Z",
     *                   "updatedAt": "2023-03-02T08:10:00.358Z",
     *                   "deletedAt": null
     *               },
     *               {
     *                   "id": 1,
     *                   "user_id": 80000,
     *                   "username": "test_user",
     *                   "bill_uuid": "64c02c51-92ef-484d-9afe-d13b8e4ad6f8",
     *                   "billed_at": "2023-03-01T00:00:00.000Z",
     *                   "dead_at": "2023-03-01T00:00:00.000Z",
     *                   "paid_at": "2023-03-01T07:40:00.329Z",
     *                   "unpaid_amount": "0.00",
     *                   "total_amount": "-15.61",
     *                   "init_balance": "0.00",
     *                   "final_balance": "-15.61",
     *                   "period_started_at": "2023-02-28T00:00:00.000Z",
     *                   "period_ended_at": "2023-03-01T00:00:00.000Z",
     *                   "createdAt": "2023-03-01T07:40:00.336Z",
     *                   "updatedAt": "2023-03-01T07:40:00.336Z",
     *                   "deletedAt": null
     *               }
     *           ]
     *       },
     *       "meta": [],
     *       "message": "OK",
     *       "code": 200
     *   }
     *
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     *  "message": "用户id不能为空",
     *  "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     *  "message": "用户id必须是数字",
     *  "code": 422
     * }
     */
    /**
     * 获取账单列表-转发前端请求
     * @param TakeInvoicesToBillsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function takeInvoicesToBillsTransfer(TakeInvoicesToBillsTransferRequest $request)
    {
        $retData = $this->userPanel->getInvoicesToBillsForTransfer($request->validated());
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {get} /admin/user-panel/statements 获取用户流水
     * @apidescription 获取用户流水-转发前端请求
     *
     * @apiHeader {String} Authorization token
     *
     * @apiParam {int} user_id 用户id
     * @apiParam {int} [warehouse_id] 仓库id
     * @apiParam {string} [statement_id] 流水id
     * @apiParam {string} [order_id] 订单id
     * @apiParam {string} [queryDateRange] 时间范围（YYYY-MM-DD - YYYY-MM-DD）
     * @apiParam {string="in", "out"} [direction] 流水方向
     * @apiParam {int} [page] 页码
     * @apiParam {int} [per_page] 每页条数
     *
     * @apiSuccessExample {json} Success-Response:
     * HTTP/1.1 200 OK
     *   {
     *       "data": {
     *           "page": 1,
     *           "per_page": 50,
     *           "total_count": 26,
     *           "statements": [
     *               {
     *                   "id": 1,
     *                   "statement_id": "W800002302280001",
     *                   "request_uuid": "83d693ba-44fe-4fc9-b2e6-c07e7f58c0ca",
     *                   "warehouse_id": "1",
     *                   "in": "0.00",
     *                   "out": "15.61",
     *                   "before_amount": "10000.00",
     *                   "after_amount": "9984.39",
     *                   "remark": "出库订单O800002302280004扣费",
     *                   "order_id": "O800002302280004",
     *                   "tracking_number": "",
     *                   "meta": {
     *                       "sum": 15.61,
     *                       "items": [
     *                           {
     *                               "base": 14.81,
     *                               "name": "运费",
     *                               "price": 14.81,
     *                               "addtion": [],
     *                               "logMeta": [],
     *                               "operation": {
     *                                   "discount": {
     *                                       "value": null,
     *                                       "operator": "*"
     *                                   }
     *                               }
     *                           },
     *                           {
     *                               "base": 1,
     *                               "name": "处理费",
     *                               "price": 0.8,
     *                               "addtion": [],
     *                               "logMeta": [],
     *                               "operation": {
     *                                   "discount": {
     *                                       "value": 0.8,
     *                                       "operator": "*"
     *                                   }
     *                               }
     *                           }
     *                       ]
     *                   },
     *                   "createdAt": "2023-02-28T12:26:57.298Z",
     *                   "updatedAt": "2023-02-28T12:26:57.298Z",
     *                   "deletedAt": null,
     *                   "user_id": 80000
     *               }
     *           ]
     *       },
     *       "meta": [],
     *       "message": "OK",
     *       "code": 200
     *   }
     *
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 400 Bad Request
     * {
     * "message": "用户id不能为空",
     * "code": 400
     * }
     * @apiErrorExample {json} Error-Response:
     * HTTP/1.1 422 Bad Request
     * {
     * "message": "用户id必须是数字",
     * "code": 422
     * }
     */
    /**
     * 获取用户流水-转发前端请求
     * @param TakeStatementsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function takeStatementsTransfer(TakeStatementsTransferRequest $request)
    {
        $queryData = $request->validated();

        [$indexFrom, $indexTo, $exportFrom, $exportTo, $shouldApply] = app(TimeRangeFilter::class)
            ->resolve($request, ['order_id', 'statement_id'], []);
        unset($queryData['queryDateRange']);

        if ($shouldApply && $indexFrom && $indexTo) {
            $queryData['created_from'] = $indexFrom->format('Y-m-d H:i:s');
            $queryData['created_to'] = $indexTo->format('Y-m-d H:i:s');
        } else {
            unset($queryData['created_from'], $queryData['created_to']);
        }
        $retData = $this->userPanel->getStatementsForTransfer($queryData);
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @apiGroup UserPanel
     * @api {post} /admin/user-panel/statements/export 导出用户流水
     * @apidescription 导出用户流水-转发前端请求
     *
     * @apiHeader {String} Authorization token
     *
     * @apiBody {int} user_id 用户id
     * @apiBody {int} [warehouse_id] 仓库id
     * @apiBody {string} [statement_id] 流水id
     * @apiBody {string} [order_id] 订单id
     * @apiBody {string} [queryDateRange] 时间范围（YYYY-MM-DD - YYYY-MM-DD）
     * @apiBody {string="in", "out"} [direction] 流水方向
     *
     * @apiSuccessExample {json} Success-Response:
     * HTTP/1.1 200 OK
     */
    /**
     * 导出用户流水-转发前端请求
     * @param ExportStatementsTransferRequest $request
     * @throws GuzzleException
     */
    public function exportStatementsTransfer(ExportStatementsTransferRequest $request)
    {
        try {
            // 系统扣仓储费时，不允许导出流水
            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
            $query = $request->validated();

            [, , $exportFrom, $exportTo] = app(TimeRangeFilter::class)
                ->resolve($request, ['order_id', 'statement_id'], []);
            unset($query['queryDateRange']);

            if ($exportFrom && $exportTo) {
                $query['created_from'] = $exportFrom->format('Y-m-d H:i:s');
                $query['created_to'] = $exportTo->format('Y-m-d H:i:s');
            } else {
                unset($query['created_from'], $query['created_to']);
            }

            $startTime = date('Y-m-d H:i:s', time());
            // 获取请求用户面板的加工参数，用于异步服务使用
            $queryUser = ['query' => $query];
            $this->userPanel->beforeRequestParamsHandle('POST', $queryUser, "CLIENT", false);

            $user = Auth::guard('admin')->user();

            try {
                $dataRedis['query'] = $queryUser;
                $makeData = HostUserStatementsExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [
                            'query'     => $query,
                        ],
                        'concurrency' => HostUserStatementsExcelWriter::$concurrency,
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = HostUserStatementsExcelWriter::getExcelName($user->id);
                $res = (new AsyncTaskService())
                    ->redisLPush(HostUserStatementsExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException $e) {
                $message = $e->getMessage();
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
            } catch (Exception $e) {
                // @codingStandardsIgnoreStart
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    HostUserStatementsExcelWriter::$name . "异常信息 {$message}",
                    Feishu::LEVEL_ERROR
                );
                Helper::writeLog(
                    'async_excel_writer_log',
                    HostUserStatementsExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000)
                );
                throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
                // @codingStandardsIgnoreEnd
            }
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 403);
        }
    }

    /**
     * @apiGroup UserPanel
     * @api {get} /admin/user-panel/vendors/{vendor_type}/{name} 动态显示模板
     * @apidescription 动态显示模板-转发前端请求
     *
     * @apiHeader {String} Authorization token
     *
     * @apiParam {string} vendor_type 类型
     * @apiParam {string} name 名称
     *
     * @apiSuccessExample {json} Success-Response:
     * HTTP/1.1 200 OK
     *   {
     *       "data": "ZipCode, Zone\n",
     *       "meta": [],
     *       "message": "操作成功",
     *       "code": 200
     *   }
     */
    /**
     * 动态显示模板-转发前端请求
     * @param $vendorType
     * @param $name
     * @throws GuzzleException
     */
    public function takeVendorsTemplateTransfer($vendorType, $name)
    {
        $retData = $this->userPanel->getVendorsTemplateForTransfer($vendorType, $name);
        return (new UserPanelExportWriter([], "{$vendorType}-{$name}-template.csv"))->downloadWithRes($retData);
    }

    /**
     * @param TakeTruckChargesTransferRequest $request
     * @param $id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function takeTruckChargesTransfer(TakeTruckChargesTransferRequest $request, $id)
    {
        $retData = $this->userPanel->getTruckChargeForTransfer($id, $request->validated());
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @param SaveTruckChargesTransferRequest $request
     * @param $id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function saveTruckChargesTransfer(SaveTruckChargesTransferRequest $request, $id)
    {
        $data = $request->validated();
        $retData = $this->userPanel->postTruckChargeForTransfer($id, $data);
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * @param GetChargePackagesTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function getChargePackagesTransfer(GetChargePackagesTransferRequest $request)
    {
        $data = $request->validated();
        $retData = $this->userPanel->getChargePackagesForTransfer($data);
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }
    /**
     * @param SaveChargePackagesTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function saveChargePackagesTransfer(SaveChargePackagesTransferRequest $request)
    {
        $data = $request->validated();
        $retData = $this->userPanel->postChargePackagesForTransfer($data);
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }
    /**
     * @param GetChargeItemsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function getChargeItemsTransfer(GetChargeItemsTransferRequest $request)
    {
        $data = $request->validated();
        $retData = $this->userPanel->getChargeItemsForTransfer($data);
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }
    /**
     * @param SaveChargeItemsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function saveChargeItemsTransfer(SaveChargeItemsTransferRequest $request)
    {
        $data = $request->validated();
        $retData = $this->userPanel->postChargeItemsForTransfer($data);
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }
    /**
     * @param UpdateChargeItemsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function updateChargeItemsTransfer(UpdateChargeItemsTransferRequest $request)
    {
        $data = $request->validated();
        $retData = $this->userPanel->updateChargeItemsForTransfer($data);
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }
    /**
     * @param DeleteChargeItemsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function deleteChargeItemsTransfer(DeleteChargeItemsTransferRequest $request)
    {
        $data = $request->validated();
        $retData = $this->userPanel->deleteChargeItemsForTransfer($data);
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }
}
