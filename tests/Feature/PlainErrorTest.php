<?php

namespace Tests\Feature;

use App\Domain\Imports\MasterImporter;
use App\Domain\Posting\Exceptions\DocumentLockedException;
use App\Domain\Shared\PlainError;
use App\Models\Purchasing\Vendor;
use App\Models\User;
use FilesystemIterator;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Tests\TestCase;
use Throwable;

/** What a screen says when something fails: a refusal's own sentence, or a plain one when the database or a library failed, the detail in the log. */
class PlainErrorTest extends TestCase
{
    private const FAULT = 'Something went wrong in the system. Try again in a moment. If it happens again, tell the administrator.';

    /**
     * Files that keep the text of any exception, each for its reason.
     */
    private const KEEP = [
        'app/Client/Domain/Ops/' => 'the Operations screen and its alerts tell administrators what failed, in its own words',
        'app/Domain/Docs/StandardWriter.php' => 'writes the standard for developers',
        'app/Domain/Tax/TaxInvoiceMailer.php' => 'keeps the mail server\'s answer with the invoice; everything else goes through PlainError',
    ];

    public function test_a_refusal_keeps_its_own_sentence_and_stays_out_of_the_log(): void
    {
        Exceptions::fake();

        $this->assertSame('The order waits for its approval.', PlainError::text(new RuntimeException('The order waits for its approval.')));
        $this->assertSame('The period is closed.', PlainError::text(new DocumentLockedException('The period is closed.')));
        $this->assertSame('Not an amount: abc', PlainError::text(new InvalidArgumentException('Not an amount: abc')));
        $this->assertSame('Choose a customer.', PlainError::text(ValidationException::withMessages(['customer_id' => 'Choose a customer.'])));
        Exceptions::assertNothingReported();
    }

    public function test_a_database_fault_reads_as_a_plain_sentence_and_goes_to_the_log(): void
    {
        Exceptions::fake();

        $this->assertSame(self::FAULT, PlainError::text($this->fault('select secret_note from no_such_table')));
        Exceptions::assertReported(QueryException::class);
        Exceptions::assertReportedCount(1);
    }

    public function test_a_librarys_own_exception_reads_as_a_plain_sentence_too(): void
    {
        $this->seed();
        foreach ([
            fn () => User::query()->findOrFail(999_999),      // names the model's class
            fn () => decrypt('not a payload'),                // extends RuntimeException
            fn () => throw new \TypeError('Argument #1 ($id) must be of type int'),
        ] as $fails) {
            $this->assertSame(self::FAULT, PlainError::sentence($this->caught($fails)));
        }
    }

    public function test_a_value_that_does_not_fit_says_so(): void
    {
        $this->assertSame('A value is longer than its field allows.', PlainError::sentence($this->fault('create temporary table short (name varchar(3)) on commit drop', "insert into short values ('too long')")));
        $this->assertSame('A number is larger than its field allows.', PlainError::sentence($this->fault('select 99999999999::int')));
    }

    /** A buyer of the portal has no administrator to tell. */
    public function test_someone_who_is_not_staff_is_asked_to_tell_us(): void
    {
        auth()->setUser(new GenericUser(['id' => 1]));

        $this->assertSame('Something went wrong in the system. Try again in a moment. If it happens again, let us know.', PlainError::sentence($this->fault('select 1 from no_such_table')));
    }

    public function test_an_imported_row_that_does_not_fit_is_listed_without_the_query(): void
    {
        $this->seed();
        $this->actingAsAdmin();
        $file = tempnam(sys_get_temp_dir(), 'imp').'.csv';
        file_put_contents($file, "name,phone\nCV Panjang,".str_repeat('0', 60)."\nCV Pas,0211234\n");

        $result = app(MasterImporter::class)->import('vendors', $file);
        @unlink($file);

        $this->assertSame(['Row 2 (CV Panjang): A value is longer than its field allows.'], $result['errors']);
        $this->assertTrue(Vendor::query()->where('name', 'CV Pas')->exists());
    }

    /**
     * QueryException is a RuntimeException, so a screen that catches one to show a refusal catches a database fault with
     * it. The text shown comes from PlainError.
     */
    public function test_no_screen_shows_the_text_of_any_exception_it_caught(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = strtr(substr($file->getPathname(), strlen($root) + 1), '\\', '/');
            if (! str_ends_with($path, '.php') || str_contains($path, '/Console/') || $this->kept($path)) {
                continue;
            }
            foreach (self::catches((string) file_get_contents($file->getPathname())) as [$line, $types, $variable, $body]) {
                $any = array_intersect($types, ['RuntimeException', 'Exception', 'Throwable', 'PDOException', 'QueryException']) !== [];
                if ($any && str_contains($body, '$'.$variable.'->getMessage()') && ! str_contains($path, 'Domain/Shared/')) {
                    $found[] = $path.':'.$line;
                }
            }
        }

        $this->assertSame([], $found, 'show PlainError::text($e) instead of $e->getMessage()');
    }

    private function kept(string $path): bool
    {
        foreach (array_keys(self::KEEP) as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{int, list<string>, string, string}> each catch that names its exception: line, types, variable, body */
    private static function catches(string $source): array
    {
        preg_match_all('/catch \(([^)$]+)\$(\w+)\)\s*\{/', $source, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $catches = [];
        foreach ($found as $match) {
            $start = $at = $match[0][1] + strlen($match[0][0]);
            for ($depth = 1; $depth > 0 && $at < strlen($source); $at++) {
                $depth += match ($source[$at]) {
                    '{' => 1, '}' => -1, default => 0
                };
            }
            $catches[] = [
                substr_count($source, "\n", 0, $match[0][1]) + 1,
                array_map(fn (string $type) => class_basename(trim($type)), explode('|', $match[1][0])),
                $match[2][0],
                substr($source, $start, $at - $start - 1),
            ];
        }

        return $catches;
    }

    /** A real fault of the database, in a savepoint so that the test's own transaction goes on. */
    private function fault(string ...$sql): Throwable
    {
        return $this->caught(fn () => DB::transaction(function () use ($sql): void {
            foreach ($sql as $query) {
                DB::select($query);
            }
        }));
    }

    private function caught(callable $fails): Throwable
    {
        try {
            $fails();
        } catch (Throwable $e) {
            return $e;
        }
        $this->fail('nothing was thrown');
    }
}
