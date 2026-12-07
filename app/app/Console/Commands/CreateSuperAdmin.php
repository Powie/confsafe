<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('confsafe:create-super-admin {--name= : Display name} {--email= : Login email address} {--password-stdin : Read the password from standard input (for automation)}')]
#[Description('Create the initial super admin account')]
class CreateSuperAdmin extends Command
{
    public function handle(): int
    {
        $name = $this->option('name') ?: text('Name', required: true);
        $email = $this->option('email') ?: text('Email', required: true);

        if ($this->option('password-stdin')) {
            // Never accept the password as an argument: it would be visible in the process list.
            $password = $confirmation = rtrim((string) fgets(STDIN), "\r\n");
        } else {
            $password = password('Password (min. 16 characters)', required: true);
            $confirmation = password('Confirm password', required: true);
        }

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'confirmed', Password::defaults()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'role' => UserRole::SuperAdmin,
            'is_active' => true,
        ]);

        $this->info("Super admin {$user->email} created.");

        return self::SUCCESS;
    }
}
