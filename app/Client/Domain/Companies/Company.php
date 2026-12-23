<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * One of the companies kept in this Central: its own schema of books, its
 * staff (the logins assigned to it) and, for exactly one, the home company
 * that serves the public site and the buyer portal.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $schema
 * @property ?string $storage_root
 * @property ?string $logo_path
 * @property int $sort
 * @property bool $is_active
 * @property bool $is_home
 */
final class Company extends Model
{
    protected $table = 'shared.companies';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_home' => 'boolean', 'sort' => 'integer'];
    }

    public static function home(): self
    {
        return self::query()->where('is_home', true)->firstOrFail();
    }

    public static function bySlug(string $slug): ?self
    {
        return self::query()->where('slug', $slug)->first();
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'shared.company_user')->withPivot('created_at', 'created_by');
    }

    public function hasUser(User|int $user): bool
    {
        return $this->users()->whereKey($user instanceof User ? $user->getKey() : $user)->exists();
    }
}
