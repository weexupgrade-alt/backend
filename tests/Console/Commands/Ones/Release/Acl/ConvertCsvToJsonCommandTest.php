<?php

namespace Tests\Console\Commands\Ones\Release\Acl;

use Database\Seeders\TestingSeeder;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

// @codingStandardsIgnoreStart
class ConvertCsvToJsonCommandTest extends TestCase
{
    use RefreshDatabase;

    protected $testConfigPath;
    protected $originalConfigContent;

    /**
     * 测试前准备：备份原配置并创建测试配置
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * 测试权限导入命令正常执行
     */
    public function testCommandConvertCsvToJsonCorrectly()
    {
        $fileContent = <<<CSV
一级菜单,二级菜单,ADMIN:SC1,ADMIN:IL1,ADMIN:NY1,ADMIN:WA1,ADMIN:TX2,ADMIN:CA2,ADMIN:CA1,ADMIN:TX1,ADMIN:ON1,ADMIN:NC1,CUSTOMER_SERVICE:SC1,CUSTOMER_SERVICE:IL1,CUSTOMER_SERVICE:NY1,CUSTOMER_SERVICE:WA1,CUSTOMER_SERVICE:TX2,CUSTOMER_SERVICE:CA2,CUSTOMER_SERVICE:CA1,CUSTOMER_SERVICE:TX1,CUSTOMER_SERVICE:ON1,CUSTOMER_SERVICE:NC1,OPERATION:SC1,OPERATION:IL1,OPERATION:NY1,OPERATION:WA1,OPERATION:TX2,OPERATION:CA2,OPERATION:CA1,OPERATION:TX1,OPERATION:ON1,OPERATION:NC1,CS_MANAGER:SC1,CS_MANAGER:IL1,CS_MANAGER:NY1,CS_MANAGER:WA1,CS_MANAGER:TX2,CS_MANAGER:CA2,CS_MANAGER:CA1,CS_MANAGER:TX1,CS_MANAGER:ON1,CS_MANAGER:NC1,SALES:SC1,SALES:IL1,SALES:NY1,SALES:WA1,SALES:TX2,SALES:CA2,SALES:CA1,SALES:TX1,SALES:ON1,SALES:NC1,ROOT:SC1,ROOT:IL1,ROOT:NY1,ROOT:WA1,ROOT:TX2,ROOT:CA2,ROOT:CA1,ROOT:TX1,ROOT:ON1,ROOT:NC1,超级管理:SC1,超级管理:IL1,超级管理:NY1,超级管理:WA1,超级管理:TX2,超级管理:CA2,超级管理:CA1,超级管理:TX1,超级管理:ON1,超级管理:NC1,OPERATION_MANAGER:SC1,OPERATION_MANAGER:IL1,OPERATION_MANAGER:NY1,OPERATION_MANAGER:WA1,OPERATION_MANAGER:TX2,OPERATION_MANAGER:CA2,OPERATION_MANAGER:CA1,OPERATION_MANAGER:TX1,OPERATION_MANAGER:ON1,OPERATION_MANAGER:NC1,SALES_MANAGER:SC1,SALES_MANAGER:IL1,SALES_MANAGER:NY1,SALES_MANAGER:WA1,SALES_MANAGER:TX2,SALES_MANAGER:CA2,SALES_MANAGER:CA1,SALES_MANAGER:TX1,SALES_MANAGER:ON1,SALES_MANAGER:NC1,DISPATCH:SC1,DISPATCH:IL1,DISPATCH:NY1,DISPATCH:WA1,DISPATCH:TX2,DISPATCH:CA2,DISPATCH:CA1,DISPATCH:TX1,DISPATCH:ON1,DISPATCH:NC1,ACCOUNTING:SC1,ACCOUNTING:IL1,ACCOUNTING:NY1,ACCOUNTING:WA1,ACCOUNTING:TX2,ACCOUNTING:CA2,ACCOUNTING:CA1,ACCOUNTING:TX1,ACCOUNTING:ON1,ACCOUNTING:NC1,RISK_MANAGEMENT:SC1,RISK_MANAGEMENT:IL1,RISK_MANAGEMENT:NY1,RISK_MANAGEMENT:WA1,RISK_MANAGEMENT:TX2,RISK_MANAGEMENT:CA2,RISK_MANAGEMENT:CA1,RISK_MANAGEMENT:TX1,RISK_MANAGEMENT:ON1,RISK_MANAGEMENT:NC1
首页面板/menu-home,首页面板/menu-home-child,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√
客户管理/customer-management,客户信息列表/customer-info-list,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,×,×,×,×,×,×,×,×,×,×,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,×,×,×,×,×,×,×,×,×,×,√,√,√,√,√,√,√,√,√,√,√,√,×,√,√,×,√,×,×,√
产品管理/commodity-management,产品列表/commodity-list,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,×,×,×,×,×,×,×,×,×,×,×,√,×,×,×,×,×,×,×,×,√,√,×,√,√,×,√,×,×,√
待办任务管理/todo-tasks,库内产品待办/warehouse-commodity-tasks,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,√,√,√,√,√,√,√,√,√,√,×,×,×,×,×,×,×,×,×,×,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×
产品转移管理/commodity-transfer,产品库内转移/intra-warehouse-transfer,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,√,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×
产品转移管理/commodity-transfer,流通区产品补货/stack-area-restocking,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,√,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×,×
CSV;
        $filePath = base_path('assignMenusToRoles.csv');
        file_put_contents($filePath, $fileContent);

        // 执行命令
        $this->artisan('one:release:acl:convert-csv-to-json --input=assignMenusToRoles.csv --output=assignMenusToRoles.json')
            ->assertExitCode(0);

        $this->assertFileExists(base_path('assignMenusToRoles.json'));

        // 删除测试文件
        if (file_exists($filePath)) {
            unlink($filePath);
        }

        // 删除测试文件
        if (file_exists(base_path('assignMenusToRoles.json'))) {
            unlink(base_path('assignMenusToRoles.json'));
        }
    }
}
// @codingStandardsIgnoreEnd
