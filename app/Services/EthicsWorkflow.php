<?php

namespace App\Services;

use App\Models\EthicsApplication;
use App\Models\EthicsEvent;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class EthicsWorkflow
{
    public function transaction(callable $action): array
    {
        $paths = [];

        try {
            return DB::transaction(function () use ($action, &$paths) {
                $attach = function (EthicsEvent $event, UploadedFile $file, string $kind) use (&$paths) {
                    $path = $file->store('ethics/documents', 'local');
                    if ($path === false) {
                        throw new RuntimeException('The document could not be stored.');
                    }

                    $paths[] = $path;

                    return $event->documents()->create([
                        'name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 240),
                        'kind' => $kind,
                        'path' => $path,
                    ]);
                };

                return $action($attach);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($paths);

            throw $exception;
        }
    }

    public function record(
        EthicsApplication $application,
        string $type,
        ?string $message = null,
        bool $visible = false,
    ): EthicsEvent {
        $event = $application->events()->create([
            'actor_id' => auth()->id(),
            'version' => $application->version,
            'type' => $type,
            'message' => $message,
            'applicant_visible' => $visible,
        ]);

        ShRepository::storeLog('ethics_'.$type, "Application #{$application->id} · ".str_replace('_', ' ', $type), $application);

        return $event;
    }

    public function notify(EthicsApplication $application, bool $decision = false): void
    {
        Notifier::send($decision ? 'ethics_decision' : 'ethics_response_needed', $application->applicant, [
            'url' => '/applications/'.$application->id,
        ]);
    }

    public function requireState(EthicsApplication $application, string ...$allowed): void
    {
        if (! in_array($application->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => 'This action is unavailable at the current stage. Reload the application.']);
        }
    }
}
