<?php

namespace App\Http\Controllers\Api\V3;

use App\Exceptions\ApiV3Exception;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\TruckDeliveryOrderTrait;
use App\Models\TruckDeliveryOrder;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class TruckDeliveryOrderController extends ApiController
{
    use TruckDeliveryOrderTrait;

    /**
     * @throws ApiV3Exception
     */
    public function getUserId()
    {
        $user = Auth::user();
        if (empty($user) || !$user->can_use_truck_service) {
            throw new ApiV3Exception(Helper::trans('v3.truck-delivery-order.get-user-id.not-enabled'));
        }
        $validator = validator(
            request()->all(),
            array_merge(
                GeneralParameterValidationParams::validateErpName(),
                GeneralParameterValidationParams::validateLimit()
            ),
            array_merge(
                GeneralParameterValidationParams::validateErpNameMessage(),
                GeneralParameterValidationParams::validateLimitMessage()
            )
        );
        if ($validator->fails()) {
            throw new ApiV3Exception($validator->errors()->first());
        }
        return $user->id;
    }
    /**
     *
     * @apiGroup 卡车服务
     * @apiName 送货单列表
     *
     * @apiVersion 3.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiParam {string="draft","submitted","appointed","loaded","delivered",
     *                  "unloaded","returned","finished","uncharged"}
     * [state] 送货单状态(草稿/已提交/已预约/已提柜/已送达/已卸柜/已还柜/已完成/未扣费)
     * @apiParam {string{..16}} [delivery_sn] 送货单号
     * @apiParam {string{..11}} [container_number] 柜号[字母数字]
     * @apiParam {string{..23}} [arrived_at_range] 到港时间
     * @apiParam {integer} [limit] 每页数量
     * @apiParam {integer} [page] 页数
     *
     * @apiSuccessExample {json} Success-Response:
     * {
     *      "data": [
     *          {
     *              "id": 471914063253868544,
     *              "deliverySN": "TD81137230302001",
     *              "queryId": 471912881575825408,
     *              "adminId": 440402688010752000,
     *              "userId": 81137,
     *              "email": "skyrem@qq.com",
     *              "state": "finished",
     *              "chargeTable": [
     *                  {
     *                      "name": "TRUCK/DRAYAGE",
     *                      "chinese_name": "卡车/拖车费",
     *                      "price": 0,
     *                      "amount": 1,
     *                      "unit": "次",
     *                      "final_price": "1200.00",
     *                      "mutex": [],
     *                      "note": ""
     *                  },
     *                  {
     *                      "name": "TRUCK/CHASSIS",
     *                      "chinese_name": "卡车/车架费",
     *                      "price": 40,
     *                      "amount": 1,
     *                      "unit": "天",
     *                      "final_price": 40,
     *                      "mutex": [
     *                          "TRUCK/TRI_AXLE"
     *                      ],
     *                      "note": "最低收费2天"
     *                  }
     *              ],
     *              "dourl": "delivery-files/2023/03/4cdb76a6-5619-494c-aa5c-de413b821a08",
     *              "arrivedAt": "2023-03-02T16:00:00.000000Z",
     *              "shipUnloadAt": null,
     *              "freeChargeUntil": null,
     *              "created_at": "2023-03-02T05:46:08.000000Z",
     *              "updated_at": "2023-03-02T08:49:47.000000Z",
     *              "containerNumber": "ABCD1234567",
     *              "punumber": null,
     *              "pod": "pod/2023/03/至美通批量导入询价单模板-bc0be32e.xlsx",
     *              "eir": "eir/2023/03/至美通批量导入询价单模板-c1b90ecc.xlsx",
     *              "freePerDiemUntil": null,
     *              "appointed_at": "2023-03-02T17:00:00.000000Z",
     *              "loaded_at": "2023-03-02T17:00:00.000000Z",
     *              "delivered_at": "2023-03-02T18:00:00.000000Z",
     *              "unloaded_at": "2023-03-02T07:09:16.000000Z",
     *              "returned_at": "2023-03-02T20:00:00.000000Z",
     *              "history_change": null,
     *              "extra_files": null,
     *              "emails": [
     *                  "skyrem@qq.com"
     *              ],
     *              "subtotal": 1240,
     *              "query_order": {
     *                  "id": 471912881575825408,
     *                  "querySN": "TQ81137230302001"
     *              }
     *          }
     *      ]
     *  }
     * @throws ValidationException|ApiV3Exception|LogicException
     */
    public function index(Request $request)
    {
        try {
            $userId = $this->getUserId();
            $query = TruckDeliveryOrder::query()->where('userId', $userId);
            $deliveryOrders = $this->buildQuery($query, $request)->paginate(request('limit', 50));
            return $this->response($deliveryOrders);
        } catch (ApiV3Exception | LogicException $e) {
            throw new ApiV3Exception($e->getMessage());
        }
    }

    /**
     *
     * @apiGroup 卡车服务
     * @apiName 创建送货单
     * @apiVersion 3.0.0
     *
     * @apiHeader {string} Authorization Bearer Token
     *
     * @apiBody {string} queryId 询价单ID
     * @apiBody {string{..255}} email 邮件[多个邮件用英文","分隔]
     * @apiBody {string{11}} containerNumer 柜号[4位字母+7位数字]
     * @apiBody {date} arrivedAt 到港时间
     * @apiBody {integer{0-30}} freePerDiemUntil 免柜期时长
     * @apiBody {date} shipUnloadAt 卸船时间[需晚于到港时间]
     * @apiBody {date} freeChargeUntil 免堆截止时间[需晚于卸船时间，如果没有卸船时间，需晚于到港时间]
     * @apiBody {string} doFileBase64 BASE64格式的DO文件,不超过5M
     *
     * @apiSuccessExample {json} Success-Response:
     * {
     *     "id": 471914063253868544,
     *     "deliverySN": "TD81137230302001",
     *     "queryId": 471912881575825408,
     *     "adminId": 440402688010752000,
     *     "userId": 81137,
     *     "email": "skyrem@qq.com",
     *     "state": "finished",
     *     "chargeTable": [
     *         {
     *             "name": "TRUCK/DRAYAGE",
     *             "chinese_name": "卡车/拖车费",
     *             "price": 0,
     *             "amount": 1,
     *             "unit": "次",
     *             "final_price": "1200.00",
     *             "mutex": [],
     *             "note": ""
     *         },
     *         {
     *             "name": "TRUCK/CHASSIS",
     *             "chinese_name": "卡车/车架费",
     *             "price": 40,
     *             "amount": 1,
     *             "unit": "天",
     *             "final_price": 40,
     *             "mutex": [
     *                 "TRUCK/TRI_AXLE"
     *             ],
     *             "note": "最低收费2天"
     *         }
     *     ],
     *     "dourl": "delivery-files/2023/03/4cdb76a6-5619-494c-aa5c-de413b821a08",
     *     "arrivedAt": "2023-03-02T16:00:00.000000Z",
     *     "shipUnloadAt": null,
     *     "freeChargeUntil": null,
     *     "created_at": "2023-03-02T05:46:08.000000Z",
     *     "updated_at": "2023-03-02T08:49:47.000000Z",
     *     "containerNumber": "ABCD1234567",
     *     "punumber": null,
     *     "pod": "pod/2023/03/至美通批量导入询价单模板-bc0be32e.xlsx",
     *     "eir": "eir/2023/03/至美通批量导入询价单模板-c1b90ecc.xlsx",
     *     "freePerDiemUntil": null,
     *     "appointed_at": "2023-03-02T17:00:00.000000Z",
     *     "loaded_at": "2023-03-02T17:00:00.000000Z",
     *     "delivered_at": "2023-03-02T18:00:00.000000Z",
     *     "unloaded_at": "2023-03-02T07:09:16.000000Z",
     *     "returned_at": "2023-03-02T20:00:00.000000Z",
     *     "history_change": null,
     *     "extra_files": null,
     *     "emails": [
     *         "skyrem@qq.com"
     *     ],
     *     "subtotal": 1240,
     *     "query_order": {
     *         "id": 471912881575825408,
     *         "querySN": "TQ81137230302001"
     *     }
     * }
     */
    public function store(Request $request)
    {
        $this->getUserId();
        try {
            $data = [
                'queryId' => $request->input('queryId'),
                'email' => $request->input('email'),
                'arrivedAt' => $request->input('arrivedAt'),
                'containerNumber' => $request->input('containerNumber'),
                'freeChargeUntil' => $request->input('freeChargeUntil'),
                'freePerDiemUntil' => $request->input('freePerDiemUntil'),
                'shipUnloadAt' => $request->input('shipUnloadAt'),
            ];
            $validatorError = validator($data, TruckDeliveryOrder::$rules);
            if ($validatorError->fails()) {
                throw new ApiV3Exception($validatorError->errors()->first());
            }
            $order = $this->createOrder($data);
            $base64 = $request->input('doFileBase64');
            if ($base64) {
                $year = date('Y');
                $month = date('m');
                $key = "delivery-files/{$year}/{$month}/" . Helper::createUuid();
                $doUrl = Helper::uploadBase64Image($base64, $key);
                $order->saveDourl($doUrl);
                $order->save();
            }
            return $this->response($order);
        } catch (LogicException | ApiV3Exception $e) {
            throw new ApiV3Exception($e->getMessage());
        }
    }
}
