<?php

namespace App\Modules\Webhooks;

use App\Models\User;
use App\Modules\Webhooks\Console\GrantWebhookSupport;
use App\Modules\Webhooks\Console\SendDemoWebhooks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Register the account permissions and local demo commands.
 */
final class WebhookServiceProvider extends ServiceProvider
{
    /**
     * Bind access checks to an authenticated user and an explicit account.
     */
    public function boot(): void
    {
        Gate::define('monitor-webhooks', fn (User $user, string $account): bool => $this->hasAccess($user, $account));
        foreach (['retry', 'redeliver', 'archive', 'manage'] as $action) {
            Gate::define($action.'-webhooks', fn (User $user, string $account): bool => $this->hasAccess($user, $account, 'can_'.$action));
        }

        $this->commands([GrantWebhookSupport::class, SendDemoWebhooks::class]);
    }

    /**
     * Resolve a support membership independently of login or user-supplied filters.
     */
    private function hasAccess(User $user, string $account, ?string $permission = null): bool
    {
        return DB::table('webhook_support_access')
            ->where('user_id', $user->id)
            ->where('account', $account)
            ->when($permission, fn ($query) => $query->where($permission, true))
            ->exists();
    }
}
