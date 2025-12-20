<?php

namespace Tests\Unit\Services\Global\QueryFilter\FeatureFilter;

use App\Exceptions\LogicException;
use App\Services\Global\QueryFilter\FeatureFilter\TimeRangeFilter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Tests\TestCase;
use Tests\UnitTestCase;


class TimeRangeFilterTest extends UnitTestCase
{
    private TimeRangeFilter $filter;

    /**
     * Set up test dependencies.
     * @return void
     */
    public function setUp(): void
    {
        $this->refreshApplication();
        $this->filter = app(TimeRangeFilter::class);
    }

    /**
     * Reset shared state after each test.
     * @return void
     */
    public function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Resolve when queryDateRange is provided.
     * @return void
     */
    public function testResolveWhenQueryDateRangeSuccess(): void
    {
        Carbon::setTestNow(Carbon::parse('2024-01-20 10:00:00'));
        $request = Request::create('/test', 'GET', [
            'queryDateRange' => '2024-01-01 - 2024-01-15',
            'SKU' => 'SKU-1',
            'order_no' => 'ORDER-1',
        ]);

        [$indexFrom, $indexTo, $exportFrom, $exportTo, $shouldApply] = $this->filter->resolve($request, ['order_no'], ['SKU']);

        $this->assertSame('2024-01-01 00:00:00', $indexFrom?->toDateTimeString());
        $this->assertSame('2024-01-15 23:59:59', $indexTo?->toDateTimeString());
        $this->assertSame('2024-01-01 00:00:00', $exportFrom?->toDateTimeString());
        $this->assertSame('2024-01-15 23:59:59', $exportTo?->toDateTimeString());
        $this->assertTrue($shouldApply);
    }

    /**
     * Resolve when range exceeds three months.
     * @return void
     */
    public function testResolveWhenRangeExceedsThreeMonths(): void
    {
        $this->expectException(LogicException::class);

        $request = Request::create('/test', 'GET', [
            'queryDateRange' => '2024-01-01 - 2024-05-02',
        ]);

        $this->filter->resolve($request);
    }

    /**
     * Resolve when sku export should be limited.
     * @return void
     */
    public function testResolveWhenSkuExportSuccess(): void
    {
        Carbon::setTestNow(Carbon::parse('2024-02-10 12:00:00'));
        $request = Request::create('/test', 'GET', [
            'SKU' => 'SKU-1',
            'exportExcel' => true,
        ]);

        [$indexFrom, $indexTo, $exportFrom, $exportTo, $shouldApply] = $this->filter->resolve($request, [], ['SKU']);

        $this->assertNull($indexFrom);
        $this->assertNull($indexTo);
        $this->assertSame('2023-11-10 00:00:00', $exportFrom?->toDateTimeString());
        $this->assertSame('2024-02-10 23:59:59', $exportTo?->toDateTimeString());
        $this->assertFalse($shouldApply);
    }

    /**
     * Resolve when unique filters are provided without time range.
     * @return void
     */
    public function testResolveWhenUniqueFilterWithoutTimeRangeSuccess(): void
    {
        $request = Request::create('/test', 'GET', [
            'order_no' => 'ORDER-1',
        ]);

        [$indexFrom, $indexTo, $exportFrom, $exportTo, $shouldApply] = $this->filter->resolve($request, ['order_no'], ['SKU']);

        $this->assertNull($indexFrom);
        $this->assertNull($indexTo);
        $this->assertNull($exportFrom);
        $this->assertNull($exportTo);
        $this->assertFalse($shouldApply);
    }

    /**
     * Resolve when no filters are provided.
     * @return void
     */
    public function testResolveDefaultRangeSuccess(): void
    {
        Carbon::setTestNow(Carbon::parse('2024-03-15 08:30:00'));
        $request = Request::create('/test', 'GET', []);

        [$indexFrom, $indexTo, $exportFrom, $exportTo, $shouldApply] = $this->filter->resolve($request);

        $this->assertSame('2023-12-15 00:00:00', $indexFrom?->toDateTimeString());
        $this->assertSame('2024-03-15 23:59:59', $indexTo?->toDateTimeString());
        $this->assertSame('2023-12-15 00:00:00', $exportFrom?->toDateTimeString());
        $this->assertSame('2024-03-15 23:59:59', $exportTo?->toDateTimeString());
        $this->assertTrue($shouldApply);
    }
}
