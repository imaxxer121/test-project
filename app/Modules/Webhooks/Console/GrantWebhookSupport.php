<?php

namespace App\Modules\Webhooks\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Set monitoring permissions for an existing local support user.
 */
final class GrantWebhookSupport extends Command
{
    protected $signature = 'webhooks:grant-support {email} {account=demo-account} {--retry} {--redeliver} {--archive} {--manage}';

    protected $description = 'Grant a user support access to a synthetic webhook account';

    /**
     * Set a membership for the requested account without modifying the user.
     */
    public function handle(): int
    {
        $account = $this->argument('account');
        $accounts = config('webhooks.accounts');
        $user = User::query()->whereRaw('lower(email) = ?', [Str::lower($this->argument('email'))])->first();
        if ($user === null || !array_key_exists($account, $accounts)) {
            $this->error('Choose an existing user and a configured demo account.');

            return self::FAILURE;
        }

        DB::table('webhook_support_access')->upsert(
            [
                'user_id' => $user->id,
                'account' => $account,
                'can_retry' => $this->option('retry'),
                'can_redeliver' => $this->option('redeliver'),
                'can_archive' => $this->option('archive'),
                'can_manage' => $this->option('manage'),
            ],
            ['user_id', 'account'],
            ['can_retry', 'can_redeliver', 'can_archive', 'can_manage'],
        );
        $this->info('Support access saved.');

        return self::SUCCESS;
    }
}
