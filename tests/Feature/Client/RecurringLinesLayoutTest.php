<?php

namespace Tests\Feature\Client;

use App\Filament\Resources\Company\RecurringTransactions\Pages\CreateRecurringTransaction;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The template lines of a recurring transaction: one column on a phone, six on a wide window. */
class RecurringLinesLayoutTest extends TestCase
{
    /** @return array<string, array{string, int}> the document, and the columns its memo takes on a wide window */
    public static function documents(): array
    {
        return ['journal voucher' => ['journal_voucher', 2], 'cash payment' => ['cash_payment', 3]];
    }

    /** A field that spans two columns where the grid has one makes a second column, and the account beside it has no room. */
    #[DataProvider('documents')]
    public function test_no_field_spans_columns_a_phone_does_not_have(string $document, int $memo): void
    {
        $this->seed();
        $this->actingAsAdmin();

        $html = Livewire::test(CreateRecurringTransaction::class)->fillForm(['transaction_type' => $document])->html();

        $this->assertDoesNotMatchRegularExpression('/--col-span-default:\s*span [2-9]/', $html);
        $this->assertMatchesRegularExpression('/--col-span-lg:\s*span '.$memo.' \/ span '.$memo.'/', $html);
        $this->assertStringContainsString('template.lines', $html, 'the lines are on the page');
    }
}
