<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Collection;
use App\Models\InstitutionalPage;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ReferenceSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedAdminUser();
        $this->seedSettings();
        $this->seedCounters();
        $this->seedCategories();
        $this->seedCollections();
        $this->seedInstitutionalPages();
        $this->seedAppSettings();
    }

    private function seedAdminUser(): void
    {
        User::firstOrCreate(
            ['email' => 'admin@guinu.demo'],
            [
                'id' => (string) Str::uuid(),
                'name' => 'Administração GUINU',
                'role' => 'admin',
                'password' => Hash::make(env('ADMIN_PASSWORD', 'Guinu@123')),
                'status' => 'active',
                'permissions' => json_encode([]),
                'is_demo' => false,
            ]
        );
    }

    private function seedSettings(): void
    {
        DB::table('settings')->upsert(
            [
                [
                    'id' => 'main',
                    'checkout' => json_encode(['guestCheckout' => true]),
                    'payments' => json_encode([
                        'enabledMethods' => ['pix', 'credit_card', 'debit_card'],
                        'pixDiscountPercent' => 5,
                        'pixExpirationMinutes' => 30,
                        'cardReservationMinutes' => 15,
                        'boletoDueDays' => 3,
                        'maxInstallments' => 6,
                        'interestFreeInstallments' => 3,
                        'monthlyInterestPercent' => 2.49,
                        'minInstallmentCents' => 5000,
                        'fees' => [
                            'pix' => ['percent' => 0.99, 'fixedCents' => 0],
                            'credit_card' => ['percent' => 3.99, 'fixedCents' => 39],
                            'debit_card' => ['percent' => 1.99, 'fixedCents' => 0],
                            'boleto' => ['percent' => 0, 'fixedCents' => 349],
                        ],
                    ]),
                    'shipping' => json_encode([
                        'originZipCode' => '01310100',
                        'methods' => [
                            ['method' => 'pac', 'label' => 'PAC', 'enabled' => true, 'priceFactor' => 1.0, 'extraDays' => 0],
                            ['method' => 'sedex', 'label' => 'SEDEX', 'enabled' => true, 'priceFactor' => 1.75, 'extraDays' => 0],
                        ],
                        'freeShipping' => [
                            'enabled' => true,
                            'minSubtotalCents' => 39900,
                            'states' => [],
                            'method' => 'pac',
                        ],
                        'handlingDays' => 1,
                    ]),
                    'wholesale' => json_encode([
                        'enabled' => true,
                        'minPieces' => 12,
                        'minSubtotalCents' => 60000,
                        'tiers' => [
                            ['minPieces' => 12, 'discountPercent' => 0],
                            ['minPieces' => 36, 'discountPercent' => 10],
                        ],
                        'priceVisibleToApprovedOnly' => true,
                        'paymentMethods' => ['pix'],
                        'pixDiscountPercent' => 3,
                        'paymentTermDays' => 28,
                    ]),
                    'returns' => json_encode(['windowDays' => 30]),
                    'uploads' => json_encode(['maxSizeMb' => 5]),
                    'fiscal' => json_encode([
                        'series' => '900',
                        'taxRegime' => 'A definir com a contabilidade',
                        'defaultCfop' => '5102',
                        'defaultNcm' => '6109.10.00',
                    ]),
                    'seo' => json_encode([
                        'titleTemplate' => '%s | GUINU',
                        'defaultTitle' => 'GUINU — Moda masculina',
                        'defaultDescription' => '',
                        'ogImage' => null,
                    ]),
                    'commissions' => json_encode(['enabled' => false, 'note' => '']),
                    'announcements' => json_encode([
                        ['id' => '1', 'text' => 'Frete grátis para compras acima de R$ 399', 'link' => '/entrega'],
                        ['id' => '2', 'text' => '5% de desconto no Pix', 'link' => '/formas-de-pagamento'],
                        ['id' => '3', 'text' => 'Primeira troca grátis em até 30 dias', 'link' => '/trocas-e-devolucoes'],
                    ]),
                    'benefits' => json_encode([
                        ['id' => '1', 'title' => 'Frete grátis', 'text' => 'Para compras acima de R$ 399', 'icon' => 'truck'],
                        ['id' => '2', 'title' => 'Troca fácil', 'text' => 'Primeira troca grátis em 30 dias', 'icon' => 'refresh'],
                        ['id' => '3', 'title' => 'Até 6x sem juros', 'text' => 'Parcele no cartão', 'icon' => 'credit-card'],
                        ['id' => '4', 'title' => 'Compra segura', 'text' => 'Pagamento 100% protegido', 'icon' => 'shield'],
                    ]),
                    'home_sections' => json_encode([
                        ['key' => 'new_arrivals', 'title' => 'Novidades', 'enabled' => true],
                        ['key' => 'featured', 'title' => 'Destaques', 'enabled' => true],
                        ['key' => 'collections', 'title' => 'Coleções', 'enabled' => true],
                        ['key' => 'best_sellers', 'title' => 'Mais vendidos', 'enabled' => true],
                        ['key' => 'categories', 'title' => 'Categorias', 'enabled' => true],
                        ['key' => 'on_sale', 'title' => 'Ofertas', 'enabled' => true],
                        ['key' => 'about', 'title' => 'Sobre', 'enabled' => true],
                        ['key' => 'benefits', 'title' => 'Benefícios', 'enabled' => true],
                        ['key' => 'newsletter', 'title' => 'Newsletter', 'enabled' => true],
                    ]),
                    'brand_blocks' => json_encode([
                        'aboutTitle' => 'Sobre a GUINU',
                        'aboutText' => '',
                        'aboutImage' => null,
                        'newsletterTitle' => 'Fique por dentro das novidades',
                        'newsletterText' => 'Cadastre-se e receba ofertas exclusivas.',
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ],
            ['id'],
            [
                'checkout', 'payments', 'shipping', 'wholesale', 'returns',
                'uploads', 'fiscal', 'seo', 'commissions', 'announcements',
                'benefits', 'home_sections', 'brand_blocks', 'updated_at',
            ]
        );
    }

    private function seedCounters(): void
    {
        DB::table('counters')->upsert(
            [
                ['id' => 'order', 'value' => 0, 'created_at' => now(), 'updated_at' => now()],
                ['id' => 'invoice', 'value' => 0, 'created_at' => now(), 'updated_at' => now()],
            ],
            ['id'],
            ['value']
        );
    }

    private function seedCategories(): void
    {
        $categories = [
            ['id' => 'cat_camisetas', 'name' => 'Camisetas', 'slug' => 'camisetas', 'sort_order' => 1, 'parent_id' => null, 'rule' => null],
            ['id' => 'cat_camisetas_oversized', 'name' => 'Camisetas Oversized', 'slug' => 'camisetas-oversized', 'sort_order' => 2, 'parent_id' => 'cat_camisetas', 'rule' => null],
            ['id' => 'cat_camisas', 'name' => 'Camisas', 'slug' => 'camisas', 'sort_order' => 3, 'parent_id' => null, 'rule' => null],
            ['id' => 'cat_calcas', 'name' => 'Calças', 'slug' => 'calcas', 'sort_order' => 4, 'parent_id' => null, 'rule' => null],
            ['id' => 'cat_bermudas', 'name' => 'Bermudas', 'slug' => 'bermudas', 'sort_order' => 5, 'parent_id' => null, 'rule' => null],
            ['id' => 'cat_polos', 'name' => 'Polos', 'slug' => 'polos', 'sort_order' => 6, 'parent_id' => null, 'rule' => null],
            ['id' => 'cat_acessorios', 'name' => 'Acessórios', 'slug' => 'acessorios', 'sort_order' => 7, 'parent_id' => null, 'rule' => null],
            ['id' => 'cat_lancamentos', 'name' => 'Lançamentos', 'slug' => 'lancamentos', 'sort_order' => 8, 'parent_id' => null, 'rule' => 'new_arrivals'],
            ['id' => 'cat_ofertas', 'name' => 'Ofertas', 'slug' => 'ofertas', 'sort_order' => 9, 'parent_id' => null, 'rule' => 'on_sale'],
        ];

        foreach ($categories as $data) {
            Category::updateOrCreate(
                ['slug' => $data['slug']],
                [
                    'id' => $data['id'],
                    'name' => $data['name'],
                    'sort_order' => $data['sort_order'],
                    'parent_id' => $data['parent_id'],
                    'rule' => $data['rule'],
                    'status' => 'active',
                    'description' => '',
                ]
            );
        }
    }

    private function seedCollections(): void
    {
        $collections = [
            ['id' => 'col_essential', 'name' => 'Essential', 'slug' => 'essential', 'sort_order' => 1],
            ['id' => 'col_classic', 'name' => 'Classic', 'slug' => 'classic', 'sort_order' => 2],
            ['id' => 'col_urban', 'name' => 'Urban', 'slug' => 'urban', 'sort_order' => 3],
            ['id' => 'col_premium', 'name' => 'Premium', 'slug' => 'premium', 'sort_order' => 4],
        ];

        foreach ($collections as $data) {
            Collection::updateOrCreate(
                ['slug' => $data['slug']],
                [
                    'id' => $data['id'],
                    'name' => $data['name'],
                    'sort_order' => $data['sort_order'],
                    'status' => 'active',
                    'description' => '',
                ]
            );
        }

        DB::table('settings')
            ->where('id', 'main')
            ->update([
                'seo' => json_encode([
                    'titleTemplate' => '%s | GUINU',
                    'defaultTitle' => 'GUINU — Moda masculina',
                    'defaultDescription' => '',
                    'ogImage' => null,
                    'featuredCollectionIds' => ['col_urban', 'col_premium', 'col_essential', 'col_classic'],
                ]),
            ]);
    }

    private function seedInstitutionalPages(): void
    {
        $pages = [
            'sobre' => 'Sobre a GUINU',
            'contato' => 'Contato',
            'perguntas-frequentes' => 'Perguntas frequentes',
            'privacidade' => 'Política de privacidade',
            'termos' => 'Termos de uso',
            'entrega' => 'Entrega',
            'trocas-e-devolucoes' => 'Trocas e devoluções',
            'formas-de-pagamento' => 'Formas de pagamento',
            'atendimento' => 'Atendimento',
        ];

        foreach ($pages as $slug => $title) {
            InstitutionalPage::updateOrCreate(
                ['slug' => $slug],
                [
                    'title' => $title,
                    'body' => '<p>Conteúdo em breve.</p>',
                    'status' => 'published',
                    'published_at' => now(),
                ]
            );
        }
    }

    private function seedAppSettings(): void
    {
        DB::table('app_settings')->upsert(
            [
                ['key' => 'recurringMinOrders', 'value' => '2', 'created_at' => now(), 'updated_at' => now()],
            ],
            ['key'],
            ['value']
        );
    }
}
