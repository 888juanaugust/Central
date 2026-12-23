<?php

declare(strict_types=1);

namespace App\Client\Filament\Resources\Companies\Pages;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyCreator;
use App\Client\Filament\Resources\Companies\CompanyResource;
use App\Domain\Setup\InstallOptions;
use App\Models\User;
use App\Modules\ModuleRegistry;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Support\Carbon;

/** The Companies screen: the list, a new company in a slide-over, each company's details and staff. */
class ManageCompanies extends ManageRecords
{
    protected static string $resource = CompanyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('New company'))->slideOver()
                ->modalDescription(__('The company gets books of its own, set up as a first install sets them up: its details, the base currency, the modules, the defaults and Central\'s access groups. It takes a little while.'))
                ->schema([
                    TextInput::make('name')->label(__('fields.name'))->required()->maxLength(255),
                    TextInput::make('slug')->label(__('Short name'))->required()->maxLength(31)->regex(CompanyCreator::SLUG)
                        ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (Company::query()->where('slug', (string) $value)->exists()) {
                                $fail(__('A company with the short name :slug exists already.', ['slug' => (string) $value]));
                            }
                        })
                        ->helperText(__('2 to 31 lower-case letters and digits, starting with a letter. Fixed once created.')),
                    TextInput::make('tax_id')->label(__('NPWP'))->maxLength(30),
                    Select::make('fiscal_year_start')->label(__('Fiscal year starts in'))->native(false)->required()->default(1)
                        ->options(collect(range(1, 12))->mapWithKeys(fn (int $month): array => [$month => Carbon::create(2000, $month)->translatedFormat('F')])->all()),
                    CheckboxList::make('modules')->label(__('Optional modules'))
                        ->options(fn (): array => self::switchableModules())
                        ->default(fn (): array => self::modulesOnHere())->columns(2),
                ])
                ->using(fn (array $data) => app(CompanyCreator::class)->create((string) $data['slug'], new InstallOptions(
                    company: (string) $data['name'],
                    taxId: filled($data['tax_id'] ?? null) ? (string) $data['tax_id'] : null,
                    fiscalYearStart: (int) $data['fiscal_year_start'],
                    adminName: (string) auth()->user()?->name,
                    adminEmail: (string) auth()->user()?->email,
                    enable: array_values((array) ($data['modules'] ?? [])),
                    disable: array_values(array_diff(array_keys(self::switchableModules()), (array) ($data['modules'] ?? []))),
                ), auth()->user() instanceof User ? auth()->user() : null)),
        ];
    }

    /** @return array<string, string> module key → what it switches on */
    private static function switchableModules(): array
    {
        $modules = [];
        foreach (app(ModuleRegistry::class)->switchable() as $module) {
            $modules[$module::key()] = (string) ($module::feature()?->label() ?? $module::key());
        }

        return $modules;
    }

    /** @return list<string> the optional modules on in the company open now */
    private static function modulesOnHere(): array
    {
        return array_values(array_map(fn (string $module): string => $module::key(), array_filter(app(ModuleRegistry::class)->switchable(), fn (string $module): bool => app(ModuleRegistry::class)->isEnabled($module::key()))));
    }
}
