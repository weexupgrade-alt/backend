<?php

namespace Tests\old\Unit\Helpers;

use App\Helper;
use Tests\old\TestCase;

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
            [
                '9876543210012345',
                [
                    'originalTrackingNo' => '9876543210012345',
                    'formatedTrackingNo' => '9876543210012345',
                    'result' => true
                ]
            ],
            [
                'UUS55K2350256004755',
                [
                    'originalTrackingNo' => 'UUS55K2350256004755',
                    'formatedTrackingNo' => 'UUS55K2350256004755',
                    'result' => true
                ]
            ],
            [
                'O8430225062000001',
                [
                    'originalTrackingNo' => 'O8430225062000001',
                    'formatedTrackingNo' => 'O8430225062000001',
                    'result' => true,
                ]
            ],

            // 退件单 R810002505200002
            [
                'R810002505200002',
                [
                    'originalTrackingNo' => 'R810002505200002',
                    'formatedTrackingNo' => 'R810002505200002',
                    'result' => true,
                ]
            ],
            // ITL
            [
                'CA25042402',
                [
                    'originalTrackingNo' => 'CA25042402',
                    'formatedTrackingNo' => 'CA25042402',
                    'result' => true,
                ]
            ],
            [
                'AZN2290482',
                [
                    'originalTrackingNo' => 'AZN2290482',
                    'formatedTrackingNo' => 'AZN2290482',
                    'result' => true,
                ]
            ],
            [
                'CS575185317',
                [
                    'originalTrackingNo' => 'CS575185317',
                    'formatedTrackingNo' => 'CS575185317',
                    'result' => true,
                ]
            ],
            [
                'PU918241111358',
                [
                    'originalTrackingNo' => 'PU918241111358',
                    'formatedTrackingNo' => 'PU918241111358',
                    'result' => true,
                ]
            ],
            [
                '00001953210080033458',
                [
                    'originalTrackingNo' => '00001953210080033458',
                    'formatedTrackingNo' => '00001953210080033458',
                    'result' => true,
                ]
            ],
            [
                '11132289141768229',
                [
                    'originalTrackingNo' => '11132289141768229',
                    'formatedTrackingNo' => '11132289141768229',
                    'result' => true,
                ]
            ],
            [
                '139237V255655759',
                [
                    'originalTrackingNo' => '139237V255655759',
                    'formatedTrackingNo' => '139237V255655759',
                    'result' => true,
                ]
            ],
            [
                '208325V245161299',
                [
                    'originalTrackingNo' => '208325V245161299',
                    'formatedTrackingNo' => '208325V245161299',
                    'result' => true,
                ]
            ],
            [
                '266188918',
                [
                    'originalTrackingNo' => '266188918',
                    'formatedTrackingNo' => '266188918',
                    'result' => true,
                ]
            ],
            [
                '2958683414',
                [
                    'originalTrackingNo' => '2958683414',
                    'formatedTrackingNo' => '2958683414',
                    'result' => true,
                ]
            ],
            [
                '310765569',
                [
                    'originalTrackingNo' => '310765569',
                    'formatedTrackingNo' => '310765569',
                    'result' => true,
                ]
            ],
            [
                '34258592',
                [
                    'originalTrackingNo' => '34258592',
                    'formatedTrackingNo' => '34258592',
                    'result' => true,
                ]
            ],
            [
                '36558152',
                [
                    'originalTrackingNo' => '36558152',
                    'formatedTrackingNo' => '36558152',
                    'result' => true,
                ]
            ],
            [
                '379080671',
                [
                    'originalTrackingNo' => '379080671',
                    'formatedTrackingNo' => '379080671',
                    'result' => true,
                ]
            ],
            [
                '52588045',
                [
                    'originalTrackingNo' => '52588045',
                    'formatedTrackingNo' => '52588045',
                    'result' => true,
                ]
            ],
            [
                '57563075',
                [
                    'originalTrackingNo' => '57563075',
                    'formatedTrackingNo' => '57563075',
                    'result' => true,
                ]
            ],
            [
                '83566410',
                [
                    'originalTrackingNo' => '83566410',
                    'formatedTrackingNo' => '83566410',
                    'result' => true,
                ]
            ],

            // 其他
            [
                'NC24112201',
                [
                    'originalTrackingNo' => 'NC24112201',
                    'formatedTrackingNo' => 'NC24112201',
                    'result' => true,
                ]
            ],
            [
                'TX25041401',
                [
                    'originalTrackingNo' => 'TX25041401',
                    'formatedTrackingNo' => 'TX25041401',
                    'result' => true,
                ]
            ],
            [
                'MX25041401',
                [
                    'originalTrackingNo' => 'MX25041401',
                    'formatedTrackingNo' => 'MX25041401',
                    'result' => true,
                ]
            ],

            // 其他
            [
                'OV90714188',
                [
                    'originalTrackingNo' => 'OV90714188',
                    'formatedTrackingNo' => 'OV90714188',
                    'result' => true,
                ]
            ],
            [
                'GF6039042256308',
                [
                    'originalTrackingNo' => 'GF6039042256308',
                    'formatedTrackingNo' => 'GF6039042256308',
                    'result' => true,
                ]
            ],
            [
                'YWIND010008579577',
                [
                    'originalTrackingNo' => 'YWIND010008579577',
                    'formatedTrackingNo' => 'YWIND010008579577',
                    'result' => true,
                ]
            ],
            [
                'CB167749805US',
                [
                    'originalTrackingNo' => 'CB167749805US',
                    'formatedTrackingNo' => 'CB167749805US',
                    'result' => true,
                ]
            ],
            [
                'LM326698123US',
                [
                    'originalTrackingNo' => 'LM326698123US',
                    'formatedTrackingNo' => 'LM326698123US',
                    'result' => true,
                ]
            ],
            [
                'CRXL25486298',
                [
                    'originalTrackingNo' => 'CRXL25486298',
                    'formatedTrackingNo' => 'CRXL25486298',
                    'result' => true,
                ]
            ],
            [
                'JY25CA00U002114711',
                [
                    'originalTrackingNo' => 'JY25CA00U002114711',
                    'formatedTrackingNo' => 'JY25CA00U002114711',
                    'result' => true,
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
                    'result' => true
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
            [
                'KRO005329941',
                [
                    'originalTrackingNo' => 'KRO005329941',
                    'formatedTrackingNo' => 'KRO005329941',
                    'result' => true
                ]
            ],
            [
                'FZX003837796',
                [
                    'originalTrackingNo' => 'FZX003837796',
                    'formatedTrackingNo' => 'FZX003837796',
                    'result' => true
                ]
            ],
            [
                'D10016364651010',
                [
                    'originalTrackingNo' => 'D10016364651010',
                    'formatedTrackingNo' => 'D10016364651010',
                    'result' => true
                ]
            ],

            // CANADA POST 2VRM203400864976346684700000, 2GJC825400864988692181000000, 2JJV010400864993525281000000 2PPJ020400864924467584300000
            // 28 位 扫中间的部分,第7位开始截取保留 16
            [
                '2VRM203400864976346684700000',
                [
                    'originalTrackingNo' => '2VRM203400864976346684700000',
                    'formatedTrackingNo' => '4008649763466847',
                    'result' => true
                ]
            ],
            [
                '2GJC825400864988692181000000',
                [
                    'originalTrackingNo' => '2GJC825400864988692181000000',
                    'formatedTrackingNo' => '4008649886921810',
                    'result' => true
                ]
            ],
            [
                '2JJV010400864993525281000000',
                [
                    'originalTrackingNo' => '2JJV010400864993525281000000',
                    'formatedTrackingNo' => '4008649935252810',
                    'result' => true
                ]
            ],
            [
                '2PPJ020400864924467584300000',
                [
                    'originalTrackingNo' => '2PPJ020400864924467584300000',
                    'formatedTrackingNo' => '4008649244675843',
                    'result' => true
                ]
            ],

            // CANADA POST 4008649763466847
            [
                '4008649763466847',
                [
                    'originalTrackingNo' => '4008649763466847',
                    'formatedTrackingNo' => '4008649763466847',
                    'result' => true
                ]
            ],

            // SPX
            [
                'SPXMKE113700242919',
                [
                    'originalTrackingNo' => 'SPXMKE113700242919',
                    'formatedTrackingNo' => 'SPXMKE113700242919',
                    'result'             => true
                ]
            ]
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
