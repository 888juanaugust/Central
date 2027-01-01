<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Imports\MasterImporter;
use App\Domain\Shared\PlainError;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Download template and Import, for the list screen of a kind MasterImporter
 * reads (customers, vendors, items, and what a company binds). The template
 * is a workbook; the result is told in notifications that stay until they
 * are closed: what was added, each duplicate left out, each row refused.
 */
final class MasterImportActions
{
    /** @return list<Action> */
    public static function make(string $kind, string $templateName): array
    {
        return [
            Action::make('template')
                ->label(__('Download template'))
                ->icon('heroicon-m-document-arrow-down')
                ->color('gray')
                // A workbook, as the company's own exports are: a CSV with commas opens as one column in an Indonesian Excel.
                ->action(fn () => response()->download(MasterImporter::workbook($kind), $templateName)->deleteFileAfterSend()),
            Action::make('import')
                ->label(__('Import'))
                ->icon('heroicon-m-arrow-up-tray')
                ->color('gray')
                ->visible(fn (ListRecords $livewire) => $livewire::getResource()::canCreate())
                ->schema([
                    FileUpload::make('file')
                        ->label(__('CSV or XLSX file'))
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->disk('local')
                        ->directory('imports')
                        ->required()
                        ->storeFileNamesIn('file_name')
                        ->helperText(fn () => MasterImporter::hint($kind)),
                ])
                ->action(function (array $data, ListRecords $livewire) use ($kind): void {
                    $path = Storage::disk('local')->path($data['file']);
                    // A report of some ten thousand items takes minutes, not the request's usual seconds.
                    set_time_limit(max(900, (int) ini_get('max_execution_time')));
                    // It holds the sheet twice (to recognise its layout, then to read it): near 100 MB for such a report.
                    self::raiseMemoryLimit(512 * 1024 * 1024);

                    try {
                        $result = app(MasterImporter::class)->import($kind, $path);
                    } catch (RuntimeException $e) {
                        Notification::make()->title(__('Cannot import'))->body(PlainError::text($e))->danger()->persistent()->send();

                        return;
                    } finally {
                        Storage::disk('local')->delete($data['file']); // read once; the file's people and prices are not kept
                    }

                    Notification::make()->title(__(':count added', ['count' => $result['created']]))->success()->persistent()->send();
                    if ($result['duplicates'] !== []) {
                        Notification::make()->title(__(':count already on file, not imported', ['count' => count($result['duplicates'])]))
                            ->body(self::lines($result['duplicates']))->warning()->persistent()->send();
                    }
                    if ($result['errors'] !== []) {
                        Notification::make()->title(__(':count row(s) refused', ['count' => count($result['errors'])]))
                            ->body(self::lines($result['errors']))->danger()->persistent()->send();
                    }

                    $livewire->resetTable();
                }),
        ];
    }

    /** @param  list<string>  $lines  the first fifteen, one a line, then how many more; each escaped, as the body is read as HTML */
    private static function lines(array $lines): string
    {
        $shown = array_slice($lines, 0, 15);
        if (count($lines) > 15) {
            $shown[] = __('… and :count more', ['count' => count($lines) - 15]);
        }

        return implode('<br>', array_map(fn (string $line) => e($line), $shown));
    }

    /** Raises PHP's memory limit to at least $bytes for this request; an unlimited or higher limit stays. */
    private static function raiseMemoryLimit(int $bytes): void
    {
        $limit = trim((string) ini_get('memory_limit'));
        if ($limit === '-1') {
            return;
        }
        $value = (int) $limit;
        $current = match (strtolower(substr($limit, -1))) {
            'g' => $value * 1024 ** 3,
            'm' => $value * 1024 ** 2,
            'k' => $value * 1024,
            default => $value,
        };
        if ($current < $bytes) {
            ini_set('memory_limit', (string) $bytes);
        }
    }
}
