<?php

namespace App\Modules\Auth\Telegram;

use App\Models\User;
use App\Modules\Auth\AuthChannel;
use App\Modules\Auth\AuthIdentity;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use LogicException;

final class LinkTelegramIdentity extends Command
{
    protected $signature = 'auth:telegram:link {email} {telegram-id} {--name= : Create a passwordless account with this name if the email is new}';

    protected $description = 'Link a FleetSoft account to a trusted Telegram user ID';

    /**
     * Link an existing or newly provisioned account to one Telegram ID.
     */
    public function handle(): int
    {
        $input = Validator::make([
            'email' => $this->argument('email'),
            'telegram_id' => $this->argument('telegram-id'),
            'name' => $this->option('name'),
        ], [
            'email' => ['required', 'email', 'max:255'],
            'telegram_id' => ['required', 'regex:/\A[1-9][0-9]{0,15}\z/', 'integer', 'max:4503599627370495'],
            'name' => ['nullable', 'string', 'max:255'],
        ])->validate();

        try {
            DB::transaction(function () use ($input): void {
                $user = User::query()->where('email', $input['email'])->first();

                if ($user === null) {
                    if (!isset($input['name']) || trim($input['name']) === '') {
                        throw new LogicException('The account does not exist. Provide --name to create it.');
                    }

                    $user = User::query()->create(['email' => $input['email'], 'name' => $input['name']]);
                }

                $identity = AuthIdentity::query()->firstOrCreate(
                    ['user_id' => $user->getKey(), 'channel' => AuthChannel::Telegram->value],
                    ['external_id' => $input['telegram_id']],
                );

                if ($identity->external_id !== $input['telegram_id']) {
                    throw new LogicException('The account already has a different Telegram identity.');
                }
            }, 3);
        } catch (LogicException $failure) {
            $this->error($failure->getMessage());

            return self::FAILURE;
        } catch (UniqueConstraintViolationException) {
            $this->error('The Telegram ID or account is already in use.');

            return self::FAILURE;
        }

        $this->info('Telegram identity linked.');

        return self::SUCCESS;
    }
}
