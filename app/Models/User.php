<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Exceptions\LastAdminException;
use App\Models\Concerns\Audited;
use App\Support\Locale;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'locale', 'password', 'is_admin', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use Audited, HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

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
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * The guard against locking everybody out: the last active administrator cannot be demoted,
     * deactivated or deleted, whatever the way (admin page, command, console).
     */
    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            $wasActiveAdmin = (bool) $user->getOriginal('is_admin') && (bool) $user->getOriginal('is_active');

            if ($wasActiveAdmin && ! $user->isActiveAdmin() && ! $user->otherActiveAdminExists()) {
                throw new LastAdminException;
            }
        });

        static::deleting(function (User $user): void {
            if ($user->isActiveAdmin() && ! $user->otherActiveAdminExists()) {
                throw new LastAdminException;
            }
        });
    }

    public function auditLabel(): string
    {
        return $this->email;
    }

    /**
     * @return list<string>
     */
    public function auditIgnoredAttributes(): array
    {
        return ['remember_token'];
    }

    public function hasTwoFactorEnabled(): bool
    {
        return filled($this->app_authentication_secret);
    }

    /**
     * Forgets the authenticator app and the recovery codes (lost phone): the next sign-in asks to set them up again
     * when two-factor authentication is required.
     */
    public function resetTwoFactor(): void
    {
        $this->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save();
    }

    /**
     * The language of the admin and of the e-mails sent to this user: the chosen one, the default until then.
     */
    public function preferredLocale(): string
    {
        return Locale::resolve($this->locale);
    }

    public function isAdmin(): bool
    {
        return $this->is_admin === true;
    }

    public function isActiveAdmin(): bool
    {
        return $this->is_admin === true && $this->is_active === true;
    }

    public function otherActiveAdminExists(): bool
    {
        return static::query()->whereKeyNot($this->getKey())->where('is_admin', true)->where('is_active', true)->exists();
    }

    public function displays(): HasMany
    {
        return $this->hasMany(Display::class);
    }

    /**
     * A deactivated account is refused at login and loses its open sessions on the next request.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active === true;
    }
}
