<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;

/** Writes every sign-in, sign-out, failure and lockout to the audit log ("auth"). */
class LogAuthenticationEvents
{
    private function props(array $extra = []): array
    {
        return array_merge([
            'ip' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 250),
        ], $extra);
    }

    public function login(Login $event): void
    {
        if ($event->user instanceof User) {
            $event->user->forceFill([
                'last_login_at' => now(),
                'last_login_ip' => request()->ip(),
            ])->saveQuietly();
        }

        activity('auth')->causedBy($event->user)->performedOn($event->user)
            ->event('login')->withProperties($this->props())->log('Signed in');
    }

    public function logout(Logout $event): void
    {
        if ($event->user) {
            activity('auth')->causedBy($event->user)->performedOn($event->user)
                ->event('logout')->withProperties($this->props())->log('Signed out');
        }
    }

    public function failed(Failed $event): void
    {
        $logger = activity('auth')->event('failed')->withProperties($this->props([
            'login' => substr((string) ($event->credentials['login'] ?? $event->credentials['email'] ?? ''), 0, 120),
            'reason' => $event->credentials['reason'] ?? 'wrong credentials',
        ]));
        if ($event->user) {
            $logger->performedOn($event->user);
        }
        $logger->log('Failed sign-in');
    }

    public function lockout(Lockout $event): void
    {
        activity('auth')->event('lockout')->withProperties($this->props([
            'login' => substr((string) $event->request->input('login'), 0, 120),
        ]))->log('Sign-in locked after repeated failures');
    }

    public function passwordReset(PasswordReset $event): void
    {
        activity('auth')->causedBy($event->user)->performedOn($event->user)
            ->event('password_reset')->withProperties($this->props())->log('Reset password by email link');
    }
}
