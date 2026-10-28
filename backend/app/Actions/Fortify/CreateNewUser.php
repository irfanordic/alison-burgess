<?php

namespace App\Actions\Fortify;

use App\Enums\Role;
use App\Models\Firm;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Sign-up creates the user, their firm, and an Owner membership — all or nothing.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'firm_name' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($input) {
            $firm = Firm::create(['name' => $input['firm_name']]);

            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => Hash::make($input['password']),
                'current_firm_id' => $firm->id,
            ]);

            $firm->memberships()->create([
                'user_id' => $user->id,
                'role' => Role::Owner,
            ]);

            Audit::record('firm.created', $firm, after: ['name' => $firm->name], actor: $user);
            Audit::record('user.registered', $user, after: ['email' => $user->email], actor: $user);

            return $user;
        });
    }
}
