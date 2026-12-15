<?php

namespace App\Modules\Auth;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Console\Question\Question;

final class SetPassword extends Command
{
    protected $signature = 'auth:password:set {email} {--name= : Create an account with this name if the email is new}';

    protected $description = 'Set a FleetSoft account password using hidden input';

    /**
     * Store a password through Laravel's hashed cast and revoke existing sessions atomically.
     */
    public function handle(AuthSessions $sessions): int
    {
        if (!$this->input->isInteractive()) {
            $this->error('Run this command in an interactive terminal to enter the password.');

            return self::FAILURE;
        }

        $input = Validator::make([
            'email' => trim((string) $this->argument('email')),
            'name' => trim((string) $this->option('name')),
        ], [
            'email' => ['required', 'email', 'max:255'],
            'name' => ['string', 'max:255'],
        ])->validate();

        if ($input['name'] === '' && !User::query()->where('email', $input['email'])->exists()) {
            $this->error('The account does not exist. Provide --name to create it.');

            return self::FAILURE;
        }

        $password = $this->askPassword('Password');

        if ($password === null || mb_strlen($password) < 15 || strlen($password) > 72 || str_contains($password, "\0")) {
            $this->error('Use a password of at least 15 characters and at most 72 bytes, without NUL bytes.');

            return self::FAILURE;
        }

        if (!hash_equals($password, $this->askPassword('Confirm password') ?? '')) {
            $this->error('Passwords do not match.');

            return self::FAILURE;
        }

        try {
            $updated = DB::transaction(function () use ($input, $password, $sessions): bool {
                $user = User::query()->where('email', $input['email'])->lockForUpdate()->first();

                if ($user === null) {
                    if ($input['name'] === '') {
                        return false;
                    }

                    User::query()->create([...$input, 'password' => $password]);

                    return true;
                }

                $user->password = $password;
                $user->save();

                $sessions->revokeForUser($user);

                return true;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $this->error('An account with that email was created concurrently. Run the command again.');

            return self::FAILURE;
        }

        if (!$updated) {
            $this->error('The account no longer exists. Provide --name to create it.');

            return self::FAILURE;
        }

        $this->info('Password saved.');

        return self::SUCCESS;
    }

    /**
     * Read a password without echoing or trimming it.
     */
    private function askPassword(string $label): ?string
    {
        $question = new Question($label)
            ->setHidden(true)
            ->setHiddenFallback(false)
            ->setTrimmable(false);

        return $this->output->askQuestion($question);
    }
}
