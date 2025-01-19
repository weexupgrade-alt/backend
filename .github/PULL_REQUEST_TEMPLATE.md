## Issue 

Fixes # (issue)

## PR类型

- [ ] Bug fix (修复BUG) 
- [ ] New feature (添加新功能)
- [ ] Style (格式化代码、如：空白、缩进、换行等)
- [ ] Refactor (重构，单选此项代表不涉及功能变化)
- [ ] performance  (性能优化，单选此项代表不涉及功能变化)
- [ ] Tests (没有改变代码，只是变更单元测试代码)
- [ ] Documentation (文档变更、如README 文件，API文档等)
- [ ] Chore (其它，如：CICD脚本，docker-composer脚本等)

## 详细说明

[提供这个PR所带来的变化或特性的简要描述]

[解释这个PR背后的动机或背景。为什么有必要?]

## 如何测试

[提供有关如何测试和验证此PR引入的更改的明确说明，包括您为演示更改而创建的任何特定单元测试。]

### 请选择需要运行的测试套件(不选全部运行)
- [ ] RUN Api
- [ ] RUN Feature
- [ ] RUN Feature-Http
- [ ] RUN Commands
- [ ] RUN Unit-Models-Default
- [ ] RUN Unit-Models-HttpControllers-Default
- [ ] RUN Unit-Models-HttpControllers-Admin
- [ ] RUN Unit-Services

## Checklist

[请检查下面的所有检查项并在适合当前PR的选项上打上勾 "✓"]

#### 提交PR前

- [ ] 在逻辑复杂或难以理解的地方已添加上注释。

### 常规检查
- [ ] 如果此PR与issue有关，不要忘记在右侧来关联它。
- [ ] 已为所做的更改添加了单元测试或集成测试代码
- [ ] `sonarqube`质量阀为绿色
- [ ] 代码格式检测已全部通过
- [ ] PR名称和commit log遵循  [conventional commit message](https://www.conventionalcommits.org/zh-hans/v1.0.0/) 规范
- [ ] 已处理合并多次重复提交commit log 请参考[关于使用 git rebase 进行commit的合并](https://github.com/orgs/zipto/discussions/1307)

#### 如果有SQL提交
- [ ] 确认SQL有新增`database/migrations`升级文件。
- [ ] 确认升级SQL后在大数据量下业务涉及到对应字段的模块能正常运行，且已添加上索引。

#### 如果有新路由URL提交

- [ ] 确认有在`config/admin_permissions.php`或`config/employee_permissions.php`有配置上新路由。
- [ ] 如果需要处理历史数据，确认有提交脚本处理历史权限数据。
