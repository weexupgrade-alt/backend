<?php

namespace App\Services\Internal\Logistics;

use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\WeightConverter;
use App\Helper;

/**
 * @property OutboundOrder $order
 * note： 当前只有 USPS_PM_FR_LB 渠道会走这个类， 但是该渠道已经 disabled 了
 * 若后续继续接入，需要继续看下重量能否传递公制，即： WeightConverter 相关调用能否去掉
 */
class Endicia extends Carrier
{
    public const API_ENDPOINT = 'https://labelserver.endicia.com/LabelService/EwsLabelService.asmx';
    public const REQUESTER_ID = 'lecb';
    public const ACCOUNT_ID = '1019230';
    public const PASS_PHRASE = 'haose1990ABC';

    public function getLabel()
    {
        $responseXml = $this->getLabelRequest();
        return $this->resolveResponse($responseXml);
    }

    public function resolveResponse($responseXml)
    {
        $response = $responseXml->children('http://schemas.xmlsoap.org/soap/envelope/')->Body->children()->GetPostageLabelResponse->LabelRequestResponse;
        $status = $response->Status->__toString();

        if ($status == 0) {
            $base64ImageContent = $this->getImageLabelBase64Code($response);
            $base64ImageUrl = $this->uploadBase64Image($base64ImageContent);
            return [
                'labelUrl' => $base64ImageUrl,
                'trackingNumber' => $response->TrackingNumber->__toString(),
                'totalCharge' => null,
            ];
        } else {
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $response->ErrorMessage
            ]), $status);
        }
    }

    /**
     * 异步请求
     * @return \GuzzleHttp\Promise\PromiseInterface
     */
    public function getLabelAsync()
    {
        $xml = $this->getLabelXml();

        $promise = $this->sendPostRequestAsync(
            static::apiEndpoint(),
            ['Content-Type' => 'text/xml; charset=utf-8'],
            $xml
        );

        return $promise->then(function ($content) {
            $response = simplexml_load_string($content, 'SimpleXMLElement', LIBXML_NOWARNING);

            return $this->resolveResponse($response);
        });
    }

    public function getChargeAsync()
    {
    }

    protected function getImageLabelBase64Code($response)
    {
        if ($this->isDHLGlobal()) {
            return $response->Base64LabelImage->__toString();
        }

        if ($this->isInternationalShipping()) {
            return $response->Label->Image->__toString();
        }

        return $response->Base64LabelImage->__toString();
    }

    public function getLabelRequest()
    {
        $xml = $this->getLabelXml();

        $result = $this->sendPostRequest(
            static::apiEndpoint(),
            ['Content-Type: text/xml; charset=utf-8'],
            $xml
        );

        return simplexml_load_string($result, 'SimpleXMLElement', LIBXML_NOWARNING);
    }

    public function getLabelInfoForMd5()
    {
    }

    public function getLabelXml()
    {
        $labelRequestXml = $this->getLabelRequestXml();
        $xml = view('api.endicia.getLabelRequest', compact('labelRequestXml'))->render();
        return str_replace(["\n"], ' ', $xml);
    }

    public function getLabelRequestXml()
    {
        $xml = new \SimpleXMLElement('<LabelRequest/>');

        $xml = $this->setRequestParams($xml);
        $this->setRequestWeight($xml);
        $this->setRequestFromAddress($xml);
        $this->setRequestToAddress($xml);

        $xmlString = sprintf($xml->asXML());
        return preg_replace('!^[^>]+>(\r\n|\n)!', '', $xmlString);
    }

    protected function getLabelType()
    {
        if ($this->isInternationalShipping()) {
            return 'International';
        } else {
            return 'Default';
        }
    }

    protected static function requesterId()
    {
        return env('ENDICIA_REQUESTER_ID') ?? static::REQUESTER_ID;
    }

    protected static function accountId()
    {
        return env('ENDICIA_ACCOUNT_ID') ?? static::ACCOUNT_ID;
    }

    protected static function passPhrase()
    {
        return env('ENDICIA_PASS_PHRASE') ?? static::PASS_PHRASE;
    }

    protected static function apiEndpoint()
    {
        return env('ENDICIA_API_ENDPOINT') ?? static::API_ENDPOINT;
    }

    protected function setRequestHeader(\SimpleXMLElement $xml)
    {
        $xml->addChild('RequesterID', static::requesterId());
        $xml->addChild('AccountID', static::accountId());
        return $xml;
    }

    protected function setRequestParams($xml)
    {
        $xml->addAttribute('LabelType', $this->getLabelType());
        $xml->addAttribute('LabelSize', '4x6');
        $xml->addAttribute('ImageFormat', 'JPEG');

        if (env('ENDICIA_TEST')) {
            $xml->addAttribute('TEST', 'YES');
        }

        if ($this->isDHLGlobal()) {
            $xml->addAttribute('LabelSubtype', 'Integrated');
        }

        $xml = $this->setRequestHeader($xml);

        $xml->addChild('PassPhrase', static::passPhrase());
        $xml->addChild('ValidateAddress', 'TRUE');
        $xml->addChild('PartnerCustomerID', $this->order->user_id);
        $xml->addChild('PartnerTransactionID', $this->order->id);

        $xml->addChild('DateAdvance', 2);

        if ($this->isInternationalShipping()) {
            $xml->addChild('Value', $this->order->itemsValue());
            $xml->addChild('Description', $this->order->itemsToDescription());

            if ($this->isDHLGlobal()) {
                $xml = $this->addCustomInfo($xml);
            }
        }

        foreach ($this->params as $key => $value) {
            if (!is_array($value)) {
                $xml->addChild($key, $value);
            }
        }

        if ($this->isDHL()) {
            $this->addDHLFields($xml);
        }

        return $xml;
    }

    protected function isDHL()
    {
        return $this->order->getShippingChannel()->isDHL();
    }

    protected function isDHLGlobal()
    {
        return $this->isDHL() && $this->isInternationalShipping();
    }

    protected function addCustomInfo(\SimpleXMLElement $xml)
    {
        $xmlString = $xml->asXML();
        $doc = new \DOMDocument();
        $doc->loadXML($xmlString);

        $customsInfoElement = view('api.endicia.customInfo', ['items' => $this->order->items])->render();
        $customsInfoNode = new \DOMDocument();
        $customsInfoNode->loadXML($customsInfoElement);

        $mailPieceNode = new \DOMDocument();
        $mailPieceNode->loadXML(
            view('api.endicia.mailpiece', ['order' => $this->order])->render()
        );

        $doc->documentElement->appendChild(
            $doc->importNode($customsInfoNode->documentElement, true)
        );

        $doc->documentElement->appendChild(
            $doc->importNode($mailPieceNode->documentElement, true)
        );

        return simplexml_import_dom($doc);
    }

    protected function addDHLFields($xml)
    {
        $xml->addChild('PrintConsolidatorLabel', 'TRUE');
        $xml->addChild('IncludePostage', 'FALSE');
    }

    protected function setRequestWeight($xml)
    {
        $orderWeight = $this->order->weight;
        $weightOz = $this->getWeightConverter($orderWeight, 'g')->getWeightInUnit('oz');
        if ($weightOz < 1) {
            $weightOz = 1;
        }

        $xml->addChild('WeightOz', $weightOz);
    }

    protected function setRequestFromAddress($xml)
    {
        $fromAddress = $this->order->shipFromAddress();

        $xml->addChild('FromPostalCode', $fromAddress->postal_code);
        $xml->addChild('FromCompany', $fromAddress->contact_name);
        $xml->addChild('FromCity', $fromAddress->city);
        $xml->addChild('FromState', $fromAddress->state);
        $xml->addChild('FromCountry', $fromAddress->country);
        $xml->addChild('FromPhone', $fromAddress->phone);
        $xml->addChild('ReturnAddress1', $fromAddress->street1);

        try {
            if ($fromAddress->street2) {
                $xml->addChild('ReturnAddress2', htmlspecialchars($fromAddress->street2));
            }
        } catch (\Exception $exception) {
        }
    }

    protected function setRequestToAddress($xml)
    {
        $shipTo = $this->order->shipToAddress();
        $xml->addChild('ToName', $shipTo->contact_name);
        $xml->addChild('ToAddress1', htmlspecialchars($shipTo->street1));

        try {
            if ($shipTo->street2) {
                $xml->addChild('ToAddress2', htmlspecialchars($shipTo->street2));
            }
        } catch (\Exception $exception) {
        }


        $xml->addChild('ToCity', $shipTo->city);
        $xml->addChild('ToState', $shipTo->state);
        $xml->addChild('ToPostalCode', $shipTo->postal_code);
        if ($this->isInternationalShipping()) {
            $xml->addChild('ToCountryCode', $shipTo->country);
            $xml->addChild('ToCountry', config('countries_en')[$shipTo->country]);
            $xml->addChild('ToAddress3', htmlspecialchars($shipTo->street3));
        }
    }

    public function voidShipping()
    {
        $trackingNo = $this->order->tracking_no;
        $request = $this->buildRefundRequest($trackingNo);
        $response = $this->sendRefundRequest($request);
        return $response;
    }

    protected function buildRefundRequest($picNumber)
    {
        $xml = new \SimpleXMLElement('<RefundRequest />');
        $xml = $this->setRequestHeader($xml);
        $xml = $this->setRefundRequestXml($xml, $picNumber);
        $xml->addChild('RequestID', time() . 'r' . rand(1111, 9999));

        $xmlString = sprintf($xml->asXML());
        $xmlString = preg_replace('!^[^>]+>(\r\n|\n)!', '', $xmlString);

        $xml = view('api.endicia.refundRequest', ['refundRequestXml' => $xmlString])->render();
        return str_replace(["\n"], ' ', $xml);
    }

    protected function setRefundRequestXml(\SimpleXMLElement $xml, $picNumber)
    {
        $certifiedIntermediary = $xml->addChild('CertifiedIntermediary');
        $certifiedIntermediary->addChild('AccountID', static::accountId());
        $certifiedIntermediary->addChild('PassPhrase', static::passPhrase());

        $picNumbers = $xml->addChild('PicNumbers');
        $picNumbers->addChild('PicNumber', $picNumber);

        return $xml;
    }

    protected function sendRefundRequest($xml)
    {
        $result = $this->sendPostRequest(
            static::apiEndpoint(),
            ['Content-Type: text/xml; charset=utf-8'],
            $xml
        );

        return simplexml_load_string($result, 'SimpleXMLElement', LIBXML_NOWARNING);
    }

    public function setBillThirdPartyInApi($key = null)
    {
    }
}
