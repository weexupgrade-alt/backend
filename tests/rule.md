## 单元测试规范

### 目录规范
1. tests 下分为：Unit 和 Feature 两块。 Unit: 测试单个类或方法； Feature： 测试HTTP请求流程/复杂数据库交互
2. Unit 只做单元测试，继承自 TestCase ； Feature 只做集成测试， 集成自：FeatureTestCase ，不要弄混。 
3. 单元测试路径： 测试文件的路径，应当与 待测试文件相对于 app/ 的路径一致。 例如： 
```
app/Http/Controllers/Admin/HomeController.php  -> tests/Feature/Http/Controllers/Admin/HomeControllerTest.php
app/Queues/JobFailed.php -> tests/Unit/Queues/JobFailedTest.php 
```
4. 单元测试文件的 命名空间 要和该测试文件的路径匹配


### 用例规范
1. 测试用例的命名，就以： testMethod 为前缀来命名。 例如： testShowXXX / testGetInventoryInfoXXX  。 这样能准确找到测试的方法。
2. 后缀分为几种情况： 
  - 正常/常规情况 Success 后缀； testShowSuccess 。 状态码的校验、 字段的校验
  - 其他情况 When 后缀。 例如： testShowWhenXXX 
  - 对于接口的请求验证， 统一到控制器的测试中。例如要测试： app/Http/Requests/Home/WarehouseEntriesController/StoreRequest.php ， 这个 Request 验证是用于：app/Http/Controllers/Traits/WarehouseEntriesController.php 的 store 方法中。 那么就在控制器的测试中，新增测试用例 testStoreRequest
3. 对于http接口的测试，不要硬编码路由，要用 route 函数来获得路由。为了避免： 硬编码路由无法正确搜索的情况