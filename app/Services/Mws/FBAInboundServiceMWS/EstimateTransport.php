<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/3/5
 * Time: 下午8:06
 */

class EstimateTransport
{
    protected $serviceUrl;
    
    public function __construct()
    {
        $this->serviceUrl = "https://mws.amazonservices.com/FulfillmentInboundShipment/2010-10-01";
    }
    
    public function estimateTransport($shipmentId)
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
    
        require_once(dirname(__FILE__) . '/Model/EstimateTransportInputRequest.php');
    
        $request = new FBAInboundServiceMWS_Model_EstimateTransportInputRequest();
        $request->setSellerId(MERCHANT_ID);
        $request->setShipmentId($shipmentId);
    
        // object or array of parameters
        $this->invokeEstimateTransportRequest($service, $request);
    }
    
    public function invokeEstimateTransportRequest(FBAInboundServiceMWS_Interface $service, $request)
    {
        try {
            $response = $service->EstimateTransportRequest($request);
         
            $dom = new DOMDocument();
            $dom->loadXML($response->toXML());
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = true;
            $res =  $dom->saveXML();
            $xml =simplexml_load_string($res);
            $xmljson= json_encode($xml);
            $xml=json_decode($xmljson, true);
            print_r($xml);
        } catch (FBAInboundServiceMWS_Exception $ex) {
            echo("Caught Exception: " . $ex->getMessage() . "\n");
            echo("Response Status Code: " . $ex->getStatusCode() . "\n");
            echo("Error Code: " . $ex->getErrorCode() . "\n");
            echo("Error Type: " . $ex->getErrorType() . "\n");
            echo("Request ID: " . $ex->getRequestId() . "\n");
            echo("XML: " . $ex->getXML() . "\n");
            echo("ResponseHeaderMetadata: " . $ex->getResponseHeaderMetadata() . "\n");
        }
    }
}
