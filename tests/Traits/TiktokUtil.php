<?php

namespace Tests\Traits;

use Illuminate\Foundation\Testing\WithFaker;

trait TiktokUtil
{
    use WithFaker;

    public function generateOrder($params = []): array
    {
        $data = [
            "id" => $this->faker->randomNumber(9),
            "buyer_message" => $this->faker->sentence(),
            "cancellation_initiator" => $this->faker->randomElement(['SELLER', 'BUYER', 'SYSTEM']),
            "shipping_provider_id" => (string)$this->faker->randomNumber(9),
            "create_time" => now()->timestamp,
            "shipping_provider" => $this->faker->company(),
            "packages" => [
                [
                    "id" => $this->faker->randomNumber(9),
                ]
            ],
            "payment" => [
                "currency" => $this->faker->currencyCode(),
                "sub_total" => (string)$this->faker->numberBetween(1000, 9999),
                "shipping_fee" => (string)$this->faker->numberBetween(1000, 9999),
                "seller_discount" => (string)$this->faker->numberBetween(1000, 9999),
                "platform_discount" => (string)$this->faker->numberBetween(1000, 9999),
                "total_amount" => (string)$this->faker->numberBetween(1000, 9999),
                "original_total_product_price" => (string)$this->faker->numberBetween(1000, 9999),
                "original_shipping_fee" => (string)$this->faker->numberBetween(1000, 9999),
                "shipping_fee_seller_discount" => (string)$this->faker->numberBetween(1000, 9999),
                "shipping_fee_platform_discount" => (string)$this->faker->numberBetween(1000, 9999),
                "shipping_fee_cofunded_discount" => (string)$this->faker->numberBetween(1000, 9999),
                "tax" => (string)$this->faker->numberBetween(1000, 9999),
                "small_order_fee" => (string)$this->faker->numberBetween(1000, 9999),
                "shipping_fee_tax" => (string)$this->faker->randomFloat(2, 1, 50),
                "product_tax" => (string)$this->faker->randomFloat(2, 1, 50),
                "retail_delivery_fee" => (string)$this->faker->randomFloat(2, 1, 5),
                "buyer_service_fee" => (string)$this->faker->numberBetween(500, 2000),
                "handling_fee" => (string)$this->faker->numberBetween(500, 2000),
                "shipping_insurance_fee" => (string)$this->faker->numberBetween(500, 2000),
                "item_insurance_fee" => (string)$this->faker->numberBetween(500, 2000)
            ],
            "recipient_address" => $this->generateOrderAddress(),
            "status" => $this->faker->randomElement(['UNPAID', 'PAID', 'CANCELLED']),
            "fulfillment_type" => $this->faker->randomElement(['FULFILLMENT_BY_SELLER', 'FULFILLMENT_BY_TIKTOK']),
            "delivery_type" => $this->faker->randomElement(['HOME_DELIVERY', 'PICKUP']),
            "paid_time" => now()->timestamp,
            "rts_sla_time" => now()->timestamp,
            "tts_sla_time" => now()->timestamp,
            "cancel_reason" => $this->faker->sentence(),
            "update_time" => now()->timestamp,
            "payment_method_name" => $this->faker->creditCardType(),
            "rts_time" => now()->timestamp,
            "tracking_number" => $this->faker->bothify('??########'),
            "split_or_combine_tag" => $this->faker->randomElement(['combined', 'split','']),
            "has_updated_recipient_address" => false,
            "cancel_order_sla_time" => now()->timestamp,
            "warehouse_id" => (string)$this->faker->randomNumber(9, true),
            "request_cancel_time" => now()->timestamp,
            "shipping_type" => $this->faker->randomElement(['TIKTOK', 'SELLER']),
            "user_id" => (string)$this->faker->randomNumber(9, true),
            "seller_note" => $this->faker->sentence(),
            "delivery_sla_time" => now()->timestamp,
            "is_cod" => $this->faker->boolean(),
            "delivery_option_id" => (string)$this->faker->randomNumber(9, true),
            "cancel_time" => now()->timestamp,
            "need_upload_invoice" => $this->faker->randomElement(['NEED_INVOICE', 'NOT_NEEDED']),
            "delivery_option_name" => $this->faker->words(2, true),
            "cpf" => $this->faker->numerify('###.###.###-##'),
            "line_items" => [
                $this->generateOrderItem()
            ],
            "buyer_email" => $this->faker->safeEmail(),
            "delivery_due_time" => now()->timestamp,
            "is_sample_order" => $this->faker->boolean() ? 'TRUE' : 'FALSE',
            "shipping_due_time" => now()->timestamp,
            "collection_due_time" => now()->timestamp,
            "delivery_option_required_delivery_time" => now()->timestamp,
            "is_on_hold_order" => false,
            "delivery_time" => now()->timestamp,
            "is_replacement_order" => false,
            "collection_time" => now()->timestamp,
            "replaced_order_id" => (string)$this->faker->randomNumber(9),
            "is_buyer_request_cancel" => false,
            "pick_up_cut_off_time" => now()->timestamp,
            "fast_dispatch_sla_time" => now()->timestamp,
            "commerce_platform" => "TIKTOK_SHOP",
            "order_type" => $this->faker->randomElement(['ZERO_LOTTERY', 'STANDARD']),
            "release_date" => now()->timestamp,
            "handling_duration" => [
                "days" => (string)$this->faker->numberBetween(1, 14),
                "type" => $this->faker->randomElement(['BUSINESS_DAY', 'CALENDAR_DAY'])
            ],
            "auto_combine_group_id" => (string)$this->faker->randomNumber(8),
            "cpf_name" => $this->faker->name()
        ];

        return array_merge($data, $params);
    }

    public function generateOrderItem($params = []): array
    {
        $data = [
            "id" => (string)$this->faker->randomNumber(9),
            "sku_id" => (string)$this->faker->randomNumber(9, true),
            "combined_listing_skus" => [
                [
                    "sku_id" => (string)$this->faker->randomNumber(9, true),
                    "sku_count" => $this->faker->numberBetween(1, 5),
                    "product_id" => (string)$this->faker->randomNumber(9, true),
                    "seller_sku" => $this->faker->bothify('????-#####')
                ]
            ],
            "display_status" => $this->faker->randomElement(['UNPAID', 'PAID', 'SHIPPED']),
            "product_name" => $this->faker->words(3, true),
            "seller_sku" => $this->faker->bothify('SKU-#####'),
            "sku_image" => $this->faker->imageUrl(),
            "sku_name" => $this->faker->word(),
            "product_id" => (string)$this->faker->randomNumber(9, true),
            "sale_price" => (string)$this->faker->randomFloat(2, 0, 100),
            "platform_discount" => (string)$this->faker->randomFloat(2, 0, 50),
            "seller_discount" => (string)$this->faker->randomFloat(2, 0, 50),
            "sku_type" => $this->faker->randomElement(['PRE_ORDER', 'REGULAR']),
            "cancel_reason" => $this->faker->sentence(),
            "original_price" => (string)$this->faker->randomFloat(2, 0, 100),
            "rts_time" => now()->timestamp,
            "package_status" => $this->faker->randomElement(['TO_FULFILL', 'SHIPPED']),
            "currency" => $this->faker->currencyCode(),
            "shipping_provider_name" => $this->faker->company(),
            "cancel_user" => $this->faker->randomElement(['BUYER', 'SELLER']),
            "shipping_provider_id" => (string)$this->faker->randomNumber(9, true),
            "is_gift" => $this->faker->boolean(),
            "item_tax" => [
                [
                "tax_type" => "SALES_TAX",
                    "tax_amount" => (string)$this->faker->randomFloat(2, 0, 30),
                    "tax_rate" => (string)$this->faker->randomFloat(2, 0, 1)
                ]
            ],
            "tracking_number" => $this->faker->bothify('??########'),
            "package_id" => (string)$this->faker->randomNumber(9, true),
            "retail_delivery_fee" => (string)$this->faker->randomFloat(2, 0, 5),
            "buyer_service_fee" => (string)$this->faker->numberBetween(500, 2000),
            "small_order_fee" => (string)$this->faker->numberBetween(1000, 9999),
            "handling_duration_days" => (string)$this->faker->numberBetween(1, 14),
            "is_dangerous_good" => $this->faker->boolean()
        ];
        return array_merge($data, $params);
    }

    public function generateOrderAddress($params = []): array
    {
        $data = [
                "full_address" => $this->faker->address(),
                "phone_number" => $this->faker->e164PhoneNumber(),
                "name" => $this->faker->name(),
                "first_name" => $this->faker->firstName(),
                "last_name" => $this->faker->lastName(),
                "address_detail" => $this->faker->secondaryAddress(),
                "address_line1" => $this->faker->streetAddress(),
                "address_line2" => $this->faker->secondaryAddress(),
                "address_line3" => " ",
                "address_line4" => " ",
                "district_info" => [
                    [
                        "address_level_name" => "Country",
                        "address_name" => $this->faker->country(),
                        "address_level" => "L0"
                    ],
                    [
                        "address_name" => $this->faker->state(),
                        "address_level" => "L1",
                        "address_level_name" => "State"
                    ],
                    [
                        "address_name" => $this->faker->city(),
                        "address_level" => "L2",
                        "address_level_name" => "County"
                    ],
                    [
                        "address_name" => $this->faker->address(),
                        "address_level" => "L3",
                        "address_level_name" => "City"
                    ]
                ],
                "delivery_preferences" => [
                    "drop_off_location" => $this->faker->randomElement(['Front Door', 'Back Porch', 'Mail Room'])
                ],
                "postal_code" => $this->faker->postcode(),
                "region_code" => $this->faker->countryCode()
            ];
        return array_merge($data, $params);
    }
}
