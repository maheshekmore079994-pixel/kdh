<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * A non-login user that owns automatic financial entries (gateway webhooks, reconciliation) so every payment,
 * invoice and audit row still names an actor. It is inactive, has no permissions and cannot sign in.
 */
final class SystemActor
{
    public const EMAIL = 'system+razorpay@kdh.local';

    public static function razorpay(): User
    {
        return User::query()->firstOrCreate(['email' => self::EMAIL], [
            'name' => 'Razorpay (automatic)',
            'password' => Str::random(64),
            'role' => Role::Operator,
            'permissions' => [],
            'is_active' => false,
        ]);
    }

    /**
     * Run a callback with the system user as the authenticated actor for this request only (no session login),
     * restoring whoever was signed in afterwards.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function runAs(User $actor, callable $callback): mixed
    {
        $guard = Auth::guard();
        $previous = $guard->user();
        $guard->setUser($actor);

        try {
            return $callback();
        } finally {
            if ($previous instanceof User) {
                $guard->setUser($previous);
            } else {
                $guard->forgetUser();
            }
        }
    }
}
