<?php

declare(strict_types=1);

namespace App\Client\Http;

use App\Client\Models\CheckInPhoto;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Access\MenuKey;
use App\Filament\Resources\Sales\CheckIns\CheckInResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A photo of the visit on a check-in, from the private disk: to staff signed
 * in with the view right on Check-ins who may see that check-in, and only
 * through a signed link the screen hands out.
 */
class CheckInPhotoController
{
    public function __invoke(Request $request, HakAkses $access, CheckInPhoto $photo): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $access->allows($user, MenuKey::CheckIns, Hak::View), 403);
        abort_unless(CheckInResource::getEloquentQuery()->whereKey($photo->check_in_id)->exists(), 404);

        $disk = Storage::disk(CheckInPhoto::DISK);
        abort_unless($disk->exists($photo->path), 404);
        $type = $disk->mimeType($photo->path);
        abort_unless(in_array($type, CheckInPhoto::TYPES, true), 404);

        return $disk->response($photo->path, $photo->original_name, [
            'Content-Type' => $type,
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public static function url(CheckInPhoto $photo): string
    {
        return URL::temporarySignedRoute('client.check-in-photo', now()->addHour(), ['photo' => $photo->id]);
    }
}
