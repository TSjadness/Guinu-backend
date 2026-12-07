<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection as BaseResourceCollection;

abstract class ResourceCollection extends BaseResourceCollection
{
    public static string $wrap = 'data';

    public function toArray(Request $request): array
    {
        return parent::toArray($request);
    }
}
