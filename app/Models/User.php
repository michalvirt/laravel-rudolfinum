<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\ColorScheme;
use App\Enums\Locale;
use App\Enums\Permission;
use App\Enums\PermissionGroupName;
use App\Enums\PlanCalendarEventsFilter;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property string $id
 * @property string $name
 * @property string $surname
 * @property string $email
 * @property string|null $phone
 * @property ColorScheme $color_scheme The theme the user gets after every login
 * @property Locale $locale The language of the user
 * @property bool $is_enabled Whether the account can sign in
 * @property string|null $permission_group_id
 * @property Collection<int, Permission>|null $permissions Permissions granted to the user on top of the group's
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read PermissionGroup|null $permissionGroup
 */
#[Fillable(['name', 'surname', 'email', 'phone', 'color_scheme', 'locale', 'password', 'permission_group_id', 'permissions'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    /**
     * The default values of the attributes of a new user.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'permissions' => '[]',
        'color_scheme' => 'light',
        'locale' => 'cs',
        'is_enabled' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'permissions' => AsEnumCollection::of(Permission::class),
            'color_scheme' => ColorScheme::class,
            'locale' => Locale::class,
            'is_enabled' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<PermissionGroup, $this>
     */
    public function permissionGroup(): BelongsTo
    {
        return $this->belongsTo(PermissionGroup::class);
    }

    /**
     * The days the user has time and can go to work.
     *
     * @return HasMany<PlanAvailability, $this>
     */
    public function planAvailabilities(): HasMany
    {
        return $this->hasMany(PlanAvailability::class);
    }

    /**
     * The plan events whose accepted change of the original text the user confirmed.
     *
     * @return BelongsToMany<PlanEvent, $this>
     */
    public function planEventChangeAcknowledgements(): BelongsToMany
    {
        return $this->belongsToMany(PlanEvent::class, 'plan_event_change_acknowledgements')->withTimestamps();
    }

    /**
     * The name and the surname of the user.
     */
    public function fullName(): string
    {
        return "{$this->name} {$this->surname}";
    }

    /**
     * Determine whether the user or the user's permission group grants the given permission.
     */
    public function hasPermission(Permission $permission): bool
    {
        return $this->permissions?->contains($permission)
            || ($this->permissionGroup?->grants($permission) ?? false);
    }

    /**
     * The locale Laravel uses for mail and notifications sent to the user.
     */
    public function preferredLocale(): string
    {
        return $this->locale->value;
    }

    /**
     * The theme in use: the light or dark choice of the toggle kept in the session, or the saved color scheme.
     *
     * A value in the session that is not light or dark is ignored.
     */
    public function activeColorScheme(): ColorScheme
    {
        $chosen = session(ColorScheme::SESSION_KEY);
        $chosen = is_string($chosen) ? ColorScheme::tryFrom($chosen) : null;

        return $chosen !== null && in_array($chosen, ColorScheme::toggleable(), true) ? $chosen : $this->color_scheme;
    }

    /**
     * The events the plan calendar view shows to the user: the choice kept in the session, or the default of the group.
     *
     * A value in the session that is not a filter any more is ignored.
     */
    public function planCalendarEventsFilter(): PlanCalendarEventsFilter
    {
        $chosen = session(PlanCalendarEventsFilter::SESSION_KEY);

        return (is_string($chosen) ? PlanCalendarEventsFilter::tryFrom($chosen) : null)
            ?? $this->defaultPlanCalendarEventsFilter();
    }

    /**
     * The events the plan calendar view shows to the user until the user chooses: all events to administrators and
     * planners, the events of the user to everybody else, also to users without a permission group.
     */
    public function defaultPlanCalendarEventsFilter(): PlanCalendarEventsFilter
    {
        $group = $this->permissionGroup === null ? null : PermissionGroupName::tryFrom($this->permissionGroup->name);

        return match ($group) {
            PermissionGroupName::Administrators, PermissionGroupName::Planners => PlanCalendarEventsFilter::All,
            default => PlanCalendarEventsFilter::Mine,
        };
    }

    /**
     * Get the values of every permission granted to the user, directly or by the permission group.
     *
     * @return list<string>
     */
    public function permissionValues(): array
    {
        $permissions = [
            ...($this->permissionGroup?->permissions->all() ?? []),
            ...($this->permissions?->all() ?? []),
        ];

        return array_values(array_unique(array_map(
            fn (Permission $permission): string => $permission->value,
            $permissions,
        )));
    }
}
