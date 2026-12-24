<?php

declare(strict_types=1);

namespace App\Client\Portal\Shell;

use App\Client\Models\CustomerUser;
use App\Client\Portal\Filament\Pages\Home;
use App\Client\Portal\PortalPanelProvider;
use Filament\Facades\Filament;
use Filament\Resources\Pages\Page as ResourcePage;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * Where the buyer is, for the bar: the page the request is for, without the
 * home. Filament's top bar is a component of its own that does not hold the
 * page, so the page is read from the request's route. Any request that is
 * not for one of the portal's own screens has an empty trail.
 */
final class Crumb
{
    /** @return list<array{label: string, url: ?string}> the last part is the current page */
    public static function parts(): array
    {
        $buyer = auth('customer')->user();
        $route = request()->route();
        $page = $route?->getControllerClass();

        if (! $buyer instanceof CustomerUser || $page === null) {
            return [];
        }

        $panel = Filament::getPanel(PortalPanelProvider::ID);

        if (in_array($page, $panel->getPages(), true)) {
            // The home is on the bar already.
            return $page === Home::class ? [] : [self::part($page::getNavigationLabel())];
        }

        if (! is_subclass_of($page, ResourcePage::class) || ! in_array($page::getResource(), $panel->getResources(), true)) {
            return [];
        }

        $resource = $page::getResource();

        if (! is_subclass_of($page, ViewRecord::class)) {
            return [self::part($resource::getNavigationLabel())];
        }

        // Through the resource's own scoped query: another customer's document never reaches the bar.
        $key = $route->parameter('record');
        $record = $buyer->customer === null ? null : $resource::resolveRecordRouteBinding($key instanceof Model ? $key->getRouteKey() : $key);

        if ($record === null) {
            return [];
        }

        $title = $resource::getRecordTitle($record);

        return [
            self::part($resource::getNavigationLabel(), $resource::getUrl('index', panel: PortalPanelProvider::ID)),
            self::part($title instanceof Htmlable ? strip_tags($title->toHtml()) : (string) $title),
        ];
    }

    /** @return array{label: string, url: ?string} */
    private static function part(string $label, ?string $url = null): array
    {
        return ['label' => $label, 'url' => $url];
    }
}
