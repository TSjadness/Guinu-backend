<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AuditService
{
    public static function record(
        string $entity,
        string $entityId,
        string $action,
        ?array $before,
        ?array $after,
        ?string $actorId = null,
    ): void {
        DB::table('audit_logs')->insert([
            'entity' => $entity,
            'entity_id' => $entityId,
            'action' => $action,
            'before' => $before ? json_encode($before) : null,
            'after' => $after ? json_encode($after) : null,
            'actor_id' => $actorId,
            'created_at' => now(),
        ]);
    }
}
