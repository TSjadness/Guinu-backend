<?php

namespace App\Services\Catalog;

use App\Enums\ActiveStatus;
use App\Exceptions\DomainException;
use App\Models\Banner;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;

class AdminBannerService
{
    public static function listBanners(array $params = []): array
    {
        $q = Banner::orderBy('placement')->orderBy('sort_order')->orderBy('created_at');

        if (! empty($params['placement'])) {
            $q->where('placement', $params['placement']);
        }

        return $q->get()
            ->map(fn ($b) => self::formatBanner($b))
            ->values()
            ->all();
    }

    public static function getBanner(string $id): array
    {
        return self::formatBanner(Banner::findOrFail($id));
    }

    public static function createBanner(array $data, User $actor): array
    {
        $maxOrder = Banner::where('placement', $data['placement'])->max('sort_order') ?? -1;

        $banner = Banner::create([
            'placement' => $data['placement'],
            'title' => $data['title'],
            'subtitle' => $data['subtitle'] ?? null,
            'eyebrow' => $data['eyebrow'] ?? null,
            'image_desktop' => $data['imageDesktop'],
            'image_mobile' => $data['imageMobile'],
            'image_alt' => $data['imageAlt'],
            'link' => $data['link'],
            'button_label' => $data['buttonLabel'] ?? null,
            'text_tone' => $data['textTone'] ?? 'light',
            'align' => $data['align'] ?? 'left',
            'sort_order' => $maxOrder + 1,
            'starts_at' => $data['startsAt'] ?? null,
            'ends_at' => $data['endsAt'] ?? null,
            'status' => $data['status'] ?? ActiveStatus::Active->value,
        ]);

        AuditService::record('banner', $banner->id, 'created', null, ['title' => $banner->title], $actor->id);

        return self::formatBanner($banner);
    }

    public static function updateBanner(string $id, array $data, User $actor): array
    {
        $banner = Banner::findOrFail($id);

        $before = ['title' => $banner->title, 'status' => $banner->status?->value];

        $banner->update([
            'placement' => $data['placement'] ?? $banner->placement?->value,
            'title' => $data['title'] ?? $banner->title,
            'subtitle' => array_key_exists('subtitle', $data) ? $data['subtitle'] : $banner->subtitle,
            'eyebrow' => array_key_exists('eyebrow', $data) ? $data['eyebrow'] : $banner->eyebrow,
            'image_desktop' => $data['imageDesktop'] ?? $banner->image_desktop,
            'image_mobile' => $data['imageMobile'] ?? $banner->image_mobile,
            'image_alt' => $data['imageAlt'] ?? $banner->image_alt,
            'link' => $data['link'] ?? $banner->link,
            'button_label' => array_key_exists('buttonLabel', $data) ? $data['buttonLabel'] : $banner->button_label,
            'text_tone' => $data['textTone'] ?? $banner->text_tone,
            'align' => $data['align'] ?? $banner->align,
            'starts_at' => array_key_exists('startsAt', $data) ? $data['startsAt'] : $banner->starts_at,
            'ends_at' => array_key_exists('endsAt', $data) ? $data['endsAt'] : $banner->ends_at,
            'status' => $data['status'] ?? $banner->status?->value,
        ]);

        AuditService::record('banner', $id, 'updated', $before, ['title' => $banner->title], $actor->id);

        return self::formatBanner($banner->fresh());
    }

    public static function setStatus(string $id, string $status, User $actor): array
    {
        $banner = Banner::findOrFail($id);

        $allowed = [ActiveStatus::Active->value, ActiveStatus::Inactive->value];
        if (! in_array($status, $allowed, true)) {
            throw DomainException::validation('Status inválido.');
        }

        $before = ['status' => $banner->status?->value];
        $banner->status = ActiveStatus::from($status);
        $banner->save();

        AuditService::record('banner', $id, 'status_changed', $before, ['status' => $status], $actor->id);

        return self::formatBanner($banner);
    }

    public static function moveBanner(string $id, string $direction, User $actor): array
    {
        $banner = Banner::findOrFail($id);

        DB::transaction(function () use ($banner, $direction): void {
            $placement = $banner->placement?->value ?? $banner->placement;
            $sortOrder = $banner->sort_order;

            if ($direction === 'up') {
                $neighbor = Banner::where('placement', $placement)
                    ->where('sort_order', '<', $sortOrder)
                    ->orderBy('sort_order', 'desc')
                    ->first();
            } else {
                $neighbor = Banner::where('placement', $placement)
                    ->where('sort_order', '>', $sortOrder)
                    ->orderBy('sort_order', 'asc')
                    ->first();
            }

            if ($neighbor) {
                $neighborOrder = $neighbor->sort_order;
                $neighbor->sort_order = $sortOrder;
                $neighbor->save();
                $banner->sort_order = $neighborOrder;
                $banner->save();
            }
        });

        AuditService::record('banner', $id, 'moved', null, ['direction' => $direction], $actor->id);

        return self::formatBanner($banner->fresh());
    }

    public static function deleteBanner(string $id, User $actor): void
    {
        $banner = Banner::findOrFail($id);
        AuditService::record('banner', $id, 'deleted', ['title' => $banner->title], null, $actor->id);
        $banner->delete();
    }

    private static function formatBanner(Banner $b): array
    {
        return [
            'id' => $b->id,
            'placement' => $b->placement?->value,
            'title' => $b->title,
            'subtitle' => $b->subtitle,
            'eyebrow' => $b->eyebrow,
            'imageDesktop' => $b->image_desktop,
            'imageMobile' => $b->image_mobile,
            'imageAlt' => $b->image_alt,
            'link' => $b->link,
            'buttonLabel' => $b->button_label,
            'textTone' => $b->text_tone,
            'align' => $b->align,
            'sortOrder' => $b->sort_order,
            'startsAt' => $b->starts_at?->toISOString(),
            'endsAt' => $b->ends_at?->toISOString(),
            'status' => $b->status?->value,
            'state' => self::deriveBannerState($b),
            'createdAt' => $b->created_at?->toISOString(),
            'updatedAt' => $b->updated_at?->toISOString(),
        ];
    }

    private static function deriveBannerState(Banner $b): string
    {
        if ($b->status === ActiveStatus::Inactive) {
            return 'inactive';
        }

        $now = now();

        if ($b->ends_at && $b->ends_at < $now) {
            return 'expired';
        }

        if ($b->starts_at && $b->starts_at > $now) {
            return 'scheduled';
        }

        return 'active';
    }
}
