<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use App\Client\Domain\Companies\Console\AdoptCompanies;
use App\Client\Domain\Companies\Console\CreateCompany;
use App\Client\Domain\Companies\Console\EachCompany;
use App\Client\Domain\Companies\Console\MigrateCompanies;
use App\Client\Domain\Companies\Console\ShareCustomers;
use App\Client\Domain\Companies\Console\WipeCompanies;
use App\Client\Domain\Credit\CompaniesCreditScope;
use App\Client\Domain\Customers\CustomerMirror;
use App\Client\Domain\Customers\TermsMirror;
use App\Domain\Access\UserListScope;
use App\Domain\Printing\PrintLinkScope;
use App\Domain\Sales\CreditScope;
use App\Domain\Setup\Contracts\InstallTarget;
use App\Models\User;
use App\Modules\ModuleSchedule;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Console\Application as ConsoleApplication;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Console\Kernel as ConsoleKernelContract;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Connection;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Livewire\ComponentHookRegistry;
use Livewire\Livewire;

/**
 * Several companies in one database (docs/superpowers/specs/2026-12-23-several-companies-design.md):
 * the connection that can change schemas, the migrator that knows which
 * migrations build which schema, and `migrate` and `db:wipe` for both.
 */
final class CompaniesServiceProvider extends ServiceProvider
{
    public const SHARED_PUBLIC = 'shared-public';

    private const SHARED_PUBLIC_DISK = 'filesystems.disks.'.self::SHARED_PUBLIC;

    public function register(): void
    {
        Connection::resolverFor('pgsql', fn ($pdo, string $database, string $prefix, array $config) => new CentralPostgresConnection($pdo, $database, $prefix, $config));

        $this->app->extend('migrator', fn ($migrator, $app) => new CompanyMigrator($app['migration.repository'], $app['db'], $app['files'], $app['events']));
        $this->app->extend(MigrateCommand::class, fn ($command, $app) => new MigrateCompanies($app['migrator'], $app[Dispatcher::class]));
        $this->app->extend(WipeCommand::class, fn () => new WipeCompanies);
        $this->app->singleton(CompanyContext::class);
        $this->app->singleton(ConsoleCompany::class);
        $this->app->singleton(QueueCompany::class);
        $this->app->bind(ModuleSchedule::class, CompanySchedule::class);
        $this->app->bind(InstallTarget::class, CompanyInstallTarget::class);
        $this->app->bind(UserListScope::class, CompanyUserScope::class);
        $this->app->bind(CreditScope::class, CompaniesCreditScope::class);
        $this->app->bind(PrintLinkScope::class, CompanyPrintLinks::class);
        // A component hook joins before Livewire boots: its registry wires only the hooks it knows by then.
        ComponentHookRegistry::register(CompanyMemo::class);

        // A file uploaded on a form waits on one disk for every company, whichever company its save opens.
        config()->set('filesystems.disks.livewire-tmp', ['driver' => 'local', 'root' => storage_path('app/livewire-tmp'), 'throw' => false]);
        if (config('livewire.temporary_file_upload.disk') === null) {
            config()->set('livewire.temporary_file_upload.disk', 'livewire-tmp');
        }
        // The forms take 20 MB at most; Livewire's own limit is 12 MB, and PHP's is set in public/.user.ini.
        if (config('livewire.temporary_file_upload.rules') === null) {
            config()->set('livewire.temporary_file_upload.rules', ['required', 'file', 'max:20480']);
        }

        // What belongs to no one company (each company's logo on the choice page): the public disk's own root.
        config()->set(self::SHARED_PUBLIC_DISK, config('filesystems.disks.public'));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(SharedSchema::path());
        if ($this->app->runningInConsole()) {
            $this->commands([AdoptCompanies::class, CreateCompany::class, EachCompany::class, ShareCustomers::class]);
        }

        // Every command takes --in-company; one started from the shell opens it, or the home company. The
        // command events also fire for Artisan::call(), so a command called from code is heard too.
        $kernel = $this->app->make(ConsoleKernelContract::class);
        if ($kernel instanceof ConsoleKernel) {
            $kernel->rerouteSymfonyCommandEvents();
        }
        ConsoleApplication::starting(fn ($artisan) => $artisan->getDefinition()->addOption(ConsoleCompany::option()));
        Event::listen(CommandStarting::class, fn (CommandStarting $event) => $this->app->make(ConsoleCompany::class)->starting($event));

        // A login made while a company is open (the Users screen, a seeder, an import) works in that company.
        User::created(function (User $user): void {
            $open = $this->app->make(CompanyContext::class)->current();
            if ($open !== null) {
                DB::table('shared.company_user')->insertOrIgnore(['company_id' => $open->id, 'user_id' => $user->getKey(), 'created_by' => auth('web')->id(), 'created_at' => now()]);
            }
        });

        // A customer is one record in every company.
        CustomerMirror::listen();
        TermsMirror::listen();

        // One company at a time per browser: a page of another company runs nothing and reloads.
        Livewire::listen('request', function (array $components): void {
            CompanyMemo::refuseStale($components);
        });

        // The staff topbar names the open company, where there are several.
        FilamentView::registerRenderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, function (): string|View {
            $open = $this->app->make(CompanyContext::class)->current();
            if ($open === null || Filament::getCurrentPanel()?->getId() !== 'admin' || Company::query()->where('is_active', true)->count() < 2) {
                return '';
            }

            return view('client.companies.company-name', ['name' => $open->name]);
        });

        // A queued job runs in the company that queued it.
        Queue::createPayloadUsing(fn () => $this->app->make(QueueCompany::class)->payload());
        Event::listen(JobProcessing::class, fn (JobProcessing $event) => $this->app->make(QueueCompany::class)->starting($event->job));
        Event::listen([JobProcessed::class, JobExceptionOccurred::class, JobFailed::class], fn ($event) => $this->app->make(QueueCompany::class)->ended($event->job));
    }
}
