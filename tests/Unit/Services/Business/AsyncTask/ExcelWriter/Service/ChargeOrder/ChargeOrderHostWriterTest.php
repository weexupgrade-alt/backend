<?php

namespace Tests\Unit\Services\Business\AsyncTask\ExcelWriter\Service\ChargeOrder;

use App\Services\Business\AsyncTask\ExcelWriter\Service\ChargeOrder\ChargeOrderHostWriter;
use Tests\UnitTestCase;
use App\ChargeOrder;
use App\ChargeInvoice;
use App\AdminUser;
use App\BankAccount;
use Illuminate\Support\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class ChargeOrderHostWriterTest extends UnitTestCase
{
    use DatabaseTransactions;

    public function testTransform()
    {
        factory(BankAccount::class)->create([
            'is_active' => true,
            'channel_name' => 'test_channel',
            'account_info' => json_encode(['bank_name' => 'test_bank'])
        ]);

        $creator = factory(AdminUser::class)->create([
            'username' => 'test_creator'
        ]);

        $order = factory(ChargeOrder::class)->create([
            'user_id' => 12345,
            'charge_order_id' => 'CO123',
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'statement_id' => 'ST123',
            'actual_deposit_amount' => 100.00,
            'currency' => 'USD',
            'paid_at' => Carbon::parse('2023-01-01 12:00:00'),
            'amount' => 100.00,
            'remittance_currency' => 'USD',
            'remittance_date' => Carbon::parse('2023-01-01'),
            'payer_name' => 'test_payer',
            'remittance_channel' => 'test_channel',
            'service_fee_amount' => 5.00,
            'creator_id' => $creator->id,
            'creator_type' => AdminUser::class,
            'created_at' => Carbon::parse('2023-01-02 12:00:00'),
            'bank_transaction_no' => 'BANK123',
            'review_time' => Carbon::parse('2023-01-03 12:00:00'),
            'review_comment' => 'review_comment',
        ]);

        $invoice = factory(ChargeInvoice::class)->create([
            'charge_order_id' => $order->id,
            'invoice_status' => 'pending', // for humanState
            'invoice_type' => 'vat', // for humanType
            'email' => 'test@example.com',
            'review_comment' => 'invoice_comment',
        ]);

        $order->setRelation('invoice', $invoice);

        $writer = new ChargeOrderHostWriter([$order], 'test.csv');

        $result = $writer->toDataArray();

        $expected = [
            [
                'CO123',
                12345,
                $order->humanChargeType(),
                $order->humanState(),
                'ST123',
                $order->deposit_amount,
                '2023-01-01 12:00:00',
                $order->remittance_amount,
                '2023-01-01',
                'test_payer',
                'test_bank',
                $order->service_fee,
                $invoice->humanState(),
                $invoice->humanType(),
                'test_creator',
                '2023-01-02 12:00:00',
                'BANK123',
                '2023-01-03 12:00:00',
                $order->humanState(),
                'review_comment',
                'test@example.com',
                'invoice_comment',
            ],
        ];

        $this->assertEquals($expected, $result);
    }

    public function testHeader()
    {
        $writer = new ChargeOrderHostWriter([], 'test.csv');

        $expected = [
            '业务编码',
            '客户ID',
            '充值方式',
            '充值状态',
            '流水号',
            '充值金额',
            '充值时间',
            '汇款金额',
            '汇款日期',
            '付款人/公司',
            '收款渠道',
            '手续费',
            '开票状态',
            '发票类型',
            '创建人',
            '创建时间',
            '水单交易号',
            '审核时间',
            '审核结果',
            '审核备注',
            '电子邮箱',
            '发票备注',
        ];

        $this->assertEquals($expected, $writer->toHeaderArray());
    }
}
