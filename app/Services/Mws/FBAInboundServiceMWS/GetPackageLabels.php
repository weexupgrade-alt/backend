<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/2/20
 * Time: 上午10:32
 */

class GetPackageLabels
{
    protected $serviceUrl;
    public function __construct()
    {
        $this->serviceUrl = "https://mws.amazonservices.com/FulfillmentInboundShipment/2010-10-01";
    }

    public function getPackageLabels($shipmentId, $number)
    {
        require_once(base_path('app/Services/Mws/.config.inc.php'));

        $config = array(
            'ServiceURL' => $this->serviceUrl,
            'ProxyHost' => null,
            'ProxyPort' => -1,
            'ProxyUsername' => null,
            'ProxyPassword' => null,
            'MaxErrorRetry' => 3,
        );

        require_once(dirname(__FILE__) . '/Client.php');

        $service = new FBAInboundServiceMWS_Client(
            AWS_ACCESS_KEY_ID,
            AWS_SECRET_ACCESS_KEY,
            APPLICATION_NAME,
            APPLICATION_VERSION,
            $config
        );

        /************************************************************************
         * Uncomment to try out Mock Service that simulates FBAInboundServiceMWS
         * responses without calling FBAInboundServiceMWS service.
         *
         * Responses are loaded from local XML files. You can tweak XML files to
         * experiment with various outputs during development
         *
         * XML files available under FBAInboundServiceMWS/Mock tree
         *
         ***********************************************************************/
        // $service = new FBAInboundServiceMWS_Mock();

        /************************************************************************
         * Setup request parameters and uncomment invoke to try out
         * sample for Get Package Labels Action
         ***********************************************************************/
        // @TODO: set request. Action can be passed as FBAInboundServiceMWS_Model_GetPackageLabels
        require_once(dirname(__FILE__) . '/Model/GetPackageLabelsRequest.php');

        $request = new FBAInboundServiceMWS_Model_GetPackageLabelsRequest();
        $request->setSellerId(MERCHANT_ID);
        $request->setShipmentId($shipmentId);
        $request->setPageType('PackageLabel_Plain_Paper');
        $request->setNumberOfPackages($number);
        // object or array of parameters
        $this->invokeGetPackageLabels($service, $request, $shipmentId);
    }

    private function invokeGetPackageLabels(FBAInboundServiceMWS_Interface $service, $request, $shipmentId)
    {
        try {
            $response = $service->GetPackageLabels($request);

            $dom = new DOMDocument();
            $dom->loadXML($response->toXML());
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = true;
            $res                     = $dom->saveXML();
            $xml                     = simplexml_load_string($res);
            $xmljson                 = json_encode($xml);
            $xml                     = json_decode($xmljson, true);

            $pdf = $xml['GetPackageLabelsResult']['TransportDocument']['PdfDocument'];
            $pdf = base64_decode($pdf);

            $new_file = storage_path('/labels/');
            if (!file_exists($new_file)) {
                //检查是否有该文件夹，如果没有就创建，并给予最高权限
                mkdir($new_file, 0700);
            }
            $new_file = $new_file . \Auth::user()->id . "_" . $shipmentId . ".zip";

            if (file_put_contents($new_file, $pdf)) {
                //TODO
            }
        } catch (FBAInboundServiceMWS_Exception $ex) {
            //            echo("Caught Exception: " . $ex->getMessage() . "\n");
            //            echo("Response Status Code: " . $ex->getStatusCode() . "\n");
            //            echo("Error Code: " . $ex->getErrorCode() . "\n");
            //            echo("Error Type: " . $ex->getErrorType() . "\n");
            //            echo("Request ID: " . $ex->getRequestId() . "\n");
            //            echo("XML: " . $ex->getXML() . "\n");
            //            echo("ResponseHeaderMetadata: " . $ex->getResponseHeaderMetadata() . "\n");
        }
    }
}
