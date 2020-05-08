<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/2/17
 * Time: 下午8:12
 */

class PutTransportContent
{
    protected $serviceUrl;
    protected $user;
    protected $account;
    
    public function __construct($userId)
    {
        $this->user       = \App\User::find($userId);
        $this->account = \App\MwsAccount::where('user_id', $userId)->where('status', 1)->first();
        $this->serviceUrl = "https://mws.amazonservices.com/FulfillmentInboundShipment/2010-10-01";
    }
    
    public function putTransportContent(
        $shipmentId,
        $isPartnered,
        $shipmentType,
        $carrierName,
        $trackingId,
        $delivery
    ) {
        require_once(base_path('app/Services/Mws/.config.inc.php'));
        
        $config = array('ServiceURL' => $this->serviceUrl,
                        'ProxyHost' => null,
                        'ProxyPort' => -1,
                        'ProxyUsername' => null,
                        'ProxyPassword' => null,
                        'MaxErrorRetry' => 3,);
        
        require_once(dirname(__FILE__) . '/Client.php');
        
        $service =
            new FBAInboundServiceMWS_Client($this->account->aws_access_key_id, $this->account->aws_secret_access_key, APPLICATION_NAME, APPLICATION_VERSION, $config);
        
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
         * sample for Put Transport Content Action
         ***********************************************************************/
        // @TODO: set request. Action can be passed as FBAInboundServiceMWS_Model_PutTransportContent
        require_once(dirname(__FILE__) . '/Model/PutTransportContentRequest.php');
        
        $request = new FBAInboundServiceMWS_Model_PutTransportContentRequest();
        $request->setSellerId($this->account->merchant_id);
        // object or array of parameters
        
        $request->setShipmentId($shipmentId);
        $request->setIsPartnered($isPartnered);
        $request->setShipmentType($shipmentType);
        $transportDetailInput = null;
        if ($isPartnered) {
            if ($shipmentType == 'SP') {
                require_once(dirname(__FILE__) . '/Model/Dimensions.php');
                require_once(dirname(__FILE__) . '/Model/Weight.php');
                require_once(dirname(__FILE__) . '/Model/PartneredSmallParcelPackageInput.php');
                $data = [];
                
                foreach ($delivery->items()->get() as $item) {
                    $dimensions = new   FBAInboundServiceMWS_Model_Dimensions();
                    $dimensions->setUnit('centimeters');
                    $dimensions->setWidth((float)$item->getWidthAttribute());
                    $dimensions->setLength((float)$item->getLengthAttribute());
                    $dimensions->setHeight((float)$item->getHeightAttribute());
                    
                    $weight = new FBAInboundServiceMWS_Model_Weight();
                    $weight->setUnit('kilograms');
                    $weight->setValue((float)$item->getWeightAttribute() / 1000);
                    
                    $partneredSmallParcelPackageInput =
                        new FBAInboundServiceMWS_Model_PartneredSmallParcelPackageInput();
                    $partneredSmallParcelPackageInput->setDimensions($dimensions);
                    $partneredSmallParcelPackageInput->setWeight($weight);
                    
                    $data[] = $partneredSmallParcelPackageInput;
                }
                
                
                require_once(dirname(__FILE__) . '/Model/PartneredSmallParcelPackageInputList.php');
                $packList = new FBAInboundServiceMWS_Model_PartneredSmallParcelPackageInputList();
                $packList->setmember($data);
                require_once(dirname(__FILE__) . '/Model/PartneredSmallParcelDataInput.php');
                $partneredSmallParcelDataInput = new FBAInboundServiceMWS_Model_PartneredSmallParcelDataInput();
                $partneredSmallParcelDataInput->setPackageList($packList);
                
                require_once(dirname(__FILE__) . '/Model/TransportDetailInput.php');
                $transportDetailInput = new FBAInboundServiceMWS_Model_TransportDetailInput();
                
                $transportDetailInput->setPartneredSmallParcelData($partneredSmallParcelDataInput);
            } else {
                require_once(dirname(__FILE__) . '/Model/Contact.php');
                $contact = new FBAInboundServiceMWS_Model_Contact();
                $contact->setEmail($this->user->email);
                $contact->setFax($this->user->phone);
                $contact->setName($this->user->name);
                $contact->setPhone($this->user->phone);
    
                $order = $delivery->order()->first();
    
                require_once(dirname(__FILE__) . '/Model/PartneredLtlDataInput.php');
                $partneredLtlData = new FBAInboundServiceMWS_Model_PartneredLtlDataInput();
                $partneredLtlData->setContact($contact);
                $partneredLtlData->setBoxCount(1);
                $partneredLtlData->setFreightReadyDate(date('Y-m-d H:i', strtotime($order->updated_at, '+2 days')));
                require_once(dirname(__FILE__) . '/Model/Pallet.php');
                require_once(dirname(__FILE__) . '/Model/Dimensions.php');
                require_once(dirname(__FILE__) . '/Model/Weight.php');
                
                $data = [];
                
                $meta = $order->meta;
                
                for ($i=0; $i < $meta['tray_count']; $i++) {
                    $dimensions = new FBAInboundServiceMWS_Model_Dimensions();
                    $dimensions->setUnit('inches');
                    $dimensions->setHeight($meta['pallet_height']);
                    $dimensions->setLength(47.24);
                    $dimensions->setWidth(39.37);
                    
//                    $weight = new FBAInboundServiceMWS_Model_Weight();
//                    $weight->setUnit('pounds');
//                    $weight->setValue(1);
    
                    $parllet = new FBAInboundServiceMWS_Model_Pallet();
                    $parllet->setDimensions($dimensions);
                    //$parllet->setWeight($weight);
                    $parllet->setIsStacked($meta['is_stacked']);
                    $data[] = $parllet;
                }
                
                require_once(dirname(__FILE__) . '/Model/PalletList.php');
                $palletList = new FBAInboundServiceMWS_Model_PalletList();
                $palletList->setmember($data);
               
                $partneredLtlData->setPalletList($palletList);
                //                $weight = new FBAInboundServiceMWS_Model_Weight();
                //                $weight->setUnit('pounds');
                //                $weight->setValue(1);
                //                $partneredLtlData->setTotalWeight($weight);
                //
                //                require_once(dirname(__FILE__) . '/Model/Amount.php');
                //                $amount = new FBAInboundServiceMWS_Model_Amount();
                //                $amount->setCurrencyCode('USD');
                //                $amount->setValue(100);
                //                $partneredLtlData->setSellerDeclaredValue($amount);
                require_once(dirname(__FILE__) . '/Model/TransportDetailInput.php');
                $transportDetailInput = new FBAInboundServiceMWS_Model_TransportDetailInput();
                $transportDetailInput->setPartneredLtlData($partneredLtlData);
            }
        } else {
            if ($shipmentType == 'SP') {
                $transportDetailInput = $this->createNonPartneredSmallParcelData($carrierName, $trackingId);
            } else {
                $transportDetailInput = $this->createNonPartneredLtlDataInput($carrierName, $trackingId);
            }
        }
        
        
        $request->setTransportDetails($transportDetailInput);
        
        
        return $this->invokePutTransportContent($service, $request);
    }
    
    private function invokePutTransportContent(FBAInboundServiceMWS_Interface $service, $request)
    {
        try {
            $response = $service->PutTransportContent($request);
            
            
            $dom = new DOMDocument();
            $dom->loadXML($response->toXML());
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput       = true;
            $res                     = $dom->saveXML();
            $xml                     = simplexml_load_string($res);
            $xmljson                 = json_encode($xml);
            $xml                     = json_decode($xmljson, true);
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
    
    private function createNonPartneredSmallParcelData($carrierName, $trackingId)
    {
        require_once(dirname(__FILE__) . '/Model/TransportDetailInput.php');
        
        $transportDetailInput = new FBAInboundServiceMWS_Model_TransportDetailInput;
        require_once(dirname(__FILE__) . '/Model/NonPartneredSmallParcelDataInput.php');
        
        $NonPartneredSmallParcelDataInput = new FBAInboundServiceMWS_Model_NonPartneredSmallParcelDataInput();
        $NonPartneredSmallParcelDataInput->setCarrierName($carrierName);
        
        require_once(dirname(__FILE__) . '/Model/NonPartneredSmallParcelPackageInput.php');
        $arr = [];
        if (is_array($trackingId)) {
            foreach ($trackingId as $tracking) {
                $input = new FBAInboundServiceMWS_Model_NonPartneredSmallParcelPackageInput();
                $input->setTrackingId($tracking);
                $arr[] = $input;
            }
        } else {
            $input = new FBAInboundServiceMWS_Model_NonPartneredSmallParcelPackageInput();
            $input->setTrackingId($trackingId);
            $arr[] = $input;
        }
        
        require_once(dirname(__FILE__) . '/Model/NonPartneredSmallParcelPackageInputList.php');
        $packList = new FBAInboundServiceMWS_Model_NonPartneredSmallParcelPackageInputList();
        $packList->setmember($arr);
        
        
        $NonPartneredSmallParcelDataInput->setPackageList($packList);
        
        return $transportDetailInput->setNonPartneredSmallParcelData($NonPartneredSmallParcelDataInput);
    }
    
    private function createNonPartneredLtlDataInput($carrierName, $trackingId)
    {
        require_once(dirname(__FILE__) . '/Model/TransportDetailInput.php');
        
        $transportDetailInput = new FBAInboundServiceMWS_Model_TransportDetailInput;
        
        
        require_once(dirname(__FILE__) . '/Model/NonPartneredLtlDataInput.php');
        
        $NonPartneredLtlDataInput = new FBAInboundServiceMWS_Model_NonPartneredLtlDataInput();
        $NonPartneredLtlDataInput->setCarrierName($carrierName);
        foreach ($trackingId as $tracking) {
            $NonPartneredLtlDataInput->setProNumber($tracking);
        }
        
        return $transportDetailInput->setNonPartneredLtlData($NonPartneredLtlDataInput);
    }
}
