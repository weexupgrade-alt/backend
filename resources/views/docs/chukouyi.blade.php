<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>至美通</title>
  <link href="/css/markdown.css" rel="stylesheet">
  <style>
    .markdown-body {
      box-sizing: border-box;
      min-width: 200px;
      max-width: 980px;
      margin: 0 auto;
      padding: 45px;
    }
  </style>
</head>
<body>
<article class="markdown-body">
  @markdown
  # Zipto 简易 API 文档

  ## 1.获取 API Token

  用户（user）

  - 进入 /home/personal-tokens（账号管理）菜单下的 API Tokens 页面生成用于发送需要鉴权 API 请求的 Token。
  - 点击创建新 Tokens，并为该 Token 命名。
  - 新生成的 API Token 为“阅后即焚”模式，所以请在复制粘贴后妥善保管。当然，即使遗失了某一个 Token 也可以在该页面将遗忘的 Token 删除并重新创建一个。

  ## 2. Endpoints

  所有 API 请求务必添加以下 Http Request Header，以 curl 为例：

  ```bash
  curl https://staging.zipto.cn/api/chukouyi/user \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}" # 鉴权路由必须添加此 Header
  ```

  ### 2.1 SKU信息推送

  #### `Post` /api/chukouyi/commodities/store (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://staging.zipto.cn/api/chukouyi/commodities/store \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}" \
  -X POST \
  ```

  #### 请求参数
  ```json
  [
    {
        "Number": "sample string 5",
        "Size": {
          "Length": 1.0,
          "Width": 2.0,
          "Height": 3.0,
          "LengthUnit": "sample string 4"
        },
        "Weight": {
          "Value": 1.0,
          "Unit": "sample string 2"
        },
        "CustomsDeclaration": {
          "DeclaredName": "sample string 1",
          "DeclaredValue": {
            "Amount": 1.0,
            "CurrencyCode": "sample string 2"
          }
        },
        "LastUpdatedOn": "2018-08-01T15:00:47.3976165+08:00"
    },
    {
        "Number": "sample string 6",
        "Size": {
          "Length": 1.0,
          "Width": 2.0,
          "Height": 3.0,
          "LengthUnit": "sample string 4"
        },
        "Weight": {
          "Value": 1.0,
          "Unit": "sample string 2"
        },
        "CustomsDeclaration": {
          "DeclaredName": "sample string 1",
          "DeclaredValue": {
            "Amount": 1.0,
            "CurrencyCode": "sample string 2"
          }
        },
        "LastUpdatedOn": "2018-08-01T15:00:47.3976165+08:00"
    }
  ]
  ```

  #### 返回示例

  ```json
  {
    "message": "创建成功"
  }
  ```

  ### 2.2 出库请求

  #### `Post` /api/chukouyi/create-outbound-orders (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://staging.zipto.cn/api/chukouyi/create-outbound-orders \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}" \
  -X POST \
  ```

  #### 请求参数

  ```json
  {
    "TicketId": "sample string 1",
    "Packs": [
        {
        "Number": "sample string 1",
        "Contents": [
        {
            "Sku": {
                "Number": "sample string 1",
                "Size": {
                    "Length": 1.0,
                    "Width": 2.0,
                    "Height": 3.0,
                    "LengthUnit": "sample string 4"
                },
                "Weight": {
                    "Value": 1.0,
                    "Unit": "sample string 2"
                },
                "CustomsDeclaration": {
                    "DeclaredName": "sample string 1",
                    "DeclaredValue": {
                    "Amount": 1.0,
                    "CurrencyCode": "sample string 2"
                    }
                },
                 "LastUpdatedOn": "2018-07-30T09:12:15.4432404+08:00"
            },
            "Quantity": 1
        },
        {
            "Sku": {
                "Number": "sample string 1",
                "Size": {
                "Length": 1.0,
                "Width": 2.0,
                "Height": 3.0,
                "LengthUnit": "sample string 4"
            },
            "Weight": {
                "Value": 1.0,
                "Unit": "sample string 2"
                },
            "CustomsDeclaration": {
                "DeclaredName": "sample string 1",
                "DeclaredValue": {
                    "Amount": 1.0,
                    "CurrencyCode": "sample string 2"
                }
            },
            "LastUpdatedOn": "2018-07-30T09:12:15.4432404+08:00"
        },
        "Quantity": 1
        }
    ],
    "Size": {
        "Length": 1.0,
        "Width": 2.0,
        "Height": 3.0,
        "LengthUnit": "sample string 4"
    },
    "Weight": {
        "Value": 1.0,
        "Unit": "sample string 2"
    }
    },
    {
        "Number": "sample string 1",
        "Contents": [
        {
        "Sku": {
            "Number": "sample string 1",
            "Size": {
                "Length": 1.0,
                "Width": 2.0,
                "Height": 3.0,
                "LengthUnit": "sample string 4"
            },
        "Weight": {
            "Value": 1.0,
            "Unit": "sample string 2"
        },
        "CustomsDeclaration": {
            "DeclaredName": "sample string 1",
            "DeclaredValue": {
                "Amount": 1.0,
                "CurrencyCode": "sample string 2"
            }
        },
        "LastUpdatedOn": "2018-07-30T09:12:15.4432404+08:00"
    },
    "Quantity": 1
    },
    {
    "Sku": {
        "Number": "sample string 1",
        "Size": {
            "Length": 1.0,
            "Width": 2.0,
            "Height": 3.0,
            "LengthUnit": "sample string 4"
        },
        "Weight": {
            "Value": 1.0,
            "Unit": "sample string 2"
        },
        "CustomsDeclaration": {
            "DeclaredName": "sample string 1",
            "DeclaredValue": {
                "Amount": 1.0,
                "CurrencyCode": "sample string 2"
            }
        },
        "LastUpdatedOn": "2018-07-30T09:12:15.4432404+08:00"
    },
    "Quantity": 1
    }
    ],
    "Size": {
        "Length": 1.0,
        "Width": 2.0,
        "Height": 3.0,
        "LengthUnit": "sample string 4"
    },
        "Weight": {
            "Value": 1.0,
             "Unit": "sample string 2"
        }
    }
    ],
    "Shipment": {
        "To": {
            "Name": "TEST",
            "Phone": "sample string 2",
            "Email": "sample string 3",
            "Address": {
                "Street1": "3015 S Archer Ave",
                "Street2": "sample string 2",
                "Street3": "sample string 3",
                "City": "Chicago",
                "Province": "IL",
                "Country": {
                    "Code": "US",
                    "Name": "sample string 2"
                },
                "Postcode": "60608"
            }
        },
    "TrackingNumber": "sample string 1",
        "CarrierLabel": {
            "TrackingNumber": "sample string 1",
            "File": "sample string 2",
            "CarrierName": "sample string 3",
            "GeneratedOn": "2018-07-30T09:12:15.4432404+08:00"
        },
    "Rule": "UPS_Grd"
    }
  }
  ```

  #### 返回示例

  ```json
    {
        "orderId": "O810011808010004",
        "lable_image_url": "http://oni3m1eq6.bkt.clouddn.com/label-image-of-1940-O810011808010004?imageMogr2/rotate/90/thumbnail/1200x/crop/1200x1800|watermark/2/text/ICogMTsgICogMQ0Kc2FtcGxlIHN0cmluZyAxICogMTsgc2FtcGxlIHN0cmluZyAxICogMQ0KOyA=/fontsize/600/gravity/SouthWest"
    }
  ```

  ### 2.3 取消出库请求

  #### `Get` /api/chukouyi/outbound-orders/{orderId}/cancellations (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://staging.zipto.cn/api/chukouyi/outbound-orders/{orderId}/cancellations \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}"
  ```

  #### 请求参数

  |  Arguments    |     |
  | ------------- | --- |
  | orderId(required) | **订单ID** |

  #### 返回示例

  ```json
    {
        "message": "订单已取消"
    }
  ```

  ### 2.4 入库申请

  #### `Post` /api/chukouyi/warehouse-entries (*需鉴权*)

  #### 请求示例

  ```bash
  curl https://staging.zipto.cn/api/chukouyi/warehouse-entries \
  -H "X-Requested-With: XMLHttpRequest" \
  -H "Authorization: Bearer {API_TOKEN}" \
  -X POST
  ```

  #### 请求参数

 ```json
    [
  {
    "AsnNumber": "sample string 1",
    "Packs": [
      {
        "Number": "sample string 1",
        "Contents": [
          {
            "Sku": {
              "Number": "J-L-C001",
              "Size": {
                "Length": 1.0,
                "Width": 2.0,
                "Height": 3.0,
                "LengthUnit": "sample string 4"
              },
              "Weight": {
                "Value": 1.0,
                "Unit": "sample string 2"
              },
              "CustomsDeclaration": {
                "DeclaredName": "sample string 1",
                "DeclaredValue": {
                  "Amount": 1.0,
                  "CurrencyCode": "sample string 2"
                }
              },
              "LastUpdatedOn": "2018-07-31T15:53:17.1499719+08:00"
            },
            "Quantity": 1
          },
          {
            "Sku": {
              "Number": "sample string 1",
              "Size": {
                "Length": 1.0,
                "Width": 2.0,
                "Height": 3.0,
                "LengthUnit": "sample string 4"
              },
              "Weight": {
                "Value": 1.0,
                "Unit": "sample string 2"
              },
              "CustomsDeclaration": {
                "DeclaredName": "sample string 1",
                "DeclaredValue": {
                  "Amount": 1.0,
                  "CurrencyCode": "sample string 2"
                }
              },
              "LastUpdatedOn": "2018-07-31T15:53:17.1499719+08:00"
            },
            "Quantity": 1
          }
        ],
        "Size": {
          "Length": 1.0,
          "Width": 2.0,
          "Height": 3.0,
          "LengthUnit": "sample string 4"
        },
        "Weight": {
          "Value": 1.0,
          "Unit": "sample string 2"
        }
      },
      {
        "Number": "sample string 1",
        "Contents": [
          {
            "Sku": {
              "Number": "sample string 1",
              "Size": {
                "Length": 1.0,
                "Width": 2.0,
                "Height": 3.0,
                "LengthUnit": "sample string 4"
              },
              "Weight": {
                "Value": 1.0,
                "Unit": "sample string 2"
              },
              "CustomsDeclaration": {
                "DeclaredName": "sample string 1",
                "DeclaredValue": {
                  "Amount": 1.0,
                  "CurrencyCode": "sample string 2"
                }
              },
              "LastUpdatedOn": "2018-07-31T15:53:17.1499719+08:00"
            },
            "Quantity": 1
          },
          {
            "Sku": {
              "Number": "sample string 1",
              "Size": {
                "Length": 1.0,
                "Width": 2.0,
                "Height": 3.0,
                "LengthUnit": "sample string 4"
              },
              "Weight": {
                "Value": 1.0,
                "Unit": "sample string 2"
              },
              "CustomsDeclaration": {
                "DeclaredName": "sample string 1",
                "DeclaredValue": {
                  "Amount": 1.0,
                  "CurrencyCode": "sample string 2"
                }
              },
              "LastUpdatedOn": "2018-07-31T15:53:17.1499719+08:00"
            },
            "Quantity": 1
          }
        ],
        "Size": {
          "Length": 1.0,
          "Width": 2.0,
          "Height": 3.0,
          "LengthUnit": "sample string 4"
        },
        "Weight": {
          "Value": 1.0,
          "Unit": "sample string 2"
        }
      }
    ]
  },
  {
    "AsnNumber": "sample string 1",
    "Packs": [
      {
        "Number": "sample string 1",
        "Contents": [
          {
            "Sku": {
              "Number": "sample string 1",
              "Size": {
                "Length": 1.0,
                "Width": 2.0,
                "Height": 3.0,
                "LengthUnit": "sample string 4"
              },
              "Weight": {
                "Value": 1.0,
                "Unit": "sample string 2"
              },
              "CustomsDeclaration": {
                "DeclaredName": "sample string 1",
                "DeclaredValue": {
                  "Amount": 1.0,
                  "CurrencyCode": "sample string 2"
                }
              },
              "LastUpdatedOn": "2018-07-31T15:53:17.1499719+08:00"
            },
            "Quantity": 1
          },
          {
            "Sku": {
              "Number": "sample string 1",
              "Size": {
                "Length": 1.0,
                "Width": 2.0,
                "Height": 3.0,
                "LengthUnit": "sample string 4"
              },
              "Weight": {
                "Value": 1.0,
                "Unit": "sample string 2"
              },
              "CustomsDeclaration": {
                "DeclaredName": "sample string 1",
                "DeclaredValue": {
                  "Amount": 1.0,
                  "CurrencyCode": "sample string 2"
                }
              },
              "LastUpdatedOn": "2018-07-31T15:53:17.1499719+08:00"
            },
            "Quantity": 1
          }
        ],
        "Size": {
          "Length": 1.0,
          "Width": 2.0,
          "Height": 3.0,
          "LengthUnit": "sample string 4"
        },
        "Weight": {
          "Value": 1.0,
          "Unit": "sample string 2"
        }
      },
      {
        "Number": "sample string 1",
        "Contents": [
          {
            "Sku": {
              "Number": "sample string 1",
              "Size": {
                "Length": 1.0,
                "Width": 2.0,
                "Height": 3.0,
                "LengthUnit": "sample string 4"
              },
              "Weight": {
                "Value": 1.0,
                "Unit": "sample string 2"
              },
              "CustomsDeclaration": {
                "DeclaredName": "sample string 1",
                "DeclaredValue": {
                  "Amount": 1.0,
                  "CurrencyCode": "sample string 2"
                }
              },
              "LastUpdatedOn": "2018-07-31T15:53:17.1499719+08:00"
            },
            "Quantity": 1
          },
          {
            "Sku": {
              "Number": "sample string 1",
              "Size": {
                "Length": 1.0,
                "Width": 2.0,
                "Height": 3.0,
                "LengthUnit": "sample string 4"
              },
              "Weight": {
                "Value": 1.0,
                "Unit": "sample string 2"
              },
              "CustomsDeclaration": {
                "DeclaredName": "sample string 1",
                "DeclaredValue": {
                  "Amount": 1.0,
                  "CurrencyCode": "sample string 2"
                }
              },
              "LastUpdatedOn": "2018-07-31T15:53:17.1499719+08:00"
            },
            "Quantity": 1
          }
        ],
        "Size": {
          "Length": 1.0,
          "Width": 2.0,
          "Height": 3.0,
          "LengthUnit": "sample string 4"
        },
        "Weight": {
          "Value": 1.0,
          "Unit": "sample string 2"
        }
      }
    ]
  }
]
 ```

  #### 返回示例

  ```json
  [
    {
        "orderId": "A810011808010004"
    }
  ]
  ```
    
  @endmarkdown
</article>
</body>
</html>
