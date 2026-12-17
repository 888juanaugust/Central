<?php

declare(strict_types=1);

namespace App\Client\Domain\Authorization;

use App\Models\Inventory\Item;
use App\Models\Inventory\ItemUnit;
use App\Models\User;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use WeakMap;

/**
 * Holds back a change to key data made by a signed-in member of staff who
 * is not the Owner: the key fields keep their stored values, the rest of the
 * edit saves, and once it has saved a request for the Owner is filed with
 * the change. Quiet saves (price list publishing, caches), saves with no one
 * signed in (commands, queued jobs) and the Owner's own edits pass, and so
 * does the Owner's approval as it applies a request.
 */
final class KeyDataGuard
{
    private static int $applying = 0;

    /** @var WeakMap<Model, array<string, array{from: ?string, to: ?string}>>|null */
    private static ?WeakMap $held = null;

    /** Runs the Owner's approved change past the guard. */
    public static function applying(Closure $apply): mixed
    {
        self::$applying++;
        try {
            return $apply();
        } finally {
            self::$applying--;
        }
    }

    /** On saving: put the key fields back and keep what was asked. */
    public function holdBack(Model $model): void
    {
        if (self::$applying > 0 || ! $model->exists) {
            return;
        }
        $user = auth()->user();
        if (! $user instanceof User || $user->isAdministrator()) {
            return;
        }
        $keys = array_keys(KeyData::fields($model));
        // A record created earlier in this request holds only what it was
        // created with; its stored row is the "from" and what is put back.
        $stored = array_diff($keys, array_keys($model->getRawOriginal())) === []
            ? $model
            : ($model->newQueryWithoutScopes()->whereKey($model->getKey())->first() ?? $model);
        $changes = [];
        foreach ($keys as $field) {
            if (! $model->isDirty($field)) {
                continue;
            }
            $from = KeyData::stored($stored === $model ? $model->getOriginal($field) : $stored->getAttribute($field));
            $to = KeyData::stored($model->getAttribute($field));
            if ($from !== $to) {
                $changes[$model instanceof ItemUnit ? 'units.'.$model->getKey().'.'.$field : $field] = ['from' => $from, 'to' => $to];
            }
        }
        if ($changes === []) {
            return;
        }
        $raw = $stored->getRawOriginal();
        $fields = array_map(fn (string $key) => $model instanceof ItemUnit ? explode('.', $key)[2] : $key, array_keys($changes));
        $model->setRawAttributes(array_merge($model->getAttributes(), array_intersect_key($raw, array_flip($fields))));
        self::$held ??= new WeakMap;
        self::$held[$model] = $changes;
    }

    /** On saved: file the request for the Owner and tell the user what waits. */
    public function file(Model $model): void
    {
        $changes = self::$held[$model] ?? [];
        if (self::$held !== null) {
            unset(self::$held[$model]);
        }
        $user = auth()->user();
        if ($changes === [] || ! $user instanceof User) {
            return;
        }
        $subject = $model instanceof ItemUnit ? Item::query()->find($model->item_id) : $model;
        if ($subject === null) {
            return;
        }
        $request = app(Authorizations::class)->askChange($subject, $changes, $user);
        Notification::make()->warning()->persistent()
            ->title(__('Waiting for the Owner'))
            ->body(__('Saved, except :fields: the Owner authorises a change to these first (request :id).', [
                'fields' => implode(', ', array_map(fn (string $f) => KeyData::label($subject, $f), array_keys($changes))),
                'id' => $request->id,
            ]))
            ->send();
    }
}
