<?php

declare(strict_types=1);

namespace App\Client\Http;

use App\Client\Models\ExpenseClaim;
use App\Client\Models\ExpenseClaimPhoto;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A photo of the receipt on an expense claim, from the private disk: to staff
 * signed in with the view right on Expense Claims who may see that claim (a
 * salesperson only their own), and only through a signed link the claim's
 * page hands out.
 */
class ExpenseClaimPhotoController
{
    public function __invoke(Request $request, HakAkses $access, ExpenseClaimPhoto $photo): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $access->allows($user, CentralScreen::ExpenseClaims, Hak::View), 403);
        abort_unless(ExpenseClaim::query()->visibleTo($user)->whereKey($photo->expense_claim_id)->exists(), 404);

        $disk = Storage::disk(ExpenseClaimPhoto::DISK);
        abort_unless($disk->exists($photo->path), 404);
        $type = $disk->mimeType($photo->path);
        abort_unless(in_array($type, ExpenseClaimPhoto::TYPES, true), 404);

        return $disk->response($photo->path, $photo->original_name, [
            'Content-Type' => $type,
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public static function url(ExpenseClaimPhoto $photo): string
    {
        return URL::temporarySignedRoute('client.expense-claim-photo', now()->addHour(), ['photo' => $photo->id]);
    }
}
