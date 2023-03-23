<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\UserPanel\ConfirmDiscountsTransferRequest;
use App\Http\Requests\Admin\UserPanel\ConfirmDiscountTestsTransferRequest;
use App\Http\Requests\Admin\UserPanel\ExportStatementsTransferRequest;
use App\Http\Requests\Admin\UserPanel\SaveDiscountsTransferRequest;
use App\Http\Requests\Admin\UserPanel\SaveProductsTransferRequest;
use App\Http\Requests\Admin\UserPanel\SaveUsersTransferRequest;
use App\Http\Requests\Admin\UserPanel\SaveVendorsTransferRequest;
use App\Http\Requests\Admin\UserPanel\TakeDiscountsTransferRequest;
use App\Http\Requests\Admin\UserPanel\TakeInvoicesToBillsTransferRequest;
use App\Http\Requests\Admin\UserPanel\TakeProductsTransferRequest;
use App\Http\Requests\Admin\UserPanel\TakeStatementsTransferRequest;
use App\Http\Requests\Admin\UserPanel\TakeVendorsTransferRequest;
use App\Services\UserPanel\UserPanelService;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserPanelController extends BaseController
{
    private UserPanelService $userPanel;

    public function __construct()
    {
        parent::__construct();
        $this->userPanel = app('user_panel');
    }

    /**
     * 拿取用户折扣-转发前端请求
     * @param TakeDiscountsTransferRequest $request
     * @param int $id 用户id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function takeDiscountsTransfer(TakeDiscountsTransferRequest $request, int $id) : JsonResponse
    {
        $retData = $this->userPanel->getOneDiscountForTransfer($id, $request->validated());
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * 保存用户折扣-转发前端请求
     * @param SaveDiscountsTransferRequest $request
     * @param int $id 用户id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function saveDiscountsTransfer(SaveDiscountsTransferRequest $request, int $id)
    {
        $retDat = $this->userPanel->postDiscountSaveForTransfer($id, $request->validated());

        return $this->response($retDat['data'], $retDat['message'], $retDat['code']);
    }

    /**
     * 确认用户折扣-转发前端请求
     * @param ConfirmDiscountsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function confirmDiscountsTransfer(ConfirmDiscountsTransferRequest $request)
    {
        $retData = $this->userPanel->postDiscountConfirmForTransfer($request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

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
     * 保存用户渠道配置数据-转发前端请求
     * @param SaveVendorsTransferRequest $request
     * @param int $id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function saveVendorsTransfer(SaveVendorsTransferRequest $request, int $id)
    {
        $retData = $this->userPanel->postVendorsSaveForTransfer($id, $request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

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
     * 保存用户产品配置数据-转发前端请求
     * @param SaveProductsTransferRequest $request
     * @param int $id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function saveProductsTransfer(SaveProductsTransferRequest $request, int $id)
    {
        $retData = $this->userPanel->postProductsSaveForTransfer($id, $request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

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
     * 获取用户账期设置-转发前端请求
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function getUsersTransfer(int $id)
    {
        $retData = $this->userPanel->getUser($id);

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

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
     * 导出账单-转发前端请求
     * @param mixed $bill_uuid
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function exportInvoicesTransfer(mixed $bill_uuid)
    {
        $retData = $this->userPanel->postExportInvoicesForTransfer($bill_uuid);
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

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
     * 获取用户流水-转发前端请求
     * @param TakeStatementsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function takeStatementsTransfer(TakeStatementsTransferRequest $request)
    {
        $retData = $this->userPanel->getStatementsForTransfer($request->validated());
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * 导出用户流水-转发前端请求
     * @param ExportStatementsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function exportStatementsTransfer(ExportStatementsTransferRequest $request)
    {
        $retData = $this->userPanel->postExportStatementsForTransfer($request->validated());
        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }
}