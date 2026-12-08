<?php

namespace App\Http\Controllers\Marketing;

use App\Enums\CampaignStatus;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignStat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CampaignController extends Controller
{
    /** Listar campanhas ativas no momento. */
    public function live(): JsonResponse
    {
        $campaigns = Campaign::where('status', CampaignStatus::Active)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderByDesc('priority')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'mode' => $c->mode,
                'format' => $c->format,
                'priority' => $c->priority,
                'audiences' => $c->audiences,
                'rules' => $c->rules,
                'link' => $c->link,
                'image' => $c->image,
                'content' => $c->content,
            ])
            ->all();

        return response()->json(['data' => $campaigns]);
    }

    /** Registrar evento de interação em uma campanha. */
    public function trackEvent(string $id, Request $request): JsonResponse
    {
        $request->validate([
            'device' => ['required', Rule::in(['mobile', 'desktop'])],
            'event' => ['required', Rule::in(['view', 'click', 'close'])],
        ]);

        $campaign = Campaign::findOrFail($id);
        $device = $request->input('device');
        $event = $request->input('event');

        $column = match ($event) {
            'view' => 'views',
            'click' => 'clicks',
            'close' => 'closes',
        };

        CampaignStat::updateOrCreate(
            ['campaign_id' => $campaign->id, 'device' => $device],
            [],
        );

        CampaignStat::where('campaign_id', $campaign->id)
            ->where('device', $device)
            ->increment($column);

        return response()->json(null, 204);
    }
}
