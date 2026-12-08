<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;

class CategoriesListController extends Controller
{
    /** Listar categorias ativas com subcategorias. */
    public function __invoke(): JsonResponse
    {
        $categories = Category::active()
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'parentId' => $c->parent_id,
                'image' => $c->image,
                'rule' => $c->rule,
            ])
            ->all();

        return response()->json(['data' => $categories]);
    }
}
