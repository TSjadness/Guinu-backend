<?php

namespace App\Services\Media;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadService
{
    private const MAX_SIZE_BYTES = 5 * 1024 * 1024; // 5 MB

    /**
     * Teto de pixels (largura × altura) antes de decodificar a imagem.
     * Imagem pequena em bytes mas enorme em dimensões (decompression bomb)
     * esgota a memória ao ser decodificada pelo GD. 25 MP (~6000×4167)
     * cobre qualquer foto de produto legítima.
     */
    private const MAX_PIXELS = 25_000_000;

    private const ALLOWED_MIMES = [
        'image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif',
    ];

    /** Qualidade WebP (0-100). 90 = visualmente sem perda, com forte redução de tamanho. */
    private const WEBP_QUALITY = 90;

    public static function storeUpload(UploadedFile $file): Media
    {
        $mime = $file->getMimeType();

        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new \InvalidArgumentException('Tipo de arquivo não permitido. Envie uma imagem (JPEG, PNG, WebP ou GIF).');
        }

        if ($file->getSize() > self::MAX_SIZE_BYTES) {
            throw new \InvalidArgumentException('Arquivo muito grande. Tamanho máximo: 5 MB.');
        }

        $original = file_get_contents($file->getRealPath());

        return self::persist($original, $mime, $file->guessExtension() ?? 'jpg');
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

        return self::persist($data, $mime, $extMap[$mime] ?? 'jpg');
    }

    /**
     * Converte (quando possível) para WebP e grava no disco público,
     * registrando o Media correspondente.
     */
    private static function persist(string $binary, string $mime, string $fallbackExt): Media
    {
        $webp = self::toWebp($binary);

        if ($webp !== null) {
            $binary = $webp['data'];
            $mime = 'image/webp';
            $ext = 'webp';
            $width = $webp['width'];
            $height = $webp['height'];
        } else {
            $ext = $fallbackExt;
            [$width, $height] = self::imageDimensionsFromString($binary);
        }

        $name = Str::uuid().'.'.$ext;
        $path = 'uploads/'.$name;

        Storage::disk('public')->put($path, $binary);

        return Media::create([
            'path' => '/storage/'.$path,
            'mime_type' => $mime,
            'width' => $width,
            'height' => $height,
            'size_bytes' => strlen($binary),
        ]);
    }

    /**
     * Converte dados binários de imagem para WebP quando possível.
     * Retorna o conteúdo (convertido ou original) e a extensão resultante.
     *
     * @return array{data: string, ext: string}
     */
    public static function encodeWebp(string $binary, string $fallbackExt): array
    {
        $webp = self::toWebp($binary);

        if ($webp !== null) {
            return ['data' => $webp['data'], 'ext' => 'webp'];
        }

        return ['data' => $binary, 'ext' => $fallbackExt];
    }

    /**
     * Converte dados de imagem para WebP preservando transparência.
     * Retorna null para GIF (preserva animação) ou quando a conversão não é possível.
     *
     * @return array{data: string, width: int, height: int}|null
     */
    private static function toWebp(string $binary): ?array
    {
        if (! function_exists('imagewebp')) {
            return null;
        }

        // Rejeita antes de decodificar: lê só o cabeçalho (barato) e aborta se a
        // imagem exceder o teto de pixels, neutralizando decompression bombs.
        $dimensions = @getimagesizefromstring($binary);

        if ($dimensions !== false && ($dimensions[0] * $dimensions[1]) > self::MAX_PIXELS) {
            throw new \InvalidArgumentException('Imagem com dimensões acima do permitido.');
        }

        try {
            $image = @imagecreatefromstring($binary);
        } catch (\Throwable) {
            return null;
        }

        if ($image === false) {
            return null;
        }

        // GD lê apenas o 1º frame de GIF; converter perderia a animação.
        if (self::isAnimatedGif($binary)) {
            imagedestroy($image);

            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);

        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $ok = imagewebp($image, null, self::WEBP_QUALITY);
        $data = (string) ob_get_clean();

        imagedestroy($image);

        if (! $ok || $data === '') {
            return null;
        }

        return ['data' => $data, 'width' => $width, 'height' => $height];
    }

    private static function isAnimatedGif(string $binary): bool
    {
        if (strncmp($binary, 'GIF', 3) !== 0) {
            return false;
        }

        // Mais de um bloco de imagem (0x00 0x21 0xF9) indica GIF animado.
        return preg_match_all('/\x00\x21\xF9\x04/s', $binary) > 1;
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

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private static function imageDimensionsFromString(string $binary): array
    {
        try {
            $size = getimagesizefromstring($binary);

            return $size ? [$size[0], $size[1]] : [null, null];
        } catch (\Throwable) {
            return [null, null];
        }
    }
}
