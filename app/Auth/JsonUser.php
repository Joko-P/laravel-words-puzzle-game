<?php

namespace App\Auth;

use App\Services\UserStore;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Akun yang sedang login (dari UserStore, bukan Eloquent). Data lengkapnya ada di $attributes,
 * tapi hash password jangan pernah dikirim ke browser.
 */
class JsonUser implements Authenticatable
{
    public function __construct(public array $attributes)
    {
    }

    public function id(): string
    {
        return (string) $this->attributes['id'];
    }

    public function username(): string
    {
        return (string) ($this->attributes['username'] ?? '');
    }

    public function displayName(): string
    {
        return (string) ($this->attributes['displayName'] ?? $this->username());
    }

    public function isAdmin(): bool
    {
        return UserStore::isAdmin($this->attributes);
    }

    public function getAuthIdentifierName()
    {
        return 'id';
    }

    public function getAuthIdentifier()
    {
        return $this->id();
    }

    public function getAuthPasswordName()
    {
        return 'passwordHash';
    }

    public function getAuthPassword()
    {
        return (string) ($this->attributes['passwordHash'] ?? '');
    }

    public function getRememberToken()
    {
        return $this->attributes['rememberToken'] ?? null;
    }

    public function setRememberToken($value)
    {
        $this->attributes['rememberToken'] = $value;
    }

    public function getRememberTokenName()
    {
        return 'rememberToken';
    }
}
