<?php

namespace Tests\Feature\Http\Controllers\Home;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/MessagesController.php
 */
class MessagesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @return void
     */
    public function testReadAllBatch()
    {
        $this->hostUserLoginBefore();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/messages/read-all-batch
             * method = POST
             * body = [[]]
             */
            $response = $this->json('POST', 'home/messages/read-all-batch', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $this->hostUserLoginBefore();
        $this->mockMessageServer();
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680308394394',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1681895631217',
                    'perPage' => '50',
                    'page' => '1',
                    'queryDateRange' => '2023-03-21 - 2023-03-31',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/messages
             * method = GET
             * body = [{"g":"1680308394394","perPage":"50","page":"1"},{"g":"1681895631217","perPage":"50","page":"1","queryDateRange":"2023-03-21 - 2023-03-31"}]
             */
            $response = $this->json('GET', 'home/messages', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $this->mockMessageServer();
        $this->hostUserLoginBefore();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/messages/1482496
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/messages/1482496', $body);
            $response->assertStatus(200);
        }
    }
}
