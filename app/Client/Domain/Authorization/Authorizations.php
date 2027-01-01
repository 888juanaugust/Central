<?php

declare(strict_types=1);

namespace App\Client\Domain\Authorization;

use App\Client\Domain\Notify\Notify;
use App\Client\Filament\Pages\Authorizations as AuthorizationsPage;
use App\Client\Models\AuthorizationRequest;
use App\Domain\Audit\Auditor;
use App\Domain\Posting\DocumentRepository;
use App\Domain\Shared\PlainError;
use App\Filament\Shell\SignedInAs;
use App\Models\Inventory\ItemUnit;
use App\Models\Sales\Customer;
use App\Models\Sales\SalesInvoice;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Permintaan Otorisasi: staff ask, the Owner decides. A delete the Owner
 * approves runs through the document repository as the Owner, so the period
 * lock, the blockers and the settled check still hold; a change the Owner
 * approves is written only while the data still reads as it did when it was
 * asked, else the request goes stale. Only an administrator decides, never
 * on a request they filed. Every step is audited by field name, never value.
 */
final class Authorizations
{
    public function __construct(private readonly Notify $notify) {}

    public function askDelete(SalesInvoice $invoice, User $by, string $reason): AuthorizationRequest
    {
        if (trim($reason) === '') {
            throw new RuntimeException(__('Say why the invoice should go.'));
        }

        return DB::transaction(function () use ($invoice, $by, $reason): AuthorizationRequest {
            SalesInvoice::query()->whereKey($invoice->getKey())->lockForUpdate()->first();
            if ($this->waitingDelete($invoice) !== null) {
                throw new RuntimeException(__('A delete of :number is already waiting for the Owner.', ['number' => $invoice->number]));
            }
            $request = $this->open(AuthorizationRequest::DELETE_INVOICE, $invoice, $invoice->number, null, $reason, $by);
            $this->tellOwners($request, __(':user asks to delete :number', ['user' => $by->name, 'number' => $invoice->number]), $reason);

            return $request;
        });
    }

    /** @param  array<string, array{from: ?string, to: ?string}>  $changes */
    public function askChange(Model $subject, array $changes, User $by, ?string $reason = null): AuthorizationRequest
    {
        $kind = $subject instanceof Customer ? AuthorizationRequest::CUSTOMER_CHANGE : AuthorizationRequest::ITEM_CHANGE;
        $label = trim(($subject->getAttribute('number') ?? '').' '.($subject->getAttribute('name') ?? ''));
        $request = $this->open($kind, $subject, $label, $changes, $reason, $by);
        $this->tellOwners($request, __(':user asks to change :subject', ['user' => $by->name, 'subject' => $label]),
            implode(', ', array_map(fn (string $f) => KeyData::label($subject, $f), array_keys($changes))));

        return $request;
    }

    public function waitingDelete(SalesInvoice $invoice): ?AuthorizationRequest
    {
        return AuthorizationRequest::query()->where('kind', AuthorizationRequest::DELETE_INVOICE)
            ->where('subject_type', $invoice->getMorphClass())->where('subject_id', $invoice->getKey())
            ->where('status', AuthorizationRequest::WAITING)->first();
    }

    /** The Owner allows it: the invoice is deleted, or the change written. Returns the request's new status. */
    public function approve(AuthorizationRequest $request, User $owner, ?string $note = null): string
    {
        $this->assertDecider($request, $owner);
        $subject = $request->loadMissing('subject')->subject;
        if ($subject === null) {
            return $this->decide($request, $owner, AuthorizationRequest::STALE, $note ?? __('The record no longer exists.'));
        }
        if ($request->kind === AuthorizationRequest::DELETE_INVOICE) {
            try {
                app(DocumentRepository::class)->delete($subject);
            } catch (Throwable $e) {
                throw new RuntimeException(PlainError::text($e), 0, $e); // the request stays waiting
            }

            return $this->decide($request, $owner, AuthorizationRequest::APPROVED, $note);
        }

        return DB::transaction(function () use ($request, $owner, $note, $subject): string {
            $subject = $subject->newQuery()->lockForUpdate()->findOrFail($subject->getKey());
            $changes = $request->changes ?? [];
            foreach ($changes as $field => $change) {
                if ($this->current($subject, $field) !== $change['from']) {
                    return $this->decide($request, $owner, AuthorizationRequest::STALE, __(':field has changed since it was asked; ask again.', ['field' => KeyData::label($subject, $field)]));
                }
            }
            KeyDataGuard::applying(function () use ($subject, $changes): void {
                foreach ($changes as $field => $change) {
                    if (str_starts_with($field, 'units.')) {
                        [, $id, $column] = explode('.', $field);
                        $unit = ItemUnit::query()->where('item_id', $subject->getKey())->findOrFail((int) $id);
                        $unit->setAttribute($column, $change['to']);
                        $unit->save();
                    } else {
                        $subject->setAttribute($field, $change['to']);
                    }
                }
                $subject->save();
            });

            return $this->decide($request, $owner, AuthorizationRequest::APPROVED, $note);
        });
    }

    public function reject(AuthorizationRequest $request, User $owner, ?string $note = null): void
    {
        $this->assertDecider($request, $owner);
        $this->decide($request, $owner, AuthorizationRequest::REJECTED, $note);
    }

    public function withdraw(AuthorizationRequest $request, User $by): void
    {
        if (! $request->isWaiting() || (int) $request->requested_by !== (int) $by->id) {
            throw new RuntimeException(__('Only whoever asked withdraws a request that still waits.'));
        }
        $request->forceFill(['status' => AuthorizationRequest::WITHDRAWN, 'decided_by' => $by->id, 'decided_at' => now()])->save();
        Auditor::log('authorization_withdrawn', $request, null, ['kind' => $request->kind, 'subject' => $request->subject_type.':'.$request->subject_id]);
    }

    private function open(string $kind, Model $subject, string $label, ?array $changes, ?string $reason, User $by): AuthorizationRequest
    {
        $request = AuthorizationRequest::query()->create([
            'kind' => $kind,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'subject_label' => mb_substr($label, 0, 255),
            'changes' => $changes,
            'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            'status' => AuthorizationRequest::WAITING,
            'requested_by' => $by->id,
        ]);
        Auditor::log('authorization_asked', $request, null, ['kind' => $kind, 'subject' => $request->subject_type.':'.$request->subject_id, 'fields' => array_keys($changes ?? [])], null, $by->id);

        return $request;
    }

    private function assertDecider(AuthorizationRequest $request, User $owner): void
    {
        if (! $owner->isAdministrator()) {
            throw new RuntimeException(__('Only the Owner decides a request for authorisation.'));
        }
        if ((int) $request->requested_by === (int) $owner->id) {
            throw new RuntimeException(__('You asked for this; another administrator decides it.'));
        }
        if (! $request->isWaiting()) {
            throw new RuntimeException(__('This request has already been decided.'));
        }
    }

    private function decide(AuthorizationRequest $request, User $owner, string $status, ?string $note): string
    {
        $request->forceFill(['status' => $status, 'decided_by' => $owner->id, 'decided_at' => now(), 'decision_note' => $note !== null && trim($note) !== '' ? trim($note) : null])->save();
        Auditor::log('authorization_'.$status, $request, null, ['kind' => $request->kind, 'subject' => $request->subject_type.':'.$request->subject_id, 'fields' => array_keys($request->changes ?? [])]);
        $requester = $request->loadMissing('requester')->requester;
        if ($requester !== null && $requester->is_active) {
            $title = match ($status) {
                AuthorizationRequest::APPROVED => __('The Owner approved your request: :subject', ['subject' => $request->subject_label]),
                AuthorizationRequest::REJECTED => __('The Owner rejected your request: :subject', ['subject' => $request->subject_label]),
                default => __('Your request needs asking again: :subject', ['subject' => $request->subject_label]),
            };
            $this->notify->send([$requester], $title, $request->decision_note, $this->answerUrl($request, $requester));
        }

        return $status;
    }

    private function current(Model $subject, string $field): ?string
    {
        if (str_starts_with($field, 'units.')) {
            [, $id, $column] = explode('.', $field);

            return KeyData::stored(ItemUnit::query()->where('item_id', $subject->getKey())->find((int) $id)?->getAttribute($column));
        }

        return KeyData::stored($subject->getAttribute($field));
    }

    private function tellOwners(AuthorizationRequest $request, string $title, ?string $body): void
    {
        $owners = $this->notify->administrators()->reject(fn (User $u) => (int) $u->id === (int) $request->requested_by);
        $this->notify->send($owners, $title, $body, $this->url());
    }

    /** The page of the record asked about, when the signed-in user may open it: they hold the right, and it is still within their branches and seat. */
    public static function recordUrl(?Model $subject): ?string
    {
        $resource = $subject === null ? null : Filament::getModelResource($subject);

        return $resource !== null && $resource::hasPage('edit') && $resource::canEdit($subject) && $resource::getEloquentQuery()->whereKey($subject->getKey())->exists()
            ? $resource::getUrl('edit', ['record' => $subject]) : null;
    }

    /**
     * Where the requester's View goes: the record asked about when they may
     * open it, else the requests screen when they hold it, else nowhere. A
     * group shaped before the requests screen came still opens the record.
     */
    private function answerUrl(AuthorizationRequest $request, User $requester): ?string
    {
        return SignedInAs::run($requester, function () use ($request): ?string {
            $subject = $request->subject()->first();
            try {
                return self::recordUrl($subject) ?? (AuthorizationsPage::canAccess() ? AuthorizationsPage::getUrl() : null);
            } catch (Throwable) {
                return null;
            }
        });
    }

    private function url(): ?string
    {
        try {
            return AuthorizationsPage::getUrl();
        } catch (Throwable) {
            return null;
        }
    }
}
