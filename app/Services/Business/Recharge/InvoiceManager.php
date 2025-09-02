<?php

namespace App\Services\Business\Recharge;

use App\ChargeInvoice;
use App\ChargeOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Internal\Sender\SenderService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InvoiceManager
{
    public function submitInvoiceApplication(array $data): ChargeInvoice
    {
        DB::beginTransaction();
        try {
            $this->validateInvoiceData($data);
            // 检查之前是否有开票记录
            $lastInvoice = ChargeInvoice::where('charge_order_id', $data['charge_order_id'])
                ->whereIn('invoice_status', [ChargeInvoice::STATUS_REJECTED])
                ->first();
            if ($lastInvoice) {
                // 删除之前失败的记录，允许重新申请
                $lastInvoice->delete();
            }

            $chargeInvoice = ChargeInvoice::create([
                'charge_order_id' => $data['charge_order_id'],
                'user_id' => $data['user_id'],
                'invoice_type' => $data['invoice_type'],
                'company_name' => $data['company_name'],
                'tax_number' => $data['tax_number'] ?? null,
                'registration_number' => $data['registration_number'] ?? null,
                'company_address' => $data['company_address'] ?? null,
                'email' => $data['email'] ?? null,
                'invoice_status' => ChargeInvoice::STATUS_PENDING,
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);

            DB::commit();
            Log::info('Invoice application submitted successfully', ['invoice_id' => $chargeInvoice->id]);

            return $chargeInvoice;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Invoice application submission failed', ['error' => $e->getMessage(), 'data' => $data]);
            throw new LogicException(Helper::trans('invoice.submit-failed') . ': ' . $e->getMessage());
        }
    }

    public function completeInvoice(int $chargeOrderId, $reviewerId, array $completionData): bool
    {
        DB::beginTransaction();
        try {
            $invoice = ChargeInvoice::where('charge_order_id', $chargeOrderId)->with(['chargeOrder','user'])->firstOrFail();

            if ($invoice->invoice_status !== 'pending') {
                throw new LogicException(Helper::trans('invoice.status-not-completable'));
            }

            $invoice->update([
                'invoice_status' => 'issued',
                'invoice_file' => $completionData['invoice_file'],
                'reviewer_id' => $reviewerId,
                'review_time' => Carbon::now(),
            ]);

            if ($invoice->email && $completionData['invoice_file']) {
                $this->sendInvoiceEmail($invoice);
            }

            DB::commit();

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new LogicException(Helper::trans('invoice.complete-failed') . ': ' . $e->getMessage());
        }
    }

    public function failInvoice(int $chargeOrderId, $reviewerId, array $failReason): bool
    {
        DB::beginTransaction();
        try {
            $invoice = ChargeInvoice::where('charge_order_id', $chargeOrderId)->firstOrFail();

            if (!in_array($invoice->invoice_status, ['pending'])) {
                throw new LogicException(Helper::trans('invoice.status-not-failable'));
            }

            $invoice->update([
                'invoice_status' => ChargeInvoice::STATUS_REJECTED,
                'reviewer_id' => $reviewerId,
                'review_time' => Carbon::now(),
                'review_comment' => $failReason['review_comment'],
                'review_image' => $failReason['review_image'],
            ]);

            DB::commit();

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new LogicException(Helper::trans('invoice.fail-operation-failed') . ': ' . $e->getMessage());
        }
    }

    public function canApplyInvoice(int $chargeOrderId): bool
    {
        $chargeOrder = ChargeOrder::findOrFail($chargeOrderId);

        if ($chargeOrder->pay_state !== 'paid') {
            return false;
        }

        $existingInvoices = ChargeInvoice::where('charge_order_id', $chargeOrderId)
            ->whereIn('invoice_status', ['pending', 'processing', 'completed'])
            ->count();

        return $existingInvoices === 0;
    }

    protected function validateInvoiceData(array $data): void
    {
        $requiredFields = ['charge_order_id', 'user_id', 'invoice_type', 'company_name'];

        foreach ($requiredFields as $field) {
            if (!isset($data[$field]) || empty($data[$field])) {
                throw new LogicException(Helper::trans('invoice.missing-required-field', ['field' => $field]));
            }
        }

        if (!in_array($data['invoice_type'], ['vat', 'invoice'])) {
            throw new LogicException(Helper::trans('invoice.invalid-type'));
        }

        $chargeOrder = ChargeOrder::findOrFail($data['charge_order_id']);
        if ($chargeOrder->user_id !== $data['user_id']) {
            throw new LogicException(Helper::trans('invoice.charge-order-user-mismatch'));
        }

        if (!$this->canApplyInvoice($data['charge_order_id'])) {
            throw new LogicException(Helper::trans('invoice.cannot-apply'));
        }

        if ($data['invoice_type'] === 'vat') {
            if (empty($data['tax_number'])) {
                throw new LogicException(Helper::trans('invoice.vat-requires-tax-number'));
            }
        }

        if (isset($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            throw new LogicException(Helper::trans('invoice.invalid-email'));
        }
    }

    protected function sendInvoiceEmail(ChargeInvoice $invoice)
    {
        try {
            if (!$invoice->email || !$invoice->invoice_file) {
                return;
            }
            $userName = $invoice->company_name ?? $invoice->user()->name;
            $sender = app(SenderService::class);
            $sender->email(
                $invoice->email,
                'invoice',
                $userName,
                Helper::trans('invoice.email-title'),
                [
                    'username' => $userName,
                    'invoice_url' => $invoice->invoice_file,
                    'charge_order_id' => $invoice->chargeOrder->charge_order_id,
                ]
            );
        } catch (\Exception $e) {
            Log::error('Invoice email sending failed', [
                'invoice_id' => $invoice->id,
                'error' => $e->getMessage()
            ]);
        }
    }
}
