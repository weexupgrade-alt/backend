<?php

namespace App\Services\Global\StaticAnalysis\Phpstan;

use PhpParser\Node;
use PhpParser\NodeDumper;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * @description
 *      禁止 json_encode($model->toArray()) 和 禁止 json_encode($model);
 *      原因：json_encode 一个模型对象会触发调用各种get方法导致后续的调用失效
 *      参考：https://phpstan.org/developing-extensions/rules
 */
/** @psalm-suppress MissingTemplateParam */
class CheckModelToArrayRule implements \PHPStan\Rules\Rule
{
    public function getNodeType(): string
    {
        return Node\Expr\FuncCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node instanceof Node\Expr\FuncCall) {
            return [];
        }

        if (get_class($node->name) != 'PhpParser\Node\Name') {
            return [];
        }
        $methodName = $node->name->toString();
        if ($methodName != 'json_encode') {
            return [];
        }
        $nodeDumper = new NodeDumper();
        if (empty($node->args)) {
            return [];
        }
        $isCheckToArray = false;
        //$parentValue = $node->args[0]->value->getAttributes()['parent']->value;
        /** @psalm-suppress UndefinedPropertyFetch */
        $parentValue = $node->args[0]->value;
        if ($parentValue instanceof Node\Expr\MethodCall) {
            //检查json_encode($this->toArray());
            $isEloquentModel = false;
            //参考：https://apiref.phpstan.org/1.11.x/PHPStan.Reflection.ClassReflection.html
            $parentClass = $scope->getType($parentValue->var);
            $class = get_class($parentClass);
            if (in_array($class, ['PHPStan\Type\ObjectType', 'PHPStan\Type\ThisType'])) {
                /** @psalm-suppress UndefinedPropertyFetch,UndefinedInterfaceMethod */
                foreach ($parentClass->getClassReflection()->getParents() as $refClass) {  /** @phpstan-ignore-line */
                    //父类是否有Eloquent\Model
                    if ($this->isEloquentModel($refClass->getName())) {
                        $isEloquentModel = true;
                        break;
                    }
                }
                if ($isEloquentModel) {
                    //检查是否有调用toArray();
                    if ($this->isFuncToArray($parentValue->name->toString())) {
                        $isCheckToArray = true;
                    }
                }
            }
        } elseif ($parentValue instanceof Node\Expr\Variable) {
            //检查json_encode($model)
            $parentClass = $scope->getType($parentValue);
            $class = get_class($parentClass);
            if (in_array($class, ['PHPStan\Type\ObjectType', 'PHPStan\Type\ThisType'])) {
                /** @psalm-suppress UndefinedPropertyFetch,UndefinedInterfaceMethod */
                foreach ($parentClass->getClassReflection()->getParents() as $refClass) {  /** @phpstan-ignore-line */
                    //父类是否有Eloquent\Model
                    if ($this->isEloquentModel($refClass->getName())) {
                        $isCheckToArray = true;
                        break;
                    }
                }
            }
        }
        if ($isCheckToArray) {
            return [
                RuleErrorBuilder::message(
                    'json_encode can not call the toArray method of the model class'
                )->build(),
            ];
        }
        return [];
    }

    private function isEloquentModel(string $className): bool
    {
        if ($className == 'Illuminate\Database\Eloquent\Model') {
            return true;
        }
        return false;
    }

    private function isFuncToArray(string $funcName): bool
    {
        if ($funcName == 'toArray') {
            return true;
        }
        return false;
    }
}
