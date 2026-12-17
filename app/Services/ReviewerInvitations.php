<?php

namespace App\Services;

use App\Models\EthicsReviewer;
use App\Models\User;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReviewerInvitations
{
    public const CODE_RULES = ['required', 'string', 'regex:/^[a-f0-9]{32}$/iD'];

    public function details(string $code): array
    {
        $invitation = $this->pending($code);
        abort_unless($invitation, 410, 'This invitation link has expired or has already been used.');

        return [
            'email' => $invitation->email,
            'existing_account' => $this->accountExists($invitation->email),
        ];
    }

    public function register(string $code, array $data): array
    {
        try {
            return DB::transaction(function () use ($code, $data) {
                $invitation = $this->pending($code, lock: true);
                abort_unless($invitation, 410, 'This invitation link has expired or has already been used.');
                abort_if($this->accountExists($invitation->email), 409, 'Sign in with your existing account to accept the invitation.');
                Validator::validate($data, ['phone' => ['unique:users,phone']]);

                $user = User::query()->create([
                    'name' => $data['name'],
                    'email' => $invitation->email,
                    'email_verified_at' => now(),
                    'phone' => $data['phone'],
                    'password' => Hash::make($data['password']),
                    'role' => 'client',
                ]);
                $this->complete($invitation, $user);

                return [
                    'status' => 'success',
                    'token' => $user->createToken('vue')->plainTextToken,
                    'user' => $user,
                    'has_passkeys' => false,
                ];
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Normal registration can claim the email or phone while this request is in flight.
            $invitation = $this->pending($code);
            abort_unless($invitation, 410, 'This invitation link has expired or has already been used.');
            abort_if($this->accountExists($invitation->email), 409, 'Sign in with your existing account to accept the invitation.');
            Validator::validate($data, ['phone' => ['unique:users,phone']]);

            throw $exception;
        }
    }

    public function accept(string $code, User $user, string $name): void
    {
        DB::transaction(function () use ($code, $user, $name) {
            $invitation = $this->pending($code, lock: true);
            if (! $invitation || $invitation->email !== mb_strtolower($user->email)) {
                throw ValidationException::withMessages([
                    'code' => 'This code is unavailable for your email address. Check the address or ask Busara for a new invitation.',
                ]);
            }

            $user->update(['name' => $name]);
            $this->complete($invitation, $user);
        });
    }

    private function pending(string $code, bool $lock = false): ?EthicsReviewer
    {
        return EthicsReviewer::query()
            ->where('code_hash', hash('sha256', strtolower($code)))
            ->whereNull('accepted_by')
            ->where('expires_at', '>', now())
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    private function accountExists(string $email): bool
    {
        return User::query()->whereRaw('LOWER(email) = ?', [$email])->exists();
    }

    private function complete(EthicsReviewer $invitation, User $user): void
    {
        $invitation->update(['accepted_by' => $user->id, 'code_hash' => null]);
        ShRepository::storeLog('ethics_reviewer_joined', 'Accepted independent reviewer invitation', request()->user() ? $invitation : $user);
    }
}
