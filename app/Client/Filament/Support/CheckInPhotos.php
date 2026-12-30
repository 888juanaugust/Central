<?php

declare(strict_types=1);

namespace App\Client\Filament\Support;

use App\Client\Models\CheckInPhoto;
use App\Domain\Audit\Auditor;
use App\Domain\Pengaturan\BusinessRule;
use App\Models\Sales\CheckIn;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The photos of the visit on the check-in's form and list (REV-049), as
 * evidence: a saved photo stays, later ones are added up to the most a
 * check-in holds, and all of them go when the check-in is deleted.
 */
final class CheckInPhotos
{
    /** @return list<Component> */
    public static function fields(): array
    {
        return [
            Placeholder::make('saved_photos')->label(__('Saved photos'))
                ->content(fn (CheckIn $record) => view('client.check-ins.photos', ['checkIn' => $record]))
                ->visible(fn (?CheckIn $record): bool => $record !== null && $record->photos()->exists())
                ->columnSpanFull(),
            FileUpload::make('photos')->label(__('Photos of the visit'))
                ->image()->acceptedFileTypes(CheckInPhoto::TYPES)->imagePreviewHeight('200')
                ->placeholder(__('Take or choose a photo'))
                ->multiple()->maxFiles(fn (?CheckIn $record): int => self::room($record))->maxSize(10 * 1024)
                // A phone's photo is several megabytes; the phone makes it smaller before it is sent.
                ->automaticallyResizeImagesMode('contain')->automaticallyResizeImagesToWidth('1600')->automaticallyResizeImagesToHeight('1600')->automaticallyUpscaleImagesWhenResizing(false)
                ->disk(CheckInPhoto::DISK)->directory(CheckInPhoto::DIRECTORY)->visibility('private')
                ->required(fn (string $operation): bool => $operation === 'create' && BusinessRule::CheckInPhotoRequired->isOn())
                ->helperText(__('Up to :max photos, from the camera or a timestamp camera app. A saved photo stays as evidence.', ['max' => CheckInPhoto::MAX]))
                ->visible(fn (?CheckIn $record): bool => self::room($record) > 0)
                ->columnSpanFull()
                // Stored once the check-in is saved, so a refused form leaves no file behind.
                ->beforeStateDehydrated(null)->dehydrated(false)
                ->saveRelationshipsUsing(function (FileUpload $component, CheckIn $record): void {
                    $component->saveUploadedFiles();
                    self::attach($record, array_values((array) $component->getRawState()));
                    $component->rawState([]); // a second save on the same page adds nothing again
                }),
        ];
    }

    public static function column(): Column
    {
        return TextColumn::make('photos_count')->label(__('Photos'))->counts('photos')
            ->formatStateUsing(fn (int $state): string => $state === 0 ? '—' : (string) $state)
            ->icon(fn (int $state): ?Heroicon => $state === 0 ? null : Heroicon::OutlinedCamera)
            ->action(Action::make('photos')->label(__('Photos of the visit'))
                ->disabled(fn (CheckIn $record): bool => ! $record->photos()->exists())
                ->modalHeading(fn (CheckIn $record): string => __('Photos of the visit to :customer', ['customer' => $record->customer_name]))
                ->modalContent(fn (CheckIn $record) => view('client.check-ins.photos', ['checkIn' => $record]))
                ->modalSubmitAction(false)->modalCancelActionLabel(__('Close')));
    }

    /** The files of a deleted check-in go once the deletion is final; their rows go with it. */
    public static function forget(CheckIn $checkIn): void
    {
        $paths = $checkIn->photos()->pluck('path')->all();
        if ($paths !== []) {
            DB::afterCommit(fn () => Storage::disk(CheckInPhoto::DISK)->delete($paths));
        }
    }

    /** @param  list<string>  $paths  as the upload field stored them on the private disk */
    private static function attach(CheckIn $checkIn, array $paths): void
    {
        if ($paths === []) {
            return;
        }
        $disk = Storage::disk(CheckInPhoto::DISK);
        foreach ($paths as $path) {
            $checkIn->photos()->create(['path' => $path, 'original_name' => basename($path), 'size' => (int) $disk->size($path)]);
        }
        Auditor::log('photos_added', $checkIn, null, ['photos' => count($paths)]);
    }

    /** How many more photos the check-in takes. */
    private static function room(?CheckIn $checkIn): int
    {
        return CheckInPhoto::MAX - ($checkIn?->photos()->count() ?? 0);
    }
}
