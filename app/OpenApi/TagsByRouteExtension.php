<?php

namespace App\OpenApi;

use Dedoc\Scramble\Extensions\OperationExtension;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\RouteInfo;

class TagsByRouteExtension extends OperationExtension
{
    /** Maps spec path prefixes (api/v1 stripped) to tag names. Order: specific before generic. */
    public static array $rules = [
        // Admin sub-groups
        'admin/auth' => 'Admin — Autenticação',
        'admin/products' => 'Admin — Produtos',
        'admin/catalog' => 'Admin — Produtos',
        'admin/categories' => 'Admin — Categorias',
        'admin/collections' => 'Admin — Coleções',
        'admin/size-tables' => 'Admin — Tabelas de Medidas',
        'admin/banners' => 'Admin — Banners',
        'admin/campaigns' => 'Admin — Campanhas',
        'admin/coupons' => 'Admin — Cupons',
        'admin/content' => 'Admin — Conteúdo',
        'admin/policies' => 'Admin — Políticas',
        'admin/reviews' => 'Admin — Avaliações',
        'admin/uploads' => 'Admin — Mídia',
        'admin/media' => 'Admin — Mídia',
        'admin/store-destinations' => 'Admin — Mídia',
        'admin/orders' => 'Admin — Pedidos',
        'admin/invoices' => 'Admin — Notas Fiscais',
        'admin/inventory' => 'Admin — Estoque',
        'admin/deliveries' => 'Admin — Logística',
        'admin/shipments' => 'Admin — Logística',
        'admin/returns' => 'Admin — Devoluções',
        'admin/finance' => 'Admin — Financeiro',
        'admin/expenses' => 'Admin — Financeiro',
        'admin/dashboard' => 'Admin — Dashboard',
        'admin/nav-counts' => 'Admin — Dashboard',
        'admin/notifications' => 'Admin — Notificações',
        // Public
        'auth' => 'Autenticação',
        'account' => 'Conta',
        'cart' => 'Carrinho',
        'checkout' => 'Checkout',
        'orders' => 'Pedidos',
        'order' => 'Pedidos',
        'shipping' => 'Frete',
        'categories' => 'Catálogo',
        'collections' => 'Catálogo',
        'products' => 'Catálogo',
        'pages' => 'Catálogo',
        'home' => 'Catálogo',
        'navigation' => 'Catálogo',
        'campaigns' => 'Marketing',
        'contact' => 'Marketing',
        'newsletter' => 'Marketing',
        'zip-codes' => 'Utilitários',
        'ping' => 'Utilitários',
    ];

    public static function resolveTag(string $path): ?string
    {
        $uri = ltrim($path, '/');

        foreach (self::$rules as $prefix => $tag) {
            if (str_starts_with($uri, $prefix)) {
                return $tag;
            }
        }

        return null;
    }

    public function handle(Operation $operation, RouteInfo $routeInfo): void
    {
        $tag = self::resolveTag($routeInfo->route->uri());

        if ($tag) {
            $operation->setTags([$tag]);
        }
    }
}
