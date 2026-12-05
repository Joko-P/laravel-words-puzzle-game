<?php

namespace App\Auth;

use App\Services\UserStore;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Contracts\Hashing\Hasher;

/**
 * Penyedia akun untuk login Laravel (Auth::attempt, "ingat saya"), membaca dari UserStore (file JSON).
 * Didaftarkan di AppServiceProvider sebagai driver "json-users" dan dipakai di config/auth.php.
 */
class JsonUserProvider implements UserProvider
{
    public function __construct(private Hasher $hasher)
    {
    }

    public function retrieveById($identifier)
    {
        $user = UserStore::find($identifier);

        return $user !== null ? new JsonUser($user) : null;
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token)
    {
        $user = UserStore::find($identifier);
        $saved = $user['rememberToken'] ?? null;

        if (!is_string($saved) || $saved === '' || !is_string($token) || !hash_equals($saved, $token)) {
            return null;
        }

        return new JsonUser($user);
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token)
    {
        $user->setRememberToken($token);
        UserStore::mutate($user->getAuthIdentifier(), function (array &$data) use ($token) {
            $data['rememberToken'] = $token;
        });
    }

    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials)
    {
        $username = $credentials['username'] ?? null;
        if (!is_string($username) || !UserStore::isValidUsername($username)) {
            return null;
        }

        $user = UserStore::findByUsername($username);

        return $user !== null ? new JsonUser($user) : null;
    }

    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials)
    {
        $password = $credentials['password'] ?? null;
        $hash = $user->getAuthPassword();

        return is_string($password) && $hash !== '' && $this->hasher->check($password, $hash);
    }

    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false)
    {
        if (!$force && !$this->hasher->needsRehash($user->getAuthPassword())) {
            return;
        }

        $hash = $this->hasher->make($credentials['password']);
        UserStore::mutate($user->getAuthIdentifier(), function (array &$data) use ($hash) {
            $data['passwordHash'] = $hash;
        });
        if ($user instanceof JsonUser) {
            $user->attributes['passwordHash'] = $hash;
        }
    }
}
