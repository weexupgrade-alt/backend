<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/2/13
 * Time: 下午3:32
 */

class ListInboundShipmentsByNextToken
{
    protected $serviceUrl;
    
    public function __construct()
    {
        $this->serviceUrl = "https://mws.amazonservices.com/FulfillmentInboundShipment/2010-10-01";
    }
    
    public function listInboundShipmentsByNextToken($nextToken)
    {
        require_once(base_path('app/Services/Mws/.config.inc.php'));
    
        $config = array('ServiceURL' => $this->serviceUrl,
                        'ProxyHost' => null,
                        'ProxyPort' => -1,
                        'ProxyUsername' => null,
                        'ProxyPassword' => null,
                        'MaxErrorRetry' => 3,);
        require_once(dirname(__FILE__) . '/Client.php');
        $service =
            new FBAInboundServiceMWS_Client(AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY, APPLICATION_NAME, APPLICATION_VERSION, $config);
        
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
         * sample for List Inbound Shipments By Next Token Action
         ***********************************************************************/
        // @TODO: set request. Action can be passed as FBAInboundServiceMWS_Model_ListInboundShipmentsByNextToken
        require_once(dirname(__FILE__) . '/Model/ListInboundShipmentsByNextTokenRequest.php');
    
        $request = new FBAInboundServiceMWS_Model_ListInboundShipmentsByNextTokenRequest();
        $request->setSellerId(MERCHANT_ID);
        // object or array of parameters
        $request->setNextToken($nextToken);
        return $this->invokeListInboundShipmentsByNextToken($service, $request);
    }
    
    /**
     * Get List Inbound Shipments By Next Token Action Sample
     * Gets competitive pricing and related information for a product identified by
     * the MarketplaceId and ASIN.
     *
     * @param FBAInboundServiceMWS_Interface $service instance of FBAInboundServiceMWS_Interface
     * @param mixed                          $request FBAInboundServiceMWS_Model_ListInboundShipmentsByNextToken or array of parameters
     */
    
    private function invokeListInboundShipmentsByNextToken(FBAInboundServiceMWS_Interface $service, $request)
    {
        try {
            $response = $service->ListInboundShipmentsByNextToken($request);
            
            $dom = new DOMDocument();
            $dom->loadXML($response->toXML());
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput       = true;
            $res = $dom->saveXML();
            $xml =simplexml_load_string($res);
            $xmljson= json_encode($xml);
            $xml=json_decode($xmljson, true);
           
            return $xml;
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
