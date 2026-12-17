<?php

namespace App\Streams\Ethics;

use App\Models\EthicsReviewer;
use App\Models\User;
use App\Services\Notifier;
use App\Services\ReviewerInvitations;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

#[Permission('ethics')]
class ReviewersStream extends Stream
{
    #[Permission('ethics.manage')]
    public function directory(): Response
    {
        if (! in_array(request()->input('order_by'), ['email', 'created_at', 'expires_at'], true)) {
            request()->merge(['order_by' => 'email']);
        }

        return EthicsReviewer::query()->with('account:id,name')
            ->select(['id', 'email', 'accepted_by', 'expires_at', 'created_at'])
            ->tableResponse(['email']);
    }

    #[Permission('ethics.manage')]
    public function invite(): array
    {
        $data = Validator::validate(request()->all(), ['email' => ['required', 'email', 'max:255']]);
        $email = mb_strtolower($data['email']);
        if (User::query()->whereIn('role', ['admin', 'super_admin'])->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => 'This address belongs to internal staff. Grant reviewer access through their department.']);
        }

        $code = bin2hex(random_bytes(16));

        DB::transaction(function () use ($email, $code) {
            EthicsReviewer::query()->firstOrCreate(['email' => $email], ['expires_at' => now()]);
            $invitation = EthicsReviewer::query()->where('email', $email)->lockForUpdate()->firstOrFail();
            if ($invitation->accepted_by !== null) {
                throw ValidationException::withMessages(['email' => 'This reviewer already has an active account.']);
            }

            $invitation->update(['code_hash' => hash('sha256', $code), 'expires_at' => now()->addDays(7)]);
            ShRepository::storeLog('ethics_reviewer_invited', "Invited independent reviewer {$email}", $invitation);
            Notifier::send('ethics_reviewer_invitation', Notification::route('mail', $email), ['code' => $code]);
        });

        return ['status' => 'success', 'message' => 'Reviewer invitation queued'];
    }

    #[Permission('ethics.accept_invitation')]
    public function accept(ReviewerInvitations $invitations): array
    {
        $data = Validator::validate(request()->all(), [
            'code' => ReviewerInvitations::CODE_RULES,
            'name' => ['required', 'string', 'max:255'],
        ]);
        $invitations->accept($data['code'], request()->user(), $data['name']);

        return ['status' => 'success'];
    }
}
