<?php

namespace Tests\Unit\Helpers;

use App\Helper;
use Tests\TestCase;

class FormatTrackingTest extends TestCase
{
    public function testFormatTrackingSuccess()
    {
        $trackings = $this->trackingNumberProvider();

        foreach ($trackings as $tracking) {
            $this->assertEquals($tracking[1], Helper::formatTracking($tracking[0]));
        }
    }

    public function trackingNumberProvider()
    {
        return [
            // DHL cases
            [
                'pagm123456',
                [
                    'query1' => 'pagm123456',
                    'query2' => 'PAGM123456',
                    'result' => true
                ]
            ],
            [
                '  PAGM789012  ',
                [
                    'query1' => '  PAGM789012  ',
                    'query2' => 'PAGM789012',
                    'result' => true
                ]
            ],

            // UPS cases
            [
                '1Z1234567890123456',
                [
                    'query1' => '1Z1234567890123456',
                    'query2' => '1Z1234567890123456',
                    'result' => true
                ]
            ],
            [
                '1z9876543210987654',
                [
                    'query1' => '1z9876543210987654',
                    'query2' => '1Z9876543210987654',
                    'result' => true
                ]
            ],

            // USPS 30-digit cases
            [
                '420123456789012345678901234567',
                [
                    'query1' => '420123456789012345678901234567',
                    'query2' => '6789012345678901234567',
                    'result' => true
                ]
            ],

            // USPS 34-digit cases
            [
                '4201234567890123456789012345678901',
                [
                    'query1' => '4201234567890123456789012345678901',
                    'query2' => '67890123456789012345678901',
                    'result' => true,
                    'query3' => '0123456789012345678901'
                ]
            ],

            // FedEx 34-digit cases
            [
                '1234567890123456789012345678901234',
                [
                    'query1' => '1234567890123456789012345678901234',
                    'query2' => '345678901234',
                    'result' => true,
                    'query3' => '234567890123'
                ]
            ],

            // FedEx 22-digit cases
            [
                '1234567890123456789012',
                [
                    'query1' => '1234567890123456789012',
                    'query2' => '890123456789012',
                    'result' => true
                ]
            ],

            // FedEx 12-digit cases
            [
                '123456789012',
                [
                    'query1' => '123456789012',
                    'query2' => '123456789012',
                    'result' => true
                ]
            ],

            // Invalid cases
            [
                'INVALID123',
                [
                    'query1' => 'INVALID123',
                    'query2' => 'INVALID123',
                    'result' => false
                ]
            ],
            [
                '   abc123  ',
                [
                    'query1' => '   abc123  ',
                    'query2' => 'ABC123',
                    'result' => false
                ]
            ],
            [
                '420123', // Too short for USPS
                [
                    'query1' => '420123',
                    'query2' => '420123',
                    'result' => false
                ]
            ],
            [
                '1Z123', // Too short for UPS
                [
                    'query1' => '1Z123',
                    'query2' => '1Z123',
                    'result' => false
                ]
            ],
        ];
    }

    public function testFormatTrackingWithEmptyString()
    {
        $this->assertEquals(['query1' => '', 'query2' => '', 'result' => false], Helper::formatTracking(''));
    }

    public function testFormatTrackingWithWhitespace()
    {
        $this->assertEquals(['query1' => '   ', 'query2' => '', 'result' => false], Helper::formatTracking('   '));
    }
}
