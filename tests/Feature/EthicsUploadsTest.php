<?php

namespace Tests\Feature;

use App\Models\EthicsDocument;
use App\Models\EthicsUpload;
use App\Models\User;
use App\Services\EthicsUploadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EthicsUploadsTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_can_resume_and_retry_without_duplicating_documents(): void
    {
        $this->fakeFiles();
        $owner = User::factory()->create(['role' => 'client']);
        $stranger = User::factory()->create(['role' => 'client']);
        $draft = $this->stream($owner, 'drafts', 'start')->assertOk()->json('id');
        $file = "%PDF-1.7\n".str_repeat('a', EthicsUploadService::CHUNK_SIZE)."\n%%EOF";
        $metadata = ['name' => 'study.pdf', 'sha256' => hash('sha256', $file), 'size' => strlen($file)];

        $start = $this->stream($owner, 'uploads', 'start', [$draft, 'protocol'], $metadata)
            ->assertOk()->assertJsonPath('next_chunk', 0);
        $uploadId = $start->json('upload_id');
        $chunkSize = $start->json('chunk_size');
        $parts = str_split($file, $chunkSize);
        $this->sendChunk($stranger, $draft, $uploadId, 0, $parts[0])->assertNotFound();
        $this->sendChunk($owner, $draft, $uploadId, 1, $parts[1])->assertConflict();
        $this->sendChunk($owner, $draft, $uploadId, 0, 'short')->assertUnprocessable();
        $this->sendChunk($owner, $draft, $uploadId, 0, $parts[0])->assertOk()->assertJsonPath('next_chunk', 1);
        $this->sendChunk($owner, $draft, $uploadId, 0, $parts[0])->assertOk()->assertJsonPath('next_chunk', 1);
        $this->stream($owner, 'uploads', 'start', [$draft, 'protocol'], $metadata)->assertOk()
            ->assertJsonPath('next_chunk', 1)->assertJsonPath('upload_id', $uploadId);

        $this->stream($owner, 'drafts', 'detail', [$draft])->assertOk()->assertJsonPath('draft.pending_uploads.0.id', $uploadId);
        $this->stream($owner, 'uploads', 'complete', [$draft, $uploadId])->assertConflict();
        $this->sendChunk($owner, $draft, $uploadId, 1, $parts[1])->assertOk()->assertJsonPath('next_chunk', 2);
        $result = $this->stream($owner, 'uploads', 'complete', [$draft, $uploadId])->assertOk()
            ->assertJsonPath('document.name', 'study.pdf')->assertJsonPath('document.kind', 'protocol');
        $documentId = $result->json('document.id');

        $this->stream($owner, 'uploads', 'complete', [$draft, $uploadId])->assertOk()->assertJsonPath('document.id', $documentId);
        $this->stream($owner, 'uploads', 'start', [$draft, 'protocol'], $metadata)->assertOk()->assertJsonPath('document.id', $documentId);
        $this->stream($owner, 'drafts', 'detail', [$draft])->assertOk()->assertJsonCount(0, 'draft.pending_uploads');
        $this->assertDatabaseCount('ethics_documents', 1);
        $this->assertSame($file, Storage::disk('local')->get(EthicsDocument::query()->findOrFail($documentId)->path));

        $this->stream($owner, 'drafts', 'removeDocument', [$draft, $documentId])->assertOk();
        $this->assertDatabaseMissing('ethics_uploads', ['id' => $uploadId]);
    }

    public function test_invalid_assemblies_remain_unpublished_and_can_be_discarded_or_pruned(): void
    {
        $this->fakeFiles();
        $owner = User::factory()->create(['role' => 'client']);
        $draft = $this->stream($owner, 'drafts', 'start')->assertOk()->json('id');
        $file = "%PDF-1.7\n%%EOF";
        $this->stream($owner, 'uploads', 'start', [$draft, 'protocol'], [
            'name' => '../study.pdf', 'sha256' => hash('sha256', $file), 'size' => strlen($file),
        ])->assertUnprocessable();
        $upload = $this->stream($owner, 'uploads', 'start', [$draft, 'protocol'], [
            'name' => 'study.pdf', 'sha256' => hash('sha256', 'different file'), 'size' => strlen($file),
        ])->assertOk()->json('upload_id');

        $this->sendChunk($owner, $draft, $upload, 0, $file)->assertOk();
        $this->stream($owner, 'uploads', 'complete', [$draft, $upload])->assertUnprocessable();
        $this->assertDatabaseCount('ethics_documents', 0);
        $this->stream($owner, 'uploads', 'discard', [$draft, $upload])->assertOk();
        $this->assertDatabaseMissing('ethics_uploads', ['id' => $upload]);

        $other = $this->stream($owner, 'uploads', 'start', [$draft, 'protocol'], [
            'name' => 'study.pdf', 'sha256' => hash('sha256', $file), 'size' => strlen($file),
        ])->assertOk()->json('upload_id');

        EthicsUpload::query()->whereKey($other)->update(['updated_at' => now()->subDays(2)]);
        $this->artisan('ethics:prune-uploads')->assertSuccessful();
        $this->assertDatabaseMissing('ethics_uploads', ['id' => $other]);
    }

    private function fakeFiles(): void
    {
        Storage::fake('local');
        Storage::put('permissions/modules/ethics.json', file_get_contents(
            storage_path('app/private/permissions/modules/ethics.json'),
        ));
    }

    private function stream(User $actor, string $stream, string $action, array $params = [], array $data = []): TestResponse
    {
        return $this->postJson('/api/streamline', [
            'stream' => 'ethics/'.$stream, 'action' => $action, 'params' => $params, ...$data,
        ], $this->headers($actor));
    }

    private function sendChunk(User $actor, int $draft, string $upload, int $index, string $bytes): TestResponse
    {
        return $this->post('/api/streamline?'.http_build_query([
            'stream' => 'ethics/uploads', 'action' => 'chunk', 'params' => [$draft, $upload],
        ]), [
            'index' => $index,
            'chunk' => UploadedFile::fake()->createWithContent('chunk', $bytes),
        ], $this->headers($actor));
    }

    private function headers(User $user): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken, 'Accept' => 'application/json'];
    }
}
