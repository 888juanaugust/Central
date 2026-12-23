<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Companies;

use App\Client\Domain\Companies\SharedIds;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SharedIdsTest extends TestCase
{
    public function test_a_shared_sequence_passes_the_ids_of_deleted_rows_too(): void
    {
        DB::statement('CREATE TABLE company_test.scratch_rows (id bigserial PRIMARY KEY)');
        DB::statement('CREATE SEQUENCE company_test.scratch_shared_seq');
        DB::table('company_test.scratch_rows')->insert([['id' => DB::raw('DEFAULT')], ['id' => DB::raw('DEFAULT')], ['id' => DB::raw('DEFAULT')]]);
        DB::table('company_test.scratch_rows')->where('id', 3)->delete();

        SharedIds::passOwnIds('company_test.scratch_rows', 'company_test.scratch_shared_seq');

        $this->assertSame(4, (int) DB::selectOne("SELECT nextval('company_test.scratch_shared_seq') AS v")->v, 'id 3 was given out once: it is not given again');
    }
}
