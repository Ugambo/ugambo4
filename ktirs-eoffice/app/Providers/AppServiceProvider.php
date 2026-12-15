<?php

namespace App\Providers;

use App\Listeners\LogAuthenticationEvents;
use App\Models\Setting;
use App\Models\User;
use App\Support\Password as PasswordPolicy;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Password::defaults(fn () => PasswordPolicy::rule());

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        Paginator::defaultView('pagination::tailwind');

        // @jsv($value): a value as a plain JSON literal inside an Alpine attribute.
        // Laravel's @js() writes JSON.parse('…') for arrays, which the CSP build of
        // Alpine cannot run (no globals), so Alpine attributes use this instead.
        Blade::directive('jsv', fn (string $expression) => '<?php echo e(json_encode('.$expression.', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_THROW_ON_ERROR)); ?>');

        // Idle timeout set by the admin (Laravel's session lifetime is an idle timeout:
        // every request pushes the expiry forward).
        try {
            config(['session.lifetime' => (int) Setting::get('session_idle_minutes', config('session.lifetime'))]);
        } catch (\Throwable) {
            // Database not ready yet (fresh install): keep the .env value
        }

        User::saving(function (User $user) {
            if ($user->isDirty('password')) {
                $user->password_changed_at = now();
            }
        });

        Event::listen(Login::class, [LogAuthenticationEvents::class, 'login']);
        Event::listen(Logout::class, [LogAuthenticationEvents::class, 'logout']);
        Event::listen(Failed::class, [LogAuthenticationEvents::class, 'failed']);
        Event::listen(Lockout::class, [LogAuthenticationEvents::class, 'lockout']);
        Event::listen(PasswordReset::class, [LogAuthenticationEvents::class, 'passwordReset']);
    }
}
