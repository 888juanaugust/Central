<?php

declare(strict_types=1);

namespace App\Client\Filament\Resources\Companies;

use App\Client\Domain\Companies\CompaniesServiceProvider;
use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Companies\CompanyStaff;
use App\Client\Filament\Resources\Companies\Pages\ManageCompanies;
use App\Client\Screens\CentralScreen;
use App\Domain\Audit\Auditor;
use App\Filament\Support\ErpResource;
use App\Models\User;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Companies (Central, the Owner's): every company kept in this Central, each
 * with books of its own. Create a company (it is set up as a first install
 * sets one up), change its name, logo and whether it is open for work, and
 * choose the staff who may enter it. Administrator only.
 */
class CompanyResource extends ErpResource
{
    protected static ?string $model = Company::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $modelLabel = 'Company';

    protected static ?string $recordTitleAttribute = 'name';

    public static function menuKey(): CentralScreen
    {
        return CentralScreen::Companies;
    }

    /** The Owner's alone, whatever the access groups say. */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        if (! auth()->user()?->isAdministrator()) {
            return Response::deny();
        }

        return parent::getAuthorizationResponse($action, $record);
    }

    /** Companies live in the shared schema: no branch limits them. */
    public static function getEloquentQuery(): Builder
    {
        return Company::query()->withCount('users');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make(static::getModelLabel())->tabs([
                Tab::make(__('Company'))->icon(Heroicon::OutlinedBuildingOffice2)->schema([
                    TextInput::make('name')->label(__('fields.name'))->required()->maxLength(255),
                    TextInput::make('slug')->label(__('Short name'))->disabled()->dehydrated(false)
                        ->helperText(__('Fixed once the company is created: its schema and its folders carry it.')),
                    FileUpload::make('logo_path')->label(__('Logo'))->image()->disk(CompaniesServiceProvider::SHARED_PUBLIC)->directory('company-logos')->visibility('public')->maxSize(1024),
                    Toggle::make('is_active')->label(__('Open for work'))
                        ->helperText(__('A company switched off is not offered on the choice page; its books stay.'))
                        ->disabled(fn (?Company $record): bool => (bool) $record?->is_home),
                ]),
                Tab::make(__('Staff'))->icon(Heroicon::OutlinedUsers)->schema([
                    CheckboxList::make('staff')->label(__('Logins that may enter this company'))
                        ->options(fn (): array => app(CompanyStaff::class)->candidates()->mapWithKeys(fn (User $user): array => [$user->id => $user->name])->all())
                        ->descriptions(fn (?Company $record): array => self::staffDescriptions($record))
                        ->helperText(__('An administrator enters every company and stays on this list. Access groups, branches and warehouses are set on the Users screen of each company.'))
                        ->searchable()->bulkToggleable()->columns(2),
                ]),
            ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('logo_path')->label(__('Logo'))->disk(CompaniesServiceProvider::SHARED_PUBLIC)->square()->imageHeight(28),
                TextColumn::make('name')->label(__('fields.name'))->weight('medium')->searchable()
                    ->description(fn (Company $record): ?string => $record->is_home ? __('Home company: the public site and the buyer portal') : null),
                TextColumn::make('slug')->label(__('Short name'))->fontFamily('mono'),
                TextColumn::make('users_count')->label(__('Staff'))->alignEnd(),
                IconColumn::make('is_active')->label(__('Open for work'))->boolean(),
            ])
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('is_home')->orderBy('sort')->orderBy('name'))
            ->paginated(false)
            ->recordActions([
                EditAction::make()->slideOver()
                    ->fillForm(fn (Company $record): array => [...$record->attributesToArray(), 'staff' => array_values(array_intersect(app(CompanyStaff::class)->assignedIds($record), self::candidateIds()))])
                    ->using(fn (Company $record, array $data): Company => self::save($record, $data)),
            ]);
    }

    /** @param array<string, mixed> $data */
    private static function save(Company $company, array $data): Company
    {
        /** @var User $by */
        $by = auth()->user();

        return DB::transaction(function () use ($company, $data, $by): Company {
            $company->fill([
                'name' => (string) $data['name'],
                'logo_path' => $data['logo_path'] ?? null,
                'is_active' => $company->is_home ? true : (bool) ($data['is_active'] ?? $company->is_active),
            ]);
            $changes = $company->getDirty();
            $before = array_intersect_key($company->getOriginal(), $changes);
            $company->save();
            if ($changes !== []) {
                app(CompanyContext::class)->run($company, fn () => Auditor::log('company_changed', null, $company->name, ['before' => $before, 'after' => $changes], userId: $by->getKey()));
            }
            app(CompanyStaff::class)->sync($company, array_map('intval', (array) ($data['staff'] ?? [])), $by, self::candidateIds());

            return $company;
        });
    }

    /** @return list<int> the logins the Staff tab offers */
    private static function candidateIds(): array
    {
        return app(CompanyStaff::class)->candidates()->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /** @return array<int, string> login id → its email and its access groups in the company */
    private static function staffDescriptions(?Company $company): array
    {
        $users = app(CompanyStaff::class)->candidates();
        $groups = $company === null ? collect() : app(CompanyContext::class)->run($company, fn () => DB::table('access_group_users')
            ->join('access_groups', 'access_groups.id', '=', 'access_group_users.access_group_id')
            ->whereIn('access_group_users.user_id', $users->pluck('id'))
            ->orderBy('access_groups.name')
            ->get(['access_group_users.user_id', 'access_groups.name'])
            ->groupBy('user_id'));

        return $users->mapWithKeys(fn (User $user): array => [$user->id => collect([
            $user->email,
            $user->isAdministrator() ? __('Administrator') : $groups->get($user->id)?->pluck('name')->implode(', '),
        ])->filter()->implode(' · ')])->all();
    }

    public static function getPages(): array
    {
        return ['index' => ManageCompanies::route('/')];
    }
}
