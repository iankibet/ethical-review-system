<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Department grants are stored by module name, so they must follow the rename
 * or every department silently loses the page.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename('access_logs', 'activity_logs', 'admin/access-logs', 'admin/activity-logs');
    }

    public function down(): void
    {
        $this->rename('activity_logs', 'access_logs', 'admin/activity-logs', 'admin/access-logs');
    }

    private function rename(string $from, string $to, string $fromUrl, string $toUrl): void
    {
        foreach (DB::table('department_permissions')->where('module', $from)->get() as $grant) {
            // already granted under the new name: the old row is redundant
            $exists = DB::table('department_permissions')
                ->where('department_id', $grant->department_id)
                ->where('module', $to)
                ->exists();

            if ($exists) {
                DB::table('department_permissions')->where('id', $grant->id)->delete();

                continue;
            }

            $urls = array_map(
                fn (string $url): string => $url === $fromUrl || str_starts_with($url, "{$fromUrl}/")
                    ? $toUrl.substr($url, strlen($fromUrl))
                    : $url,
                json_decode($grant->urls ?? '[]', true) ?? [],
            );

            DB::table('department_permissions')->where('id', $grant->id)->update([
                'module' => $to,
                'urls' => $grant->urls === null ? null : json_encode($urls),
            ]);
        }
    }
};
