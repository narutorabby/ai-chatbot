<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class CreateSupportAdmin extends Command
{
    protected $signature = 'support:create-admin {email} {--name=Support}';

    protected $description = 'Create a support inbox administrator';

    public function handle(): int
    {
        $email = Str::lower(trim($this->argument('email')));
        $name = trim($this->option('name'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255 || $name === '' || mb_strlen($name) > 255) {
            $this->error('Enter a valid email and a name between 1 and 255 characters.');

            return self::FAILURE;
        }

        if (User::where('email', $email)->exists()) {
            $this->error('That email is already in use.');

            return self::FAILURE;
        }

        $password = $this->secret('Password (12 to 72 bytes)');
        if (! is_string($password) || strlen($password) < 12 || strlen($password) > 72) {
            $this->error('Use a password between 12 and 72 bytes.');

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->is_admin = true;
        $user->save();
        $this->info('Support admin created.');

        return self::SUCCESS;
    }
}
