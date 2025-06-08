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
                    'originalTrackingNo' => 'pagm123456',
                    'formatedTrackingNo' => 'PAGM123456',
                    'result' => true
                ]
            ],
            [
                '  PAGM789012  ',
                [
                    'originalTrackingNo' => '  PAGM789012  ',
                    'formatedTrackingNo' => 'PAGM789012',
                    'result' => true
                ]
            ],

            // UPS cases
            [
                '1Z1234567890123456',
                [
                    'originalTrackingNo' => '1Z1234567890123456',
                    'formatedTrackingNo' => '1Z1234567890123456',
                    'result' => true
                ]
            ],
            [
                '1z9876543210987654',
                [
                    'originalTrackingNo' => '1z9876543210987654',
                    'formatedTrackingNo' => '1Z9876543210987654',
                    'result' => true
                ]
            ],

            // USPS 30-digit cases
            [
                '420123456789012345678901234567',
                [
                    'originalTrackingNo' => '420123456789012345678901234567',
                    'formatedTrackingNo' => '6789012345678901234567',
                    'result' => true
                ]
            ],

            // USPS 34-digit cases
            [
                '4201234567890123456789012345678901',
                [
                    'originalTrackingNo' => '4201234567890123456789012345678901',
                    'formatedTrackingNo' => '67890123456789012345678901',
                    'result' => true,
                    'extra' => '0123456789012345678901'
                ]
            ],

            // FedEx 34-digit cases
            [
                '1234567890123456789012345678901234',
                [
                    'originalTrackingNo' => '1234567890123456789012345678901234',
                    'formatedTrackingNo' => '345678901234',
                    'result' => true,
                    'extra' => '234567890123'
                ]
            ],

            // FedEx 22-digit cases
            [
                '1234567890123456789012',
                [
                    'originalTrackingNo' => '1234567890123456789012',
                    'formatedTrackingNo' => '890123456789012',
                    'result' => true
                ]
            ],

            // FedEx 12-digit cases
            [
                '123456789012',
                [
                    'originalTrackingNo' => '123456789012',
                    'formatedTrackingNo' => '123456789012',
                    'result' => true
                ]
            ],

            // 卡车公司: 纯数字，长度不定，多为10位以内
            [
                '1234567890',
                [
                    'originalTrackingNo' => '1234567890',
                    'formatedTrackingNo' => '1234567890',
                   'result' => true
                ]
            ],

            // TBA开头且长度15位
            [
                'TBA123456789012',
                [
                    'originalTrackingNo' => 'TBA123456789012',
                    'formatedTrackingNo' => 'TBA123456789012',
                   'result' => true
                ]
            ],

            // TBC开头且长度15位
            [
                'TBC123456789012',
                [
                    'originalTrackingNo' => 'TBC123456789012',
                    'formatedTrackingNo' => 'TBC123456789012',
                  'result' => true
                ]
            ],

            // Invalid cases
            [
                'INVALID123',
                [
                    'originalTrackingNo' => 'INVALID123',
                    'formatedTrackingNo' => 'INVALID123',
                    'result' => false
                ]
            ],
            [
                '   abc123  ',
                [
                    'originalTrackingNo' => '   abc123  ',
                    'formatedTrackingNo' => 'ABC123',
                    'result' => false
                ]
            ],
            [
                '420123',
                [
                    'originalTrackingNo' => '420123',
                    'formatedTrackingNo' => '420123',
                    'result' => true
                ]
            ],
            [
                '1Z123',
                [
                    'originalTrackingNo' => '1Z123',
                    'formatedTrackingNo' => '1Z123',
                    'result' => false
                ]
            ],
        ];
    }

    public function testFormatTrackingWithEmptyString()
    {
        $this->assertEquals(['originalTrackingNo' => '', 'formatedTrackingNo' => '', 'result' => false], Helper::formatTracking(''));
    }

    public function testFormatTrackingWithWhitespace()
    {
        $this->assertEquals(['originalTrackingNo' => '   ', 'formatedTrackingNo' => '', 'result' => false], Helper::formatTracking('   '));
    }
}
