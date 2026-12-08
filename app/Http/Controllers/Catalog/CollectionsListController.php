<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use Illuminate\Http\JsonResponse;

class CollectionsListController extends Controller
{
    /** Listar coleções ativas. */
    public function __invoke(): JsonResponse
    {
        $collections = Collection::live()
            ->orderBy('name')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description ?? null,
            ])
            ->all();

        return response()->json(['data' => $collections]);
    }
}
