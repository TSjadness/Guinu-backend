<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Media\UploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UploadController extends Controller
{
    /** Fazer upload de imagem (multipart/form-data). */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
        ], [
            'file.mimes' => 'Envie uma imagem (JPEG, PNG, WebP ou GIF).',
            'file.max' => 'Arquivo muito grande. Tamanho máximo: 5 MB.',
        ]);

        $media = UploadService::storeUpload($request->file('file'));

        return response()->json(['data' => UploadService::formatMedia($media)], 201);
    }
}
