<?php

namespace Tests\Feature;

use App\Domain\Shared\Format;
use App\Filament\Support\GiroActions;
use App\Models\CashBank\CashReceipt;
use App\Models\CashBank\Giro;
use Filament\Actions\Action;
use Tests\TestCase;

/** The dialog that asks before a giro is cleared says what will happen in the language being read. */
class GiroDialogWordingTest extends TestCase
{
    public function test_the_dialog_that_clears_a_giro_reads_in_indonesian(): void
    {
        app()->setLocale('id');

        $this->assertSame(
            'Giro GR-0042 senilai '.Format::rupiah(2_500_000).' berpindah dari piutang/utang giro ke bank pada hari itu.',
            $this->clearingDialog(),
        );
    }

    public function test_the_dialog_keeps_its_english_sentence(): void
    {
        app()->setLocale('en');

        $this->assertSame(
            'Giro GR-0042 for '.Format::rupiah(2_500_000).' leaves giros receivable/payable for the bank on that day.',
            $this->clearingDialog(),
        );
    }

    private function clearingDialog(): string
    {
        $receipt = (new CashReceipt)->setRelation('giro', (new Giro)->forceFill(['number' => 'GR-0042', 'amount' => 2_500_000]));
        $clear = collect(GiroActions::forRecord())->first(fn (Action $action) => $action->getName() === 'giroCleared');

        return (string) $clear->record($receipt)->getModalDescription();
    }
}
