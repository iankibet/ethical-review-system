<?php

use App\Models\EthicsUpload;
use App\Services\EthicsUploadService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('ethics:prune-uploads', function () {
    $cutoff = now()->subDay();
    EthicsUpload::query()->whereNull('ethics_document_id')->where('updated_at', '<', $cutoff)
        ->chunkById(100, function ($uploads) use ($cutoff) {
            foreach ($uploads as $candidate) {
                DB::transaction(function () use ($candidate, $cutoff) {
                    $upload = EthicsUpload::query()->whereNull('ethics_document_id')
                        ->where('updated_at', '<', $cutoff)->lockForUpdate()->find($candidate->id);
                    if ($upload) {
                        app(EthicsUploadService::class)->forget($upload);
                    }
                });
            }
        });
})->purpose('Remove abandoned ethics upload chunks older than 24 hours');

Schedule::command('ethics:prune-uploads')->daily();
