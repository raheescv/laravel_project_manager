<?php

namespace App\Actions\V1\Parent;

use App\Actions\Student\Guardian\SyncAction;
use App\Http\Requests\V1\Parent\LoginRequest;
use App\Models\Guardian;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * A parent signs in with the mobile number the school has for them (or their
 * email) and the password they chose from the invite link.
 */
class LoginAction
{
    public function execute(LoginRequest $request): array
    {
        $login = trim((string) $request->validated('login'));

        $key = 'parent-login:'.$request->ip().'|'.mb_strtolower($login);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['login' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.'])->status(429);
        }

        $guardian = self::findGuardian($login);

        $passwordMatches = $guardian && $guardian->password && Hash::check((string) $request->validated('password'), $guardian->password);

        if (! $passwordMatches || ! $guardian->isActive()) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['login' => match (true) {
                $guardian && ! $guardian->password => 'You have not set a password yet. Use the link the school sent you, or tap "Forgot password".',
                // Only told with the right password: it chose it on the registration form.
                $passwordMatches && $guardian->isPendingApproval() => 'Your registration is waiting for the school office. You can sign in once they approve it.',
                default => 'The mobile number / email or password is not correct.',
            }]);
        }

        RateLimiter::clear($key);

        return (new IssueTokenAction())->execute($guardian, (bool) $request->validated('remember', true));
    }

    /**
     * The parent a sign-in name belongs to: an email when it has an @, otherwise
     * a mobile number in any spacing ("5512 3456" = "55123456"), with or without
     * Qatar's code ("+974 5512 3456", "00974…"). A number saved exactly as typed wins.
     */
    public static function findGuardian(string $login): ?Guardian
    {
        $login = trim($login);
        if (str_contains($login, '@')) {
            return Guardian::where('email', $login)->where('status', '!=', Guardian::PENDING)->first();
        }

        $mobile = SyncAction::normalizeMobile($login);
        $local = preg_replace('/^(\+974|00974|974)(?=\d{8}$)/', '', $mobile);

        return Guardian::where('mobile', $mobile)->first()
            ?? Guardian::whereIn('mobile', array_values(array_unique([$local, '+974'.$local, '974'.$local, '00974'.$local])))->orderBy('id')->first();
    }
}
