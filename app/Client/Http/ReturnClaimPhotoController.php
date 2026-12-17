<?php

declare(strict_types=1);

namespace App\Client\Http;

use App\Client\Models\ReturnClaim;
use App\Client\Models\ReturnClaimPhoto;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A photo a buyer sent with a return claim, from the private disk: to staff
 * signed in with the view right on Return Claims who may see that claim, and
 * only through a signed link the claim's page hands out.
 */
class ReturnClaimPhotoController
{
    public function __invoke(Request $request, HakAkses $access, ReturnClaimPhoto $photo): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $access->allows($user, CentralScreen::ReturnClaims, Hak::View), 403);
        abort_unless(ReturnClaim::query()->visibleTo($user)->whereKey($photo->return_claim_id)->exists(), 404);

        $disk = Storage::disk(ReturnClaimPhoto::DISK);
        abort_unless($disk->exists($photo->path), 404);
        $type = $disk->mimeType($photo->path);
        abort_unless(in_array($type, ReturnClaimPhoto::TYPES, true), 404);

        return $disk->response($photo->path, $photo->original_name, [
            'Content-Type' => $type,
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public static function url(ReturnClaimPhoto $photo): string
    {
        return URL::temporarySignedRoute('client.return-claim-photo', now()->addHour(), ['photo' => $photo->id]);
    }
}
