<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Domain\Access\HakAkses;
use App\Domain\Access\HakKhusus;
use App\Domain\Posting\Contracts\Postable;
use App\Domain\Posting\DocumentRepository;
use App\Domain\Shared\PlainError;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * What every document page shares: the posting layer runs around Filament's
 * own saving (header, then line repeaters, then these hooks), and a locked
 * document explains itself instead of failing.
 */
final class DocumentPages
{
    /** @var list<Closure(): Action> extra header actions an installation adds to every document's edit page */
    private static array $headerActions = [];

    /**
     * Adds a header action to every document's edit page, before Delete (a
     * client's own request for a delete, say). The closure makes the action;
     * its visibility decides the documents it shows on.
     *
     * @param  Closure(): Action  $make
     */
    public static function addHeaderAction(Closure $make): void
    {
        self::$headerActions[] = $make;
    }

    /** @return list<Action> */
    public static function headerActions(): array
    {
        return array_map(fn (Closure $make) => $make(), self::$headerActions);
    }

    public static function afterCreated(Model $record): void
    {
        try {
            app(DocumentRepository::class)->created($record);
        } catch (RuntimeException $e) {
            Notification::make()->title(__('Cannot save'))->body(PlainError::text($e))->danger()->persistent()->send();
            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }

    /** @return array the snapshot to hand to afterUpdated() */
    public static function beforeUpdate(Model $record, array $data): array
    {
        $newDate = isset($data['trans_date']) ? CarbonImmutable::parse($data['trans_date']) : null;
        $branchGiven = array_key_exists('branch_id', $data);
        $newBranch = $branchGiven && $data['branch_id'] !== null && $data['branch_id'] !== '' ? (int) $data['branch_id'] : null;

        try {
            return app(DocumentRepository::class)->beforeUpdate($record, $newDate, $newBranch, $branchGiven);
        } catch (RuntimeException $e) {
            Notification::make()->title(__('Cannot save'))->body(PlainError::text($e))->danger()->persistent()->send();
            throw new Halt;
        }
    }

    public static function afterUpdated(Model $record, array $before): void
    {
        try {
            app(DocumentRepository::class)->updated($record, $before);
        } catch (RuntimeException $e) {
            Notification::make()->title(__('Cannot save'))->body(PlainError::text($e))->danger()->persistent()->send();
            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }

    /**
     * Repeater items are keyed; a relationship repeater also reloads from the
     * record on fill, so prefilled lines go straight into the page state.
     */
    public static function keyedRows(array $rows): array
    {
        $keyed = [];
        foreach ($rows as $row) {
            $keyed[(string) Str::uuid()] = $row;
        }

        return $keyed;
    }

    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->visible(fn (Model $record): bool => ! $record instanceof Postable || HakAkses::canSpecial(HakKhusus::DeletePostedTransactions))
            ->using(function (Model $record): bool {
                try {
                    app(DocumentRepository::class)->delete($record);

                    return true;
                } catch (RuntimeException $e) {
                    Notification::make()->title(__('Cannot delete'))->body(PlainError::text($e))->danger()->persistent()->send();

                    return false;
                }
            });
    }
}
