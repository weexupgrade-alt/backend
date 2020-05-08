<?php

namespace Tests\Unit;

use Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\RangeMatcher;

class RangeMatcherTest extends TestCase
{
  public function testMatch(){
      $matcher = new RangeMatcher('江西:>=500');
      $this->assertTrue($matcher->matching('江西:500'));
      $this->assertTrue($matcher->matching('江西:600'));
      $this->assertFalse($matcher->matching('北京:500'));
      $this->assertFalse($matcher->matching('江西:499'));
      $this->assertFalse($matcher->matching('499'));
      $this->assertFalse($matcher->matching('550'));

      $matcher = new RangeMatcher('500');
      $this->assertTrue($matcher->matching('500'));
      $this->assertFalse($matcher->matching('江西:500'));
      $this->assertFalse($matcher->matching('600'));

      $matcher = new RangeMatcher('100-200');
      $this->assertTrue($matcher->matching('100'));
      $this->assertTrue($matcher->matching('200'));
      $this->assertTrue($matcher->matching('150'));
      $this->assertFalse($matcher->matching('350'));

      $matcher = new RangeMatcher('江西:<500');
      $this->assertTrue($matcher->matching('江西:400'));

  }

  public function testCloseRangeMatch(){
      $matcher = new RangeMatcher('100-200)');
      $this->assertTrue($matcher->matching('100'));
      $this->assertTrue($matcher->matching('150'));
      $this->assertFalse($matcher->matching('200'));

      $matcher = new RangeMatcher('(100-200)');
      $this->assertFalse($matcher->matching('100'));
      $this->assertTrue($matcher->matching('150'));
      $this->assertFalse($matcher->matching('200'));

      $matcher = new RangeMatcher('(100-200');
      $this->assertFalse($matcher->matching('100'));
      $this->assertTrue($matcher->matching('150'));
      $this->assertTrue($matcher->matching('200'));

      $matcher = new RangeMatcher('50');
      $this->assertFalse($matcher->matching('100'));
      $this->assertTrue($matcher->matching('50'));
  }
}
