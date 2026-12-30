<?php

namespace Tests\Feature\Client;

use App\Domain\Audit\Auditor;
use App\Models\Company\AuditLog;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The database keeps the company's clock: a row it stamps itself reads the same time as one the application stamps. */
class ActivityLogClockTest extends TestCase
{
    public function test_the_activity_log_is_stamped_with_the_companys_time(): void
    {
        $entry = Auditor::log('clock_checked')->fresh();

        $this->assertEqualsWithDelta(now()->timestamp, $entry->created_at->timestamp, 60);
        $this->assertTrue(AuditLog::query()->whereKey($entry->id)->whereBetween('created_at', [now()->subMinute(), now()->addMinute()])->exists(), 'a search by time finds it');
    }

    public function test_a_new_connection_opens_on_the_companys_clock(): void
    {
        $this->assertSame(config('app.timezone'), DB::scalar('show timezone'));
        $this->assertSame(config('app.timezone'), config('database.connections.pgsql.timezone'));
    }
}
