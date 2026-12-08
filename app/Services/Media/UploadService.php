<?php

namespace App\Services\Media;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadService
{
    private const MAX_SIZE_BYTES = 5 * 1024 * 1024; // 5 MB

    private const ALLOWED_MIMES = [
        'image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif',
    ];

    public static function storeUpload(UploadedFile $file): Media
    {
        $mime = $file->getMimeType();

        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new \InvalidArgumentException('Tipo de arquivo não permitido. Envie uma imagem (JPEG, PNG, WebP ou GIF).');
        }

        if ($file->getSize() > self::MAX_SIZE_BYTES) {
            throw new \InvalidArgumentException('Arquivo muito grande. Tamanho máximo: 5 MB.');
        }

        $ext = $file->guessExtension() ?? 'jpg';
        $name = Str::uuid().'.'.$ext;
        $path = 'uploads/'.$name;

        Storage::disk('public')->put($path, file_get_contents($file->getRealPath()));

        [$width, $height] = self::imageDimensions($file->getRealPath());

        return Media::create([
            'path' => '/storage/'.$path,
            'mime_type' => $mime,
            'width' => $width,
            'height' => $height,
            'size_bytes' => $file->getSize(),
        ]);
    }

    public static function storeDataUrl(string $dataUrl): ?Media
    {
        if (! str_starts_with($dataUrl, 'data:image/')) {
            return null;
        }

        if (! preg_match('/^data:(image\/[a-zA-Z+]+);base64,(.+)$/', $dataUrl, $m)) {
            return null;
        }

        $mime = $m[1];

        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            return null;
        }

        $data = base64_decode($m[2], strict: true);

        if ($data === false) {
            return null;
        }

        $extMap = [
            'image/jpeg' => 'jpg', 'image/jpg' => 'jpg', 'image/png' => 'png',
            'image/webp' => 'webp', 'image/gif' => 'gif',
        ];

        $ext = $extMap[$mime] ?? 'jpg';
        $name = Str::uuid().'.'.$ext;
        $path = 'uploads/'.$name;

        Storage::disk('public')->put($path, $data);

        $tmpPath = Storage::disk('public')->path($path);
        [$width, $height] = self::imageDimensions($tmpPath);

        return Media::create([
            'path' => '/storage/'.$path,
            'mime_type' => $mime,
            'width' => $width,
            'height' => $height,
            'size_bytes' => strlen($data),
        ]);
    }

    public static function listMedia(array $params): array
    {
        $q = Media::orderBy('created_at', 'desc');

        if (! empty($params['q'])) {
            $term = '%'.$params['q'].'%';
            $q->where('path', 'LIKE', $term);
        }

        $perPage = min(50, max(1, (int) ($params['perPage'] ?? 24)));

        $paginator = $q->paginate($perPage);

        return [
            'items' => $paginator->map(fn ($m) => self::formatMedia($m))->values()->all(),
            'meta' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    public static function formatMedia(Media $m): array
    {
        return [
            'id' => $m->id,
            'path' => $m->path,
            'url' => url($m->path),
            'mimeType' => $m->mime_type,
            'width' => $m->width,
            'height' => $m->height,
            'sizeBytes' => $m->size_bytes,
            'createdAt' => $m->created_at?->toISOString(),
        ];
    }

    private static function imageDimensions(string $path): array
    {
        try {
            $size = getimagesize($path);

            return $size ? [$size[0], $size[1]] : [null, null];
        } catch (\Throwable) {
            return [null, null];
        }
    }
}
