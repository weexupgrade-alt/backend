<?php

//namespace Tests\Feature\Service\Phpstan;
//
//use PHPStan\Testing\RuleTestCase;
//use App\Services\Phpstan\CheckModelToArrayRule;
//
///**
// * @extends RuleTestCase<MyRule>
// */
//class CheckModelToArrayRuleTest extends RuleTestCase
//{
//    protected function getRule(): \PHPStan\Rules\Rule
//    {
//        // getRule() method needs to return an instance of the tested rule
//        return new CheckModelToArrayRule();
//    }
//
//    public function testRule(): void
//    {
//        // first argument: path to the example file that contains some errors that should be reported by MyRule
//        // second argument: an array of expected errors,
//        // each error consists of the asserted error message, and the asserted error file line
//        $this->analyse([ __DIR__ . '/Rule/ModelToArrayRule.php'], [
//            [
//                'json_encode can not call the toArray method of the model class',
//                18
//            ],
//            [
//                'json_encode can not call the toArray method of the model class',
//                19
//            ],
//            [
//                'json_encode can not call the toArray method of the model class',
//                22
//            ]
//        ]);
//
//        // the test fails, if the expected error does not occur,
//        // or if there are other errors reported beside the expected one
//    }
//}
