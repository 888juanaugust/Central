<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Shell\Shortcuts;
use App\Models\User;
use Filament\Pages\Dashboard as BaseDashboard;

/**
 * The home: the first, pinned tab of the workspace, at /admin/dashboard. A greeting, one search,
 * the user's shortcuts, the panel's widgets (the company figures) and what waits for this user.
 */
class Dashboard extends BaseDashboard
{
    protected static string $routePath = 'dashboard';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.shell.home';

    /** The page draws its own heading, the greeting. */
    public function getHeading(): string
    {
        return '';
    }

    protected function getViewData(): array
    {
        /** @var User $user */
        $user = auth()->user();

        return [
            'greeting' => self::greeting((string) $user->name),
            'shortcuts' => Shortcuts::forUser($user),
        ];
    }

    /** By the first word of the name; a blank name is greeted without one. */
    private static function greeting(string $name): string
    {
        $first = preg_split('/\s+/u', trim($name))[0] ?? '';

        return $first === '' ? __('Welcome') : __('Welcome, :name', ['name' => $first]);
    }
}
