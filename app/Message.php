<?php

namespace App;

use GuzzleHttp\Client;

class Message
{
    //非全局
    public const TO_USER_TYPE = 'user';
    //全局
    public const GLOBAL_TYPE = 'global';

    private $baseUrl;
    private $requestClient;

    public function __construct()
    {
        $this->baseUrl = getenv('MESSAGE_SERVER_URI');
        $this->requestClient = new Client(['base_uri' => $this->baseUrl]);
    }

    public static function getFilters()
    {
        return [
            AppModel::warehouseFilter(),
            [
                'type' => 'text',
                'label' => 'filter_userid',
                'name' => 'filter_userid',
            ],
            [
                'type' => 'text',
                'label' => 'SKU/条码',
                'name' => 'multiSkuOrBarCode',
                'validations' => [
                    'isAlphanumericDash' => true
                ]
            ],
            [
                'type' => 'text',
                'label' => 'filter_position',
                'name' => 'filter_position',
                'validations' => [
                    'isAlphanumericDash' => true
                ]
            ],
            [
                'type' => 'select',
                'label' => 'namespace',
                'name' => 'namespace',
                'options' => [
                    [
                        'label' => '退仓计划',
                        'value' => 'return_plan',
                    ],
                    [
                        'label' => '头程创建',
                        'value' => 'create_entry',
                    ],
                    [
                        'label' => '小包商品储位转移',
                        'value' => 'transfer_log',
                    ],
                    [
                        'label' => '换标上架',
                        'value' => 'bulk_to_common',
                    ],
                    [
                        'label' => 'Tracking销毁提醒',
                        'value' => 'tracking_expire',
                    ],
                    [
                        'label' => '其他',
                        'value' => 'main',
                    ],
                ],
            ],
            [
              'type' => 'select',
              'label' => 'status',
              'name' => 'status',
              'options' => 'enums.message.state',
            ],
            AppModel::filterDate(),
        ];
    }

    //获取消息列表
    public function getAllMessage(
        $namespace,
        $page = 1,
        $per_page = 20
    ) {
        $url = $this->buildRequestBaseUrl('/messages', [
            'page' => $page,
            'namespace' => $namespace,
            'per_page' => $per_page,
        ]);

        return $this->sendGetRequest($url);
    }

    //获取未读消息
    public function getUnreadMessage(
        $userId,
        $namespace,
        $page = 1,
        $per_page = 20
    ) {
        $url = $this->buildRequestBaseUrl('/users/{user_id}/unread_messages', [
            'user_id' => $userId,
            'namespace' => $namespace,
            'page' => $page,
            'per_page' => $per_page,
        ]);

        return $this->sendGetRequest($url);
    }

    //获取用户未读站内信数量
    public function getUnreadMessageCount($userId, $namespace = null, $maxCount = null, $ignoreTime = false)
    {
        $params = [
            'user_id' => $userId,
            'namespace' => $namespace,
        ];
        if (is_int($maxCount) && $maxCount > 0) {
            $params['maxCount'] = $maxCount;
        }
        if (true === $ignoreTime) {
            $params['ignoreTime'] = 1;
        }

        $url = $this->buildRequestBaseUrl(
            '/users/{user_id}/unread_messages_count',
            $params
        );

        try {
            $res = $this->sendGetRequest($url);
        } catch (\Exception $e) {
            \APP\Helper::writeLog('debug', 'Message response Error:' . $e->getMessage());
            $res = null;
        }
        return $res;
    }

    //获取用户已读站内信
    public function getUserMessage($userId, $namespace, $page = 1)
    {
        $url = $this->buildRequestBaseUrl('/users/{user_id}/read_messages', [
            'user_id' => $userId,
            'namespace' => $namespace,
            'page' => $page,
        ]);

        return $this->sendGetRequest($url);
    }

    //读消息
    public function readMessage($userId, $messageId)
    {
        $url = $this->buildRequestBaseUrl('/messages/read');

        return $this->sendPostRequest($url, [
            'user_id' => $userId,
            'message_id' => $messageId,
        ]);
    }

    //标记所有消息为已读
    public function readAllMessage($userId)
    {
        $url = $this->buildRequestBaseUrl('/messages/read_all');

        return $this->sendPostRequest($url, [
            'user_id' => $userId,
        ]);
    }

    /**
     * 标记所有消息为已读
     * @param int|string $userId
     * @return mixed
     * @since 2022-07-07 12:00:57
     */
    public function readAllMessageBatch($userId)
    {
        $url = $this->buildRequestBaseUrl('/messages/read_all_batch');

        return $this->sendPostRequest($url, [
            'user_id' => $userId,
        ]);
    }

    //获取Merge消息
    public function getMergedMessage(
        $userId,
        $warehouseId,
        $namespace,
        $page = 1,
        $per_page = 20
    ) {
        $url = $this->buildRequestBaseUrl('/users/{user_id}/merged_messages', [
            'user_id' => $userId,
            'namespace' => $namespace,
            'warehouse_id' => $warehouseId,
            'page' => $page,
            'per_page' => $per_page,
        ]);

        return $this->sendGetRequest($url);
    }

    //获取jsonFilterFields Merge消息
    public function getMergedMessageJsonFilter(
        $userId,
        $namespace,
        $page = 1,
        $per_page = 20,
        $json_filter_fields = [],
        $warehouseId = 0
    ) {
        $url = $this->buildRequestBaseUrl('/users/{user_id}/merged_messages', [
            'user_id' => $userId,
            'namespace' => $namespace,
            'page' => $page,
            'per_page' => $per_page,
            'json_filter_fields' => json_encode($json_filter_fields),
            'warehouse_id' => $warehouseId
        ]);

        return $this->sendGetRequest($url);
    }

    public function getMessageList(
        $userId,
        $warehouseId,
        $namespace,
        $page = 1,
        $per_page = 20,
        $filterParams = [],
    ) {
        $isLastUnReadByEnd = false;
        if (!isset($filterParams['isLastUnReadByEnd'])) {
            if (empty($filterParams) && !$warehouseId && !$namespace) {
                $isLastUnReadByEnd = true;
            }
        } else {
            $isLastUnReadByEnd = $filterParams['isLastUnReadByEnd'];
        }
        $url = $this->buildRequestBaseUrl('/users/{user_id}/messages', [
            'user_id' => $userId,
            'namespace' => $namespace,
            'warehouse_id' => $warehouseId,
            'multiSkuOrBarCode' => $filterParams['multiSkuOrBarCode'] ?? '',
            'isLastUnReadByEnd' => $isLastUnReadByEnd,
            'status' => $filterParams['status'] ?? '',
            'targetType' => $filterParams['targetType'] ?? '',
            'position' => $filterParams['position'] ?? '',
            'createDateRange' => $filterParams['createDateRange'] ?? '',
            'readDateRange' => $filterParams['readDateRange'] ?? '',
            'params_user_id' => $filterParams['params_user_id'] ?? '',
            'page' => $page,
            'per_page' => $per_page,
        ]);

        return $this->sendGetRequest($url);
    }

    //获取消息内容
    public function getMessage($messageId, $userId = null)
    {
        $url = $this->buildRequestBaseUrl('/messages/{message_id}', [
            'message_id' => $messageId,
            'user_id' => $userId,
        ]);

        return $this->sendGetRequest($url);
    }

    //删除消息
    public function deleteMessage($messageId)
    {
        $url = $this->buildRequestBaseUrl('/messages/{message_id}', [
            'message_id' => $messageId,
        ]);

        return $this->sendDeleteRequest($url);
    }

    //创建站内信
    public function createMessage($params)
    {
        $url = $this->buildRequestBaseUrl('/messages');

        return $this->sendPostRequest($url, $params);
    }

    //修改消息
    public function updateMessage($messageId, $params)
    {
        $url = $this->buildRequestBaseUrl('/messages/{message_id}', [
            'message_id' => $messageId,
        ]);

        return $this->sendPatchRequest($url, $params);
    }

    //获取已读消息记录
    public function getReadMessageLogs($params)
    {
        $url = $this->buildRequestBaseUrl('/messages/read_status', $params);

        return $this->sendGetRequest($url);
    }

    private function buildRequestBaseUrl($url, $params = [])
    {
        if ((bool)$params) {
            $queryString = [];

            foreach ($params as $key => $value) {
                $replace_key = '{' . $key . '}';
                if (!$value) {
                    continue;
                }
                if (strpos($url, $replace_key) !== false) {
                    $url = str_replace($replace_key, $value, $url);
                } else {
                    array_push($queryString, $key . '=' . $value);
                }
            }

            if ((bool)$queryString) {
                $url .= '?' . implode('&', $queryString);
            }
        }

        return $url;
    }

    private function sendDeleteRequest($url)
    {
        $response = $this->requestClient->delete($url);
        $res = json_decode($response->getBody(), true);

        return $res;
    }

    private function sendPostRequest($url, $params)
    {
        $response = $this->requestClient->post($url, ['json' => $params]);
        $res = json_decode($response->getBody(), true);

        return $res;
    }

    private function sendPatchRequest($url, $params)
    {
        $response = $this->requestClient->patch($url, ['json' => $params]);
        $res = json_decode($response->getBody(), true);

        return $res;
    }

    private function sendGetRequest($url)
    {
        $response = $this->requestClient->get($url);
        $res = json_decode($response->getBody(), true);

        return $res;
    }
}
