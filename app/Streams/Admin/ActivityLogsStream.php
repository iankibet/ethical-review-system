<?php

namespace App\Streams\Admin;

use App\Models\Core\Log;
use App\Services\GeoIp;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;

#[Permission('activity_logs')]
class ActivityLogsStream extends Stream
{
    #[Permission('activity_logs.list')]
    public function list(): Response
    {
        return Log::query()
            ->leftJoin('users', 'users.id', '=', 'logs.user_id')
            ->select([
                'logs.id',
                'logs.slug',
                'logs.log',
                'logs.model',
                'logs.model_id',
                'logs.device',
                'logs.ip_address',
                'logs.country_code',
                'logs.created_at',
                'users.name as user',
            ])
            ->tableResponse(['logs.slug', 'logs.log', 'logs.device', 'logs.ip_address', 'users.name']);
    }

    /**
     * Everything about one entry, for the details popup. Anyone who can list
     * the logs can read an entry, so it reuses the list permission.
     *
     * @return array{status: string, log: array<string, mixed>}
     */
    #[Permission('activity_logs.list')]
    public function show(?int $id = null): array
    {
        $id ??= request()->integer('id');
        $log = Log::query()->with('user:id,name,email,role')->findOrFail($id);
        $geoIp = app(GeoIp::class);

        // backfill once if an opt-in lookup is configured
        if (! $log->country_code && $code = $geoIp->lookup($log->ip_address)) {
            $log->update(['country_code' => $code]);
        }

        // shbackend stores "UNKNOWN" when it can't read the IP, and the device
        // as "<OS> - <browser>" (just "-" when neither is known)
        $ip = filter_var($log->ip_address, FILTER_VALIDATE_IP) ?: null;
        [$os, $browser] = array_map(
            fn (?string $part) => in_array(trim((string) $part), ['', '-'], true) ? null : trim($part),
            array_pad(explode(' - ', (string) $log->device, 2), 2, null),
        );

        return [
            'status' => 'success',
            'log' => [
                'id' => $log->id,
                'slug' => $log->slug,
                'log' => $log->log,
                'created_at' => $log->created_at?->toIso8601String(),
                'user' => $log->user?->only(['id', 'name', 'email', 'role']),
                'ip_address' => $ip,
                'is_public_ip' => $geoIp->isPublic($ip),
                'country_code' => $log->country_code,
                'device' => $os || $browser ? $log->device : null,
                'os' => $os ?: null,
                'browser' => $browser ?: null,
                'model' => $log->model ? class_basename($log->model) : null,
                'model_class' => $log->model,
                'model_id' => $log->model_id,
            ],
        ];
    }
}
