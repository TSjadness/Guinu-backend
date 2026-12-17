<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Media\UploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UploadController extends Controller
{
    /** Fazer upload de imagem (multipart/form-data). */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            // `dimensions` lê só o cabeçalho (barato) e barra decompression bombs
            // antes de qualquer decodificação. 5000×5000 = 25 MP, alinhado ao
            // teto do UploadService.
            'file' => [
                'required', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120',
                Rule::dimensions()->maxWidth(5000)->maxHeight(5000),
            ],
        ], [
            'file.mimes' => 'Envie uma imagem (JPEG, PNG, WebP ou GIF).',
            'file.max' => 'Arquivo muito grande. Tamanho máximo: 5 MB.',
            'file.dimensions' => 'Imagem com dimensões acima do permitido (máx. 5000×5000).',
        ]);

        $media = UploadService::storeUpload($request->file('file'));

        return response()->json(['data' => UploadService::formatMedia($media)], 201);
    }
}
