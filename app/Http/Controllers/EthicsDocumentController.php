<?php

namespace App\Http\Controllers;

use App\Models\EthicsApplication;
use App\Models\EthicsDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EthicsDocumentController extends Controller
{
    public function __invoke(Request $request, int $application, int $document): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->isAllowedTo('ethics.access'), 403);
        $case = EthicsApplication::query()->accessibleTo($user)->findOrFail($application);

        $owner = $case->applicant_id === $user->id;
        $staff = ! $owner && ($user->isAllowedTo('ethics.manage') || $user->isAllowedTo('ethics.decide'));
        $reviewer = ! $owner && $user->isAllowedTo('ethics.review')
            && $case->reviewers()->whereKey($user->id)->wherePivot('conflict', 'clear')->exists();
        abort_unless($owner || $staff || $reviewer, 404);

        $events = $case->events();
        if (! $staff) {
            $events->where('applicant_visible', true);
        }

        $file = EthicsDocument::query()->whereIn('ethics_event_id', $events->select('ethics_events.id'))
            ->findOrFail($document);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($file->path), 404);

        return $disk->download($file->path, $file->name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
