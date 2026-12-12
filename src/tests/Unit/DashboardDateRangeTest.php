<?php

namespace Tests\Unit;

use App\Http\Controllers\DashboardController;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class DashboardDateRangeTest extends TestCase
{
    #[TestWith(['today', '2024-03-01', '2024-02-29', '2024-02-29'])]
    #[TestWith(['7d', '2024-02-24', '2024-02-17', '2024-02-23'])]
    #[TestWith(['30d', '2024-02-01', '2024-01-02', '2024-01-31'])]
    #[TestWith(['90d', '2023-12-03', '2023-09-04', '2023-12-02'])]
    #[TestWith(['year', '2024-01-01', '2023-11-01', '2023-12-31'])]
    public function test_comparison_covers_the_same_number_of_whole_days_before_the_selected_range(
        string $range,
        string $currentStart,
        string $previousStart,
        string $previousEnd,
    ): void {
        $controller = new DashboardController;
        $request = Request::create('/api/dashboard/operations-summary', 'GET', ['range' => $range]);
        [$from, $to] = Carbon::withTestNow('2024-03-01 12:00:00', fn () => (new ReflectionMethod($controller, 'dashboardRange'))->invoke($controller, $request)
        );

        [$previousFrom, $previousTo] = (new ReflectionMethod($controller, 'previousRange'))
            ->invoke($controller, $from, $to);

        self::assertSame($previousStart.' 00:00:00.000000', $previousFrom->format('Y-m-d H:i:s.u'));
        self::assertSame($previousEnd.' 23:59:59.999999', $previousTo->format('Y-m-d H:i:s.u'));
        self::assertSame($currentStart.' 00:00:00.000000', $from->format('Y-m-d H:i:s.u'));
        self::assertSame('2024-03-01 23:59:59.999999', $to->format('Y-m-d H:i:s.u'));
    }
}
