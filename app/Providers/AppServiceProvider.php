<?php

namespace App\Providers;

use App\Events\PaymentApproved;
use App\Events\PaymentFailed;
use App\Listeners\HandlePaymentApproved;
use App\Listeners\HandlePaymentFailed;
use App\OpenApi\TagsByRouteExtension;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Tag;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Event::listen(PaymentApproved::class, HandlePaymentApproved::class);
        Event::listen(PaymentFailed::class, HandlePaymentFailed::class);

        Scramble::afterOpenApiGenerated(function (OpenApi $openApi): void {
            // Fix tags on every operation based on spec path (api/v1 already stripped by Scramble)
            foreach ($openApi->paths as $pathItem) {
                $tag = TagsByRouteExtension::resolveTag($pathItem->path);
                if ($tag) {
                    foreach ($pathItem->operations as $operation) {
                        $operation->setTags([$tag]);
                    }
                }
            }

            $openApi->tags = self::buildTags();
        });
    }

    private static function buildTags(): array
    {
        $definitions = [
            // Public
            ['name' => 'Autenticação',   'desc' => 'Registro, login, logout, recuperação de senha e perfil do token (`/auth`).'],
            ['name' => 'Catálogo',       'desc' => 'Produtos, categorias, coleções, páginas institucionais e home pública.'],
            ['name' => 'Carrinho',       'desc' => 'Preview de preços, cálculo de descontos e cupons antes do pedido.'],
            ['name' => 'Checkout',       'desc' => 'Verificação de e-mail e perfil do checkout.'],
            ['name' => 'Pedidos',        'desc' => 'Criação, consulta e cancelamento de pedidos. Simulação de pagamento (dev).'],
            ['name' => 'Frete',          'desc' => 'Cotação de frete por CEP e lista de itens.'],
            ['name' => 'Marketing',      'desc' => 'Campanhas ativas, eventos de tracking, newsletter e formulário de contato.'],
            ['name' => 'Conta',          'desc' => 'Área do cliente autenticado: endereços, pedidos, favoritos, avaliações, devoluções e exportação de dados (LGPD).'],
            ['name' => 'Utilitários',    'desc' => 'Health check (`/ping`) e consulta de CEP.'],
            // Admin
            ['name' => 'Admin — Autenticação',         'desc' => 'Login exclusivo para administradores.'],
            ['name' => 'Admin — Dashboard',            'desc' => 'Métricas gerais e contadores de navegação do painel.'],
            ['name' => 'Admin — Produtos',             'desc' => 'CRUD completo de produtos: cores, variantes, imagens, SEO, fiscal, estoque inicial e opções do formulário.'],
            ['name' => 'Admin — Categorias',           'desc' => 'Categorias e subcategorias do catálogo.'],
            ['name' => 'Admin — Coleções',             'desc' => 'Coleções temáticas e vínculo com produtos.'],
            ['name' => 'Admin — Tabelas de Medidas',   'desc' => 'Tabelas de tamanhos por tipo de roupa (colunas, linhas, como medir).'],
            ['name' => 'Admin — Banners',              'desc' => 'Banners por placement com suporte a ordenação e agendamento.'],
            ['name' => 'Admin — Campanhas',            'desc' => 'Campanhas de marketing com rastreamento de eventos e alvos de link.'],
            ['name' => 'Admin — Cupons',               'desc' => 'Cupons de desconto com escopo por categoria / coleção / produto.'],
            ['name' => 'Admin — Conteúdo',             'desc' => 'Páginas institucionais, anúncios, benefícios, seções da home e blocos de marca.'],
            ['name' => 'Admin — Políticas',            'desc' => 'Workflow de rascunho e publicação das políticas do site (termos, privacidade, trocas).'],
            ['name' => 'Admin — Avaliações',           'desc' => 'Moderação e resposta de avaliações de produtos.'],
            ['name' => 'Admin — Mídia',                'desc' => 'Upload de imagens, listagem de mídia e destinos de link para campanhas.'],
            ['name' => 'Admin — Pedidos',              'desc' => 'Listagem, detalhes, confirmação de pagamento, troca de status e notas de pedidos.'],
            ['name' => 'Admin — Notas Fiscais',        'desc' => 'Emissão, cancelamento e consulta de notas fiscais de pedidos.'],
            ['name' => 'Admin — Estoque',              'desc' => 'Inventário por variante, ajustes manuais e histórico de movimentos.'],
            ['name' => 'Admin — Logística',            'desc' => 'Entregas pendentes, envios e avanço de status de remessa.'],
            ['name' => 'Admin — Devoluções',           'desc' => 'Workflow completo de devoluções: aprovação, recebimento, troca e encerramento.'],
            ['name' => 'Admin — Financeiro',           'desc' => 'Extrato financeiro, exportação e registro de despesas operacionais.'],
            ['name' => 'Admin — Notificações',         'desc' => 'Notificações do painel administrativo.'],
        ];

        return array_map(
            fn ($t) => new Tag($t['name'], $t['desc']),
            $definitions,
        );
    }
}
