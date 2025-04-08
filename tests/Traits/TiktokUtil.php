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

    public function getPdfContent(): string
    {
        return "JVBERi0xLjQKMSAwIG9iago8PAovVHlwZSAvQ2F0YWxvZwovUGFnZXMgMyAwIFIKPj4KZW5kb2JqCjIgMCBvYmoKPDwKL1R5cGUgL091dGxpbmVzCi9Db3VudCAwCj4+CmVuZG9iagozIDAgb2JqCjw8Ci9UeXBlIC9QYWdlcwovQ291bnQgMQovS2lkcyBbMTggMCBSXQo+PgplbmRvYmoKNCAwIG9iagpbL1BERiAvVGV4dCAvSW1hZ2VCIC9JbWFnZUMgL0ltYWdlSV0KZW5kb2JqCjUgMCBvYmoKPDwKL1R5cGUgL0ZvbnQKL1N1YnR5cGUgL1R5cGUxCi9CYXNlRm9udCAvSGVsdmV0aWNhCi9FbmNvZGluZyAvTWFjUm9tYW5FbmNvZGluZwo+PgplbmRvYmoKNiAwIG9iago8PAovVHlwZSAvRm9udAovU3VidHlwZSAvVHlwZTEKL0Jhc2VGb250IC9IZWx2ZXRpY2EtQm9sZAovRW5jb2RpbmcgL01hY1JvbWFuRW5jb2RpbmcKPj4KZW5kb2JqCjcgMCBvYmoKPDwKL1R5cGUgL0ZvbnQKL1N1YnR5cGUgL1R5cGUxCi9CYXNlRm9udCAvSGVsdmV0aWNhLU9ibGlxdWUKL0VuY29kaW5nIC9NYWNSb21hbkVuY29kaW5nCj4+CmVuZG9iago4IDAgb2JqCjw8Ci9UeXBlIC9Gb250Ci9TdWJ0eXBlIC9UeXBlMQovQmFzZUZvbnQgL0hlbHZldGljYS1Cb2xkT2JsaXF1ZQovRW5jb2RpbmcgL01hY1JvbWFuRW5jb2RpbmcKPj4KZW5kb2JqCjkgMCBvYmoKPDwKL1R5cGUgL0ZvbnQKL1N1YnR5cGUgL1R5cGUxCi9CYXNlRm9udCAvQ291cmllcgovRW5jb2RpbmcgL01hY1JvbWFuRW5jb2RpbmcKPj4KZW5kb2JqCjEwIDAgb2JqCjw8Ci9UeXBlIC9Gb250Ci9TdWJ0eXBlIC9UeXBlMQovQmFzZUZvbnQgL0NvdXJpZXItQm9sZAovRW5jb2RpbmcgL01hY1JvbWFuRW5jb2RpbmcKPj4KZW5kb2JqCjExIDAgb2JqCjw8Ci9UeXBlIC9Gb250Ci9TdWJ0eXBlIC9UeXBlMQovQmFzZUZvbnQgL0NvdXJpZXItT2JsaXF1ZQovRW5jb2RpbmcgL01hY1JvbWFuRW5jb2RpbmcKPj4KZW5kb2JqCjEyIDAgb2JqCjw8Ci9UeXBlIC9Gb250Ci9TdWJ0eXBlIC9UeXBlMQovQmFzZUZvbnQgL0NvdXJpZXItQm9sZE9ibGlxdWUKL0VuY29kaW5nIC9NYWNSb21hbkVuY29kaW5nCj4+CmVuZG9iagoxMyAwIG9iago8PAovVHlwZSAvRm9udAovU3VidHlwZSAvVHlwZTEKL0Jhc2VGb250IC9UaW1lcy1Sb21hbgovRW5jb2RpbmcgL01hY1JvbWFuRW5jb2RpbmcKPj4KZW5kb2JqCjE0IDAgb2JqCjw8Ci9UeXBlIC9Gb250Ci9TdWJ0eXBlIC9UeXBlMQovQmFzZUZvbnQgL1RpbWVzLUJvbGQKL0VuY29kaW5nIC9NYWNSb21hbkVuY29kaW5nCj4+CmVuZG9iagoxNSAwIG9iago8PAovVHlwZSAvRm9udAovU3VidHlwZSAvVHlwZTEKL0Jhc2VGb250IC9UaW1lcy1JdGFsaWMKL0VuY29kaW5nIC9NYWNSb21hbkVuY29kaW5nCj4+CmVuZG9iagoxNiAwIG9iago8PAovVHlwZSAvRm9udAovU3VidHlwZSAvVHlwZTEKL0Jhc2VGb250IC9UaW1lcy1Cb2xkSXRhbGljCi9FbmNvZGluZyAvTWFjUm9tYW5FbmNvZGluZwo+PgplbmRvYmoKMTcgMCBvYmogCjw8Ci9DcmVhdGlvbkRhdGUgKEQ6MjAwMykKL1Byb2R1Y2VyIChGZWRFeCBTZXJ2aWNlcykKL1RpdGxlIChGZWRFeCBTaGlwcGluZyBMYWJlbCkNL0NyZWF0b3IgKEZlZEV4IEN1c3RvbWVyIEF1dG9tYXRpb24pDS9BdXRob3IgKENMUyBWZXJzaW9uIDUxMjAxMzUpCj4+CmVuZG9iagoxOCAwIG9iago8PAovVHlwZSAvUGFnZQ0vUGFyZW50IDMgMCBSCi9SZXNvdXJjZXMgPDwgL1Byb2NTZXQgNCAwIFIgCiAvRm9udCA8PCAvRjEgNSAwIFIgCi9GMiA2IDAgUiAKL0YzIDcgMCBSIAovRjQgOCAwIFIgCi9GNSA5IDAgUiAKL0Y2IDEwIDAgUiAKL0Y3IDExIDAgUiAKL0Y4IDEyIDAgUiAKL0Y5IDEzIDAgUiAKL0YxMCAxNCAwIFIgCi9GMTEgMTUgMCBSIAovRjEyIDE2IDAgUiAKID4+Ci9YT2JqZWN0IDw8IC9GZWRFeEdyb3VuZCAyMCAwIFIKPj4KPj4KL01lZGlhQm94IFswIDAgMjg4IDQzMl0KL1RyaW1Cb3hbMCAwIDI4OCA0MzJdCi9Db250ZW50cyAxOSAwIFIKL1JvdGF0ZSAwPj4KZW5kb2JqCjE5IDAgb2JqCjw8IC9MZW5ndGggNDc2OQovRmlsdGVyIFsvQVNDSUk4NURlY29kZSAvRmxhdGVEZWNvZGVdIAo+PgpzdHJlYW0KR2F0VTg\/JnI9IiZcX1Y7cyk5NiRXJ2pESikxUlVVLmpSQGUsXF9FJldUJU0pW1puJy8yNUdpcGxoZjx1XS1RaWk\/bWkkSEtNSi0ha0tKMDUKKyEsYlJRKDplWStcMGhHJFowLmwqayRTYDNUQDcwYFJXWj1CPGwuTy4mOipgaURNYGdqJ1NkbVNLcmsqQydbNDFHZUBiKDckW14oYEVOM24KW0oidDldUk9xcFFPZGYyZ1ZsRCdDPkxSbDNTV050Xz09dVUvbERaPE1zbyEjRzxVRU5wcDlfb0kuP1szIzhiWj9AX05gP05GIS5nazRPM2QKSHVlY1A5dWMrYlE4KGtJY2g\/Sj9xO1VIJXI4TE5IVDBOM2pVXEpHUmBda1hgYkg1TURwdCoiJDAjKV0ybWU2LyFYYjc+QG11SjhGbSZjPjkKUjo2WW5uUTRvPWlwZ2U\/J3Q4QSwrXyJXM0ZTR09JbThTUllxPUBCYGZAU2N0UWJRZDRdbVRXRl9mNzFjX3I0SkpTbTVXLnJjbjdWYk8oNTIKbGcoVk9EPi5ETWZzIkJTT0hhIzNrNUM\/KklydDVNZDc1IjYrMiw6N3E4R2g2TChkZEtpRC5yOGUqV05wVDBHP25tUV5MPWk+MyNyREpDTWIKaiYpQW0vNWg6WD4iU0wqXF5PNy1GWj9EKFJDTVJlWiloVHRZNClDKkRuZSI\/RURRTmo5T1Q2IWNKLydBPkIkLVU5TDBkTTBiQThuKzxsN08KK2VlJEpFVmszOVU7ZVJabGFQMGJoYDsuSyIwKEJXJyNRSE8mY1pqOkAqZ0hEOipTRE1NdWIzNTtHbmBsOEUyNkZnMSkhZ0sob3E4YTxbNCwKIWhPMiQuYjNIUzBJS1RMQVVKLUJacGVkUE5PK0csPF49JGE0QyQ8SlF1QDohbUlQJGA+VCkrXiRtKEUiTSxPbmxmOWUjTWIoZVVjMzhhWDEKZ1k2cyhQdEVsbG0xZVgxKTIhMnNESFRqVUlXbjVUQDRtT1pnPDh0NytVYk5yQFNuaE9eOjtKLzBrUkM+Oyk4VmdKVEhbM19ES2I1O0ghbTwKcF9zXDZNM0RWbTZxIUZNNTgjT2QiblMtSWI1NjldTHFBNFJhOUlXVTNHSWNjZSNtYUBbMk8rXUA2VU9MWWZqOEVNRWhmTUE0KWpqYz1JKkcKRzk1V2pKSipFaDYpLmdPUUQ4bmQvVHEubDRXLSdwaz5ZWz87a01wbD5XQVRvbjBqW00jWUxVO1MwRDhsQT9bSkg6UjcvVVMwcm4oblcpUWYKMjlbcDgiW2U8MmpNJiZrLy9BRDEkSWVfKCsyYENzS0glMTAnWy5qc1YqMGNfYm1EaTtQLzNsJDUlLG9ccjMyJEAkOWx0XiM7c188QUxRZkAKUS4\/UU4qbzppOilXb0o5S2AtUk1TX1BdXjpNMyJMUkRRQFVWZUZJK1FxcUBYQjxeQWxGKUopczNLOGJSVjMvI3EmaV9lRlBKS2lwMjlbRkIKJFpqPVRDKEtoW0NEbVknPVs4YCJXdTFnTz1eSj03J1s0VVxCO0ZQOjY6ciQ2JC01JVU5a0tXITMnb2E6MykzPy0xK2djb2VXVTR0V2JQTzAKKVgjT00lKHQzXlNIPSRCZyNRIWlZPF8zUjtXbjVLY0g2NSozK25jdGczZkonaSkpdCpPWlAuNjUwXyYrJGVIKSYnOWt0QFk\/QmVSIWxbITsKZWpLZl9EOlpqNGkxKmBxOUI+Vz5iZklNJVs0NUZARiklbCZPSGdHKydKSi8jOyluIltgKTJBZiRqJVxGKDZRVHNWbDNcPTZSLjpPN1ZGTTMKY05WVEVkOD5uIiRLb3M8PWdqdUM6NUxzUzwlT2BLYCZvITQ4JktfP0o1VVonQFgsSEZkXUU3QTBYITAjM0wzI0lOayY\/LTgpcCxnX19UaGkKTlhcamsnWyVrO1M1NCg6PXMhLFdsUVtRJzJkRzoyNEBfaHAsIlg4WF5wJiV0YzhlN2tiYl5vKXFHXlkqbHJyRz4xUipvby8+SDBaTG41Qy4KLkVqNTo1LHRubiIzUFlPUEpPIzZeJ1Zxcm5uNWVOWzkubEpfN1xjbF9kM3BUNjhWJzBKaVAyK2I9cC1BL0AtVFssRnVoN2pbJTlWNG9qWTEKQFlvL2Bua0JRY2spbWNbLGNjMS9naD47IVZxK0ouV0VGY3JFbUJzWy4lIihLRDQycTokKSpfQDFJWztwbCljJClHYSUrXmcjQ0M9LVZwPi0KV3RZYyo5ciQ5IURoJGNGY08oRi9HREMpSy5AZWl1LFRbajkvRyE9ZmpfMSNbKmVDWD5iRyQvIUBBUjIvPDkoWF5QaENDSydvO18oTiFUalIKWk5ISDxqNUtHYC1sK2U\/MzoxQ1k8Qy9aX1tRR0prJzwkUVxqMnI1bz9kJ0tlajFIRDs0T15VKUhEUXFPK0snM2NjLGdZNlc9amZZPVlEMWoKWlwqcDdINUxITSZnXDkucWYlLFhbRFltN083Ni1NQ2RRXFdpVzxhIzFqYjddIUM+QWVVOzliPUk1Syl0ZyFcVVZrTmpMTFVUR2tvMUFubz8KajNvdDgmU2dSKDpJLjZYPUtFKjUoSEM6XGBNOXNqKG9fX29OTDc7bTNERC1LYlwpVjsuT19VVjxYWUVyRXRpNllRXXItc00zN1FjRTZkbkUKOzVzcW1VYS5JdWRQLVVAMzQjbk8jST9EKlBdK20kSS42dC1gVi9yP0xbVChVNS5SIWw7ZmU4PSZLX1FjVHBCalQqKE1hWyQpTzk+I2M2RVwKZGddO0dsUio7NjdLJ2srcENbI0E9Z2Rqam4mX1VEOm1AIi1DTGZUPUFQK0JOX1guWi5vN1FOc0IzVHJpUkk\/QFwrUVAvXW1WSC5EKj9yXVoKb0E3SjRATGQvQEhTIUxXI1A2S3QldD1OQWBVai0vbkZedSlxOlhZRCVdP3U5Mj5wMjlvaFdIY05FI3UlJGtdKUY9LispVVJkK2dFbChkWXQKIWpcX0VPOD4uRi1fWmFBNkY3PDJoIUNaIkouRyhaYThENFdVTSZVM1t1MiZoY2JCO01MTXNWVnBZUTAuZFBFazRdTlI+TmlBYWA0QmpJcW8KYlg6YyVrQDUsLzVzb3QqaVBUcmFnSzNoRFsyamI2PSs+dCRLV3NTcFE9LTtSPWFmMi83OylcLFVfP3QuQEMkbSk7aV9VTWMuWS4uZFwqVWUKNGAoUzFXQU10dGlqbyk5Z0doXldHVDleIysyRGg5LTIuYVxhZVdvT1IyP10lPSgxLidiPjlgNktlblM2Pl9zVillMT9fdDRjVSxRRiFzXFUKImplXHIuWFJdNVVVRj8oW1JBUCdQSzVfaUUwUlUuKD5fIV5hV2FWQi1XKicyT1UranEySkpLNUJxMU9Sa1JwQD5qNkxFSDdBT2x0VTJrcHQKTHEiKkllbU9vYCFwRElyaFlKO1U9USNmI3BHVyM+OGBAPE09Uzs5TSJmIWMwVkJhTUstVzA+K08pbCdnMV9kPCtmcSQsQ0I7bHIzMkIiWTcKQGsxcV1VaTkoUT01LidEbkg7N2QxZXBLQk0lbjVhJmBWdGlLLXNMWTdbQEUzMzlNOFFnTmZfI1c8Y1I2OS1UQDpXaWRNMmNjLy5oRWM+LjsKOj8ua0VDTHVvR3BPITFiJ01LXilGL2ZdTkQpdTlgPFxoXjFIKGJEZ1dCP3RWSFEkYktmSUA2bkJSLy80Y3FQZkIuOkRRXjokLG5nITUvX3UKNEw1KzcuJjE5OjpwPVAwMzJdPWpiZm4ibHFsVG9fX1FvIiVkJlQ+RTJKImVOT24wM2xqaS8qJVk+aVJXN3NeLSVUQ0F1RlAkLmshMUlcVXUKKGE1YXQ5PDJiQClYKDEvRG8uSzcrJUwoKjlgNkUxPSspWEtHRzUuVS1vJnBsVi9UYyZUYVpqYylgdUAuTTkyUUU\/QzxNOGZWKG1NO0BSRzsKUEpYa0EuYXEqPlVsJ2JSMFJdUHRIRHNgJm9iJyxtNE85Rz5YRSJANldcPFBHLyEzXSwoWWQjLEA7X01sbGg6ZkhQTicrRD9rPWNbUWA7JHAKajhHaV5XNk5LWDFzV15MTWJNbU0ncEk3Zi9DNS50WT4iV0E6ZSYvZExvLiU0LiVKb1tPPXVWJlxGXkdeK2NDJ3EpWCpLZDljJSspSWhKM2AKU2kiZWUtLSxoUF9DYCMsZSthWCY5ZEhgW0FoWVssUWA7JkZaKS1NMDg1RHRHZG0xKzFbbGomZSNqTVs9MVZbL3BeJidlMSlpKm1gLi8kN3QKSFovPDNCVjk6cUs5LyFPQUBPamc2S1gjYl9EcnROTU86T0NhdC9vc1oqXnQ\/SER0QURwNUAlbjwxOShYQzdLTDpxWDQ3dStQMmphUiteUiYKa2JVVm8ocmNnclonODBDL09CUVFsNkRgWilBbytpQjRRKHU7P1BgU2EqRSdzQ0lPQyhHU2BVdSdvMUs\/UUlxKWUiNEokTiMuZ2RZSD47RXEKYSJAI01lTmc8QCtAWUReWiNGSFNvaXBsI1BsYzkuOHIhTDdlWFMpcj4nJGknY21yLGJrX3AsM0J1W1BUUD1ia2g7WT9NTHJGcG5uLVNrRj0KMXNRdCUuJHA+TjFlTCsuYGhnXCNRJiFrb3AjY2M6XkAucWQ3Jk4jSmxINCtPW08oMEZAK0IkMnBLSjonPFosQWtuMTBVOFFpNFRmZUYsTk8KaEhLMVlZQlMtImVMMlkrU1paPF1HPkJodTRNLzJdY0VGQ1NUIlROYjxPPF9yKl8tOW0vIk5rTT5NbWQkbUUrckE\/WEEyJls2Oyh1cD9PZiEKIyxhSihmaHQmRWRRSkpXZi9tM0NzKXMxJjM1Oz9EaEhdJG8tSiRfXDBAJyU1QzZSXEIzZ1cvRmBaVWI4Zjw0NEI0VDRSTlQwLk1uZEohOy0KYilnaThGaysmWzUyP2w2W0BRWiRGZmgmSS9NVzFKWSs7XkFkQHFkcm5MUUskcmxZWlI0IUs2X1FEdStUIXA8TmdNUyROTVNuVWNsQDg9ZTwKNEVwTzxjUC4zWSRLZFRZVGt1cGpbNEFzPGRRIUg0a1dadHJHJTdIcnBmcUEnOTtWbTxXT25bdGZ0cihqKiJPIiJka0lbZk1zZixZQlttVDYKMSoqODRBKVZuM2gtKjhkazJnPFRHQzgiKSRLZGtQYiZfPj9lSzB1JGRHV0QrVmBfQjIrcEg4W0hMYilHKlgtVmYsMktlNW9COFoyOkVKPyUKPjRPNkA\/cXFjMikkJEFrSm5CbyEnSyIlVWUqKzs+Pl5IYC5WNiwjImJTTT5TRUorZyMtSE5OVmk9SWlpQmEzVjMrLHEpcE5Ea2ZAZC9ySzkKNWA6WWZfNSg6Qz9DP2xYTiMwJlNFTy1rRyFwPTAxXThVWiYxIk9kU2VbaVFsYmI5NyNga2FwY1Y7RW9MKDZRVHNtQ1RqLmBuYExBNi87Pk4KN1lGbiVdWlIhcCxWPSEkLWI6N2Q5RkJycEMsNlNxJlcoUWFqN2ldPTIwLjZLPXFnL1dRWkpKJmNMJmxANmc7QVNjISFkWmtMSC1rPE5WWikKYnFDXmBjX0NgRS06Nl5TL1VQaSgyajxOLCksLlg7amRgNGdOZi5eOjtCbVFuPmBtJE8vTUVIKV0sQDpPN1REIi0xc1JUYiROMF5ILG5tcEkKXVQnPWYxc1MwWXJANjg1VGxeXDEjTSc+MktsYkY6OltjT0c5RkJyb1dhVSddbklRIjkmUEZJMUYjMFpXVGxbdCpgRlEsVk5INm5UP0JyQCYKUnBTb0BtcnM8WWoyMFNJcWpIYkFqNG09TkIiays2VD5qKXRnPSYkYnAybT9NYypaXF8zUy4xWzQzYTZ1LkNFMi4jSE02TSpncWUpJlpraygKN2s0b3JSITJJV2QrZ2JOLWgqPixBRCNdPmtGPGIocTcraj5VIidNMz4+LENlUHBzX2BGJ2hrZ2RMMUpVOGBQMUlBYClZakwwaztyKiZMZ0AKZGw9TyUnXiZkP2UsXWFHO15jRS5OSDZvR1src0FFKCFIIlpiJWhFczQoW3BGRypjLEtqR0BCcSpwaWpXSTk2UCJSJSNKTEQlIz06YTRMZygKV2FUY2RlV3F0SEZKJGA6OCpUZiNoUm1gOEFJXVhAJGtwPk8yKENcZVtENDozZ0FyNVRQdCpeLU4vYCMyaGY\/bDdxR0BIWEMyWiphNisqSHIKKm5CKGVsOmxEcmVpXk9TQWIjXDFGIVZnTiglL2dBJEg6VGBtQU5MTmhnPmdFQUhdVVNIM2JJKSRBXjkoTFpTUGBcZ0g1fj4KZW5kc3RyZWFtCmVuZG9iagoyMCAwIG9iago8PCAvVHlwZSAvWE9iamVjdAovU3VidHlwZSAvSW1hZ2UKL1dpZHRoIDExOAovSGVpZ2h0IDQ3Ci9Db2xvclNwYWNlIC9EZXZpY2VHcmF5Ci9CaXRzUGVyQ29tcG9uZW50IDgKL0xlbmd0aCA0NTAKL0ZpbHRlciBbL0FTQ0lJODVEZWNvZGUgL0ZsYXRlRGVjb2RlXQo+PnN0cmVhbQpHYiIvZUpJXVI\/I1huTGdUNjxkZi9JLiY\/Qj1oY0RhZy1yRDRdMCVQZk1UWitgUVNJK0pdQ14mckQzQThsTThubkZGUCFJLmYqallDMlRuWwo8N2koN1w8SkghPHVWdW0zSEpmazw4KSslWk4qTWYtcyVsPlZaVUNzLDlgOW9XJlRNJS9jZ21KVSUuZkxoYkkkJz5CZ3VfaUBRK0MmYldyNgozRENNNi9GVU10LERCXiwqUjAwcyJdV0ZHQzBqOiNXYTRnVzwqUWVUOyw\/O0JTIW9ydTV1JF8zQjJqXDJDLidiLkZYcUBYMUEqLGFcU2FHSgo6bk1rY0lRXC5KZjowNTdfLUw0SjwlMlFNbUlhb0BcODhGS0diMXAsbVc7JS5ITkMuO1YuK2BkKXM6ckJoVWpMSEJYMlJDXjlfcTgxblZbSwpMPTJRQkZ0O3JUQ242W2ZwbXByN1NfY0chZFdbLHNYMSsrOFI8KS0lRmNVLmtScFdTKVhFOzkrOzRsUytfNkFzcmNFYlFMY0lFY187JU1LRQozY2pHVDkqTltKLnBOMldtSThXPyRsO2M2XTVkLz9wOHQ8c0VhSjJlcmwrfj4KZW5kc3RyZWFtCmVuZG9iagp4cmVmCjAgMjEKMDAwMDAwMDAwMCA2NTUzNSBmIAowMDAwMDAwMDA5IDAwMDAwIG4gCjAwMDAwMDAwNTggMDAwMDAgbiAKMDAwMDAwMDEwNCAwMDAwMCBuIAowMDAwMDAwMTYyIDAwMDAwIG4gCjAwMDAwMDAyMTQgMDAwMDAgbiAKMDAwMDAwMDMxMiAwMDAwMCBuIAowMDAwMDAwNDE1IDAwMDAwIG4gCjAwMDAwMDA1MjEgMDAwMDAgbiAKMDAwMDAwMDYzMSAwMDAwMCBuIAowMDAwMDAwNzI3IDAwMDAwIG4gCjAwMDAwMDA4MjkgMDAwMDAgbiAKMDAwMDAwMDkzNCAwMDAwMCBuIAowMDAwMDAxMDQzIDAwMDAwIG4gCjAwMDAwMDExNDQgMDAwMDAgbiAKMDAwMDAwMTI0NCAwMDAwMCBuIAowMDAwMDAxMzQ2IDAwMDAwIG4gCjAwMDAwMDE0NTIgMDAwMDAgbiAKMDAwMDAwMTYyMiAwMDAwMCBuIAowMDAwMDAxOTY2IDAwMDAwIG4gCjAwMDAwMDY4MjcgMDAwMDAgbiAKdHJhaWxlcgo8PAovSW5mbyAxNyAwIFIKL1NpemUgMjEKL1Jvb3QgMSAwIFIKPj4Kc3RhcnR4cmVmCjc0NjMKJSVFT0YK";
    }
}
