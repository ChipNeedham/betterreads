<?php

namespace App\Models;

use App\Services\Goodreads\GoodreadsClient;
use App\Services\Goodreads\GoodreadsException;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property string|null $goodreads_cookies
 * @property int|null $goodreads_user_id
 * @property string|null $goodreads_name
 * @property Carbon|null $goodreads_verified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'goodreads_cookies'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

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
            'two_factor_confirmed_at' => 'datetime',
            'goodreads_cookies' => 'encrypted',
            'goodreads_verified_at' => 'datetime',
        ];
    }

    /**
     * A Goodreads client signed in as this member, or a logged-out client when they have not connected.
     */
    public function goodreads(): GoodreadsClient
    {
        $client = app(GoodreadsClient::class);

        return $this->goodreads_cookies ? $client->asUser($this->goodreads_cookies) : $client;
    }

    /**
     * A Goodreads client signed in as this member. Throws when they have not connected.
     */
    public function signedInGoodreads(): GoodreadsClient
    {
        return $this->goodreads_cookies ? $this->goodreads() : throw GoodreadsException::notConnected();
    }

    /**
     * Verifies Goodreads session cookies and stores the two that sign in (at-main and ubid-main).
     */
    public function connectGoodreads(string $cookieHeader): void
    {
        preg_match_all('/(?:^|;\s*)(at-main|ubid-main)=([^;]+)/', $cookieHeader, $matches, PREG_SET_ORDER);
        $cookies = collect($matches)->map(fn (array $match) => "{$match[1]}={$match[2]}")->implode('; ');

        if (substr_count($cookies, '=') < 2) {
            throw new GoodreadsException('Paste the full cookie header; it must include at-main and ubid-main.', 422);
        }

        $viewer = app(GoodreadsClient::class)->asUser($cookies)->viewer();

        $this->forceFill([
            'goodreads_cookies' => $cookies,
            'goodreads_user_id' => $viewer['legacy_id'],
            'goodreads_name' => $viewer['name'],
            'goodreads_verified_at' => now(),
        ])->save();
    }

    public function disconnectGoodreads(): void
    {
        $this->forceFill([
            'goodreads_cookies' => null,
            'goodreads_user_id' => null,
            'goodreads_name' => null,
            'goodreads_verified_at' => null,
        ])->save();
    }

}
