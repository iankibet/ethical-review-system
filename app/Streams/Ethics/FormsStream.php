<?php

namespace App\Streams\Ethics;

use App\Models\EthicsFormVersion;
use App\Services\EthicsForm;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

#[Permission('ethics')]
class FormsStream extends Stream
{
    #[Permission('ethics.configure')]
    public function current(): array
    {
        return ['form' => EthicsFormVersion::query()->latest('id')->firstOrFail(['id', 'steps', 'created_at'])];
    }

    #[Permission('ethics.configure')]
    public function publish(): array
    {
        $base = Validator::validate(request()->all(), ['base_version' => ['required', 'integer']]);
        $steps = app(EthicsForm::class)->definition(request()->all());

        return DB::transaction(function () use ($base, $steps) {
            EthicsFormVersion::query()->oldest('id')->lockForUpdate()->firstOrFail(['id']);
            $latest = EthicsFormVersion::query()->latest('id')->firstOrFail();

            if ($latest->id !== (int) $base['base_version']) {
                throw ValidationException::withMessages(['steps' => 'Another administrator published a newer version. Reload before publishing.']);
            }

            $form = EthicsFormVersion::query()->create(['steps' => $steps, 'published_by' => auth()->id()]);
            ShRepository::storeLog('ethics_form_published', "Published ethics form version {$form->id}", $form);

            return ['status' => 'success', 'form' => $form->only(['id', 'steps', 'created_at'])];
        });
    }
}
