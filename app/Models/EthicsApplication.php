<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['applicant_id', 'title', 'institution', 'summary', 'status', 'pathway', 'version', 'ethics_form_version_id', 'intake_answers', 'intake_step', 'intake_revision', 'submitted_at'])]
class EthicsApplication extends Model
{
    public const PATHWAYS = ['exempt', 'expedited', 'full_committee'];

    public const DECISIONS = ['exempt_determination', 'approved', 'conditional_approval', 'deferred', 'not_approved'];

    protected function casts(): array
    {
        return ['intake_answers' => 'array', 'submitted_at' => 'datetime'];
    }

    public function formVersion(): BelongsTo
    {
        return $this->belongsTo(EthicsFormVersion::class, 'ethics_form_version_id');
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'ethics_assignments')->withPivot('conflict');
    }

    public function events(): HasMany
    {
        return $this->hasMany(EthicsEvent::class);
    }

    public function informationRequests(): HasMany
    {
        return $this->hasMany(EthicsInformationRequest::class);
    }

    public function scopeAccessibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAllowedTo('ethics.manage') || $user->isAllowedTo('ethics.decide')) {
            return $query->where('status', '!=', 'draft')->whereDoesntHave('reviewers', fn (Builder $reviewers) => $reviewers
                ->whereKey($user->id)->where('ethics_assignments.conflict', 'recused'));
        }

        return $query->where(function (Builder $query) use ($user) {
            $query->where('applicant_id', $user->id);
            if ($user->isAllowedTo('ethics.review')) {
                $query->orWhereHas('reviewers', fn (Builder $reviewers) => $reviewers
                    ->whereKey($user->id)->where('ethics_assignments.conflict', '!=', 'recused'));
            }
        });
    }
}
