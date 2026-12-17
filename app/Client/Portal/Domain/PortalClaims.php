<?php

declare(strict_types=1);

namespace App\Client\Portal\Domain;

use App\Client\Domain\Claims\ReturnClaims;
use App\Client\Domain\Notify\Notify;
use App\Client\Domain\Stock\DamagedGoods;
use App\Client\Filament\Resources\ReturnClaims\ReturnClaimResource;
use App\Client\Models\CustomerUser;
use App\Client\Models\ReturnClaim;
use App\Client\Models\ReturnClaimPhoto;
use App\Client\Portal\PortalActor;
use App\Client\Screens\CentralScreen;
use App\Client\Site\Copy;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Sales\Contracts\AgingDate;
use App\Models\Inventory\Warehouse;
use App\Models\Sales\SalesInvoice;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * A return claim the buyer files from the portal (terms of sale: within the
 * claim days, working days, of receiving the goods, with the surat jalan's
 * invoice and photos). It is a real return claim in the Portal account's name
 * with the buyer on it, and goes to Purchasing's key like any other; the
 * customer's sales and marketing seats are told.
 */
final class PortalClaims
{
    public const PROBLEMS = ['damaged', 'short', 'wrong'];

    public const MAX_PHOTOS = 5;

    public function __construct(private readonly ReturnClaims $claims, private readonly ApprovalEngine $approvals, private readonly AgingDate $aging, private readonly Notify $notify, private readonly HakAkses $access) {}

    /** @return array<string, string> */
    public static function problemLabels(): array
    {
        return ['damaged' => __('Damaged'), 'short' => __('Short delivered'), 'wrong' => __('Wrong item sent')];
    }

    /** The last day a claim on this invoice may be filed: the claim days, Monday to Saturday, after the goods were received. */
    public function deadline(SalesInvoice $invoice): CarbonImmutable
    {
        $day = CarbonImmutable::parse($this->aging->issued($invoice))->startOfDay();
        $left = max(1, (int) Copy::value('legal.terms.claim_days'));
        while ($left > 0) {
            $day = $day->addDay();
            if (! $day->isSunday()) {
                $left--;
            }
        }

        return $day;
    }

    public function canClaim(CustomerUser $buyer, SalesInvoice $invoice): bool
    {
        return (int) $invoice->customer_id === (int) $buyer->customer_id
            && $this->approvals->isApproved($invoice)
            && ! today()->isAfter($this->deadline($invoice))
            && $invoice->lines()->get()->contains(fn ($line) => $this->claims->returnable($line)->isPositive());
    }

    /**
     * Only what this upload stored: a fresh photo in the claims folder, a JPEG, PNG or WebP image
     * (an SVG could carry script to the staff who open it), not one another claim holds already.
     *
     * @param  list<string>  $photos
     * @return list<string>
     */
    private function uploadedPhotos(array $photos): array
    {
        $disk = Storage::disk(ReturnClaimPhoto::DISK);
        foreach ($photos as $path) {
            $fresh = is_string($path) && str_starts_with($path, ReturnClaimPhoto::DIRECTORY.'/') && ! str_contains($path, '..')
                && $disk->exists($path) && in_array($disk->mimeType($path), ReturnClaimPhoto::TYPES, true)
                && ! ReturnClaimPhoto::query()->where('path', $path)->exists();
            if (! $fresh) {
                throw new RuntimeException(__('Add one to :max photos of the goods.', ['max' => self::MAX_PHOTOS]));
            }
        }

        return array_values($photos);
    }

    /**
     * @param  array<int|string, string|int|float|null>  $quantities  invoice line id → quantity coming back
     * @param  list<string>  $photos  paths on the private disk, as the upload stored them
     */
    public function file(CustomerUser $buyer, SalesInvoice $invoice, array $quantities, string $problem, ?string $note, array $photos): ReturnClaim
    {
        if ((int) $invoice->customer_id !== (int) $buyer->customer_id) {
            throw new RuntimeException(__('This invoice is not yours.'));
        }
        if (today()->isAfter($this->deadline($invoice))) {
            throw new RuntimeException(__('Claims on :number closed on :date; please contact your sales.', ['number' => $invoice->number, 'date' => $this->deadline($invoice)->translatedFormat('j F Y')]));
        }
        if (! in_array($problem, self::PROBLEMS, true)) {
            throw new RuntimeException(__('Say what is wrong with the goods.'));
        }
        if ($photos === [] || count($photos) > self::MAX_PHOTOS) {
            throw new RuntimeException(__('Add one to :max photos of the goods.', ['max' => self::MAX_PHOTOS]));
        }
        $lines = [];
        foreach ($quantities as $lineId => $quantity) {
            if ($quantity !== null && $quantity !== '' && BigDecimal::of((string) $quantity)->isPositive()) {
                $lines[] = ['sales_invoice_line_id' => (int) $lineId, 'quantity' => (string) $quantity, 'condition' => $problem === 'damaged' ? DamagedGoods::DAMAGED : DamagedGoods::GOOD];
            }
        }
        $firstLine = $lines === [] ? null : $invoice->lines()->find($lines[0]['sales_invoice_line_id']);
        $warehouse = Warehouse::query()->find($firstLine?->warehouse_id) ?? Warehouse::query()->find($invoice->customer?->default_warehouse_id) ?? Warehouse::default();
        $reason = self::problemLabels()[$problem].(filled($note) ? ': '.trim((string) $note) : '');
        $stored = array_map(fn (string $path) => ['path' => $path, 'original_name' => basename($path), 'size' => (int) Storage::disk(ReturnClaimPhoto::DISK)->size($path)], $this->uploadedPhotos($photos));

        $claim = PortalActor::run(fn ($portal) => $this->claims->file($invoice, $warehouse, $lines, $reason, $portal, $buyer, $stored));

        // The team hears of it; the link goes only to a seat that may open the claim.
        $title = __('Return claim from :customer on :number', ['customer' => $invoice->customer?->name, 'number' => $invoice->number]);
        $body = __(':buyer filed it from the portal: :reason', ['buyer' => $buyer->name, 'reason' => $reason]);
        [$mayOpen, $others] = $this->notify->team($invoice->customer)->partition(fn (User $user) => $this->access->allows($user, CentralScreen::ReturnClaims, Hak::View));
        $this->notify->send($mayOpen, $title, $body, ReturnClaimResource::getUrl('view', ['record' => $claim], panel: 'admin'));
        $this->notify->send($others, $title, $body);

        return $claim;
    }
}
