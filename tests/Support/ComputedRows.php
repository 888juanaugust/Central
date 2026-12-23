<?php

namespace Tests\Support;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Livewire\Component;

/** A table of rows worked out, not read from a model (as a report's are), with cells that have nothing to show; `opens` makes each row a link. */
class ComputedRows extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public bool $opens = false;

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): Collection => collect([1 => ['name' => 'Cash', 'note' => null, 'counted' => null, 'cleared' => null]]))
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('note'),
                TextColumn::make('counted')->placeholder('never'),
                IconColumn::make('cleared')->boolean(),
            ])
            ->recordUrl(fn (): ?string => $this->opens ? 'https://example.test/row' : null)
            ->paginated(false);
    }

    public function render(): string
    {
        return '<div>{{ $this->table }}</div>';
    }
}
