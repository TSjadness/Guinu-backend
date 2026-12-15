<?php

namespace Database\Seeders;

use App\Enums\Channel;
use App\Enums\CouponType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\ReviewStatus;
use App\Enums\Role;
use App\Enums\ShipmentStatus;
use App\Enums\ShippingMethod;
use App\Models\Address;
use App\Models\Banner;
use App\Models\Collection;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\InventoryItem;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductColor;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DemoSeeder extends Seeder
{
    /** @var array<string, array{variant_id: string, product_id: string, product_name: string, sku: string, color_name: string, size: string, price_cents: int}> */
    private array $variantData = [];

    public function run(): void
    {
        $this->seedStaffUser();
        // $customer = $this->seedDemoCustomer();
        // $this->seedProducts();
        // $this->seedCoupons();
        // $deliveredOrder = $this->seedOrders($customer);
        // $this->seedReviews($customer, $deliveredOrder);
        // $this->seedNewsletterSubscribers();
        // $this->seedBanners();
    }

    private function seedStaffUser(): void
    {
        User::firstOrCreate(
            ['email' => 'admin@guinu.demo'],
            [
                'name' => 'Administrador GUINU',
                'role' => Role::Admin->value,
                'password' => Hash::make('Guinu@123'),
                'status' => 'active',
                'permissions' => json_encode([]),
                'is_demo' => false,
            ]
        );

        User::firstOrCreate(
            ['email' => 'staff@guinu.demo'],
            [
                'name' => 'Equipe GUINU',
                'role' => Role::Staff->value,
                'password' => Hash::make('Guinu@123'),
                'status' => 'active',
                'permissions' => json_encode([]),
                'is_demo' => false,
            ]
        );
    }

    private function seedDemoCustomer(): Customer
    {
        $customer = Customer::firstOrCreate(
            ['email' => 'cliente@guinu.demo'],
            [
                'type' => 'consumer',
                'name' => 'João Silva Demo',
                'password' => Hash::make('password'),
                'cpf' => '52998224725',
                'phone' => '11987654321',
                'birth_date' => '1990-05-15',
                'status' => 'active',
                'marketing_opt_in' => true,
                'terms_accepted_at' => now(),
                'email_verified_at' => now(),
                'is_demo' => true,
            ]
        );

        Address::firstOrCreate(
            ['customer_id' => $customer->id, 'label' => 'Casa'],
            [
                'recipient' => 'João Silva',
                'zip_code' => '01310100',
                'street' => 'Avenida Paulista',
                'number' => '1578',
                'complement' => 'Apto 42',
                'district' => 'Bela Vista',
                'city' => 'São Paulo',
                'state' => 'SP',
                'is_default' => true,
            ]
        );

        Address::firstOrCreate(
            ['customer_id' => $customer->id, 'label' => 'Trabalho'],
            [
                'recipient' => 'João Silva',
                'zip_code' => '04551000',
                'street' => 'Rua Funchal',
                'number' => '418',
                'complement' => null,
                'district' => 'Vila Olímpia',
                'city' => 'São Paulo',
                'state' => 'SP',
                'is_default' => false,
            ]
        );

        return $customer;
    }

    private function seedProducts(): void
    {
        $catalog = [
            [
                'name' => 'Camiseta Básica Premium',
                'slug' => 'camiseta-basica-premium',
                'sku_base' => 'CMT-BAS',
                'category' => 'cat_camisetas',
                'price' => 8990,
                'cost' => 3200,
                'short_description' => 'Camiseta de algodão premium com caimento perfeito.',
                'featured' => true,
                'is_new' => false,
                'has_sale' => false,
                'colors' => [
                    ['code' => 'white', 'name' => 'Branco', 'hex' => '#FFFFFF'],
                    ['code' => 'black', 'name' => 'Preto', 'hex' => '#000000'],
                    ['code' => 'navy', 'name' => 'Marinho', 'hex' => '#1C2B4A'],
                ],
                'sizes' => ['P', 'M', 'G', 'GG', 'XGG'],
                'stock' => 25,
                'collections' => ['col_essential'],
            ],
            [
                'name' => 'Camiseta Oversized Street',
                'slug' => 'camiseta-oversized-street',
                'sku_base' => 'CMT-OVR',
                'category' => 'cat_camisetas_oversized',
                'price' => 10990,
                'cost' => 4200,
                'short_description' => 'Camiseta oversized com fit urbano e confortável.',
                'featured' => false,
                'is_new' => true,
                'has_sale' => false,
                'colors' => [
                    ['code' => 'black', 'name' => 'Preto', 'hex' => '#000000'],
                    ['code' => 'gray', 'name' => 'Cinza', 'hex' => '#808080'],
                ],
                'sizes' => ['P', 'M', 'G', 'GG'],
                'stock' => 20,
                'collections' => ['col_urban'],
            ],
            [
                'name' => 'Camiseta Dry-Fit Active',
                'slug' => 'camiseta-dry-fit-active',
                'sku_base' => 'CMT-DRY',
                'category' => 'cat_camisetas',
                'price' => 8990,
                'promotion_price' => 6990,
                'cost' => 2800,
                'short_description' => 'Tecnologia dry-fit para máximo conforto e performance.',
                'featured' => false,
                'is_new' => false,
                'has_sale' => true,
                'colors' => [
                    ['code' => 'white', 'name' => 'Branco', 'hex' => '#FFFFFF'],
                    ['code' => 'black', 'name' => 'Preto', 'hex' => '#000000'],
                    ['code' => 'gray', 'name' => 'Cinza', 'hex' => '#808080'],
                ],
                'sizes' => ['P', 'M', 'G', 'GG', 'XGG'],
                'stock' => 30,
                'collections' => ['col_essential'],
            ],
            [
                'name' => 'Camiseta Slim Logo',
                'slug' => 'camiseta-slim-logo',
                'sku_base' => 'CMT-SLM',
                'category' => 'cat_camisetas',
                'price' => 7990,
                'cost' => 2600,
                'short_description' => 'Camiseta slim com estampa de logo bordada.',
                'featured' => false,
                'is_new' => false,
                'has_sale' => false,
                'colors' => [
                    ['code' => 'black', 'name' => 'Preto', 'hex' => '#000000'],
                    ['code' => 'navy', 'name' => 'Marinho', 'hex' => '#1C2B4A'],
                ],
                'sizes' => ['P', 'M', 'G', 'GG'],
                'stock' => 22,
                'collections' => ['col_urban'],
            ],
            [
                'name' => 'Camisa Social Slim Fit',
                'slug' => 'camisa-social-slim-fit',
                'sku_base' => 'CMS-SLM',
                'category' => 'cat_camisas',
                'price' => 17990,
                'cost' => 6500,
                'short_description' => 'Camisa social de algodão egípcio com caimento slim.',
                'featured' => true,
                'is_new' => false,
                'has_sale' => false,
                'colors' => [
                    ['code' => 'white', 'name' => 'Branco', 'hex' => '#FFFFFF'],
                    ['code' => 'light_blue', 'name' => 'Azul Claro', 'hex' => '#AEC6CF'],
                    ['code' => 'navy', 'name' => 'Marinho', 'hex' => '#1C2B4A'],
                ],
                'sizes' => ['P', 'M', 'G', 'GG'],
                'stock' => 15,
                'collections' => ['col_premium', 'col_classic'],
            ],
            [
                'name' => 'Camisa Oxford Casual',
                'slug' => 'camisa-oxford-casual',
                'sku_base' => 'CMS-OXF',
                'category' => 'cat_camisas',
                'price' => 15990,
                'cost' => 5800,
                'short_description' => 'Camisa oxford casual para o dia a dia.',
                'featured' => false,
                'is_new' => false,
                'has_sale' => false,
                'colors' => [
                    ['code' => 'white', 'name' => 'Branco', 'hex' => '#FFFFFF'],
                    ['code' => 'khaki', 'name' => 'Cáqui', 'hex' => '#C3B091'],
                ],
                'sizes' => ['P', 'M', 'G', 'GG'],
                'stock' => 18,
                'collections' => ['col_classic'],
            ],
            [
                'name' => 'Calça Jeans Slim Fit',
                'slug' => 'calca-jeans-slim-fit',
                'sku_base' => 'CLC-JNS',
                'category' => 'cat_calcas',
                'price' => 19990,
                'cost' => 7800,
                'short_description' => 'Calça jeans slim com lavagem premium e acabamento impecável.',
                'featured' => true,
                'is_new' => false,
                'has_sale' => false,
                'colors' => [
                    ['code' => 'dark_blue', 'name' => 'Azul Escuro', 'hex' => '#1A237E'],
                    ['code' => 'black', 'name' => 'Preto', 'hex' => '#000000'],
                ],
                'sizes' => ['36', '38', '40', '42', '44'],
                'stock' => 18,
                'collections' => ['col_classic'],
            ],
            [
                'name' => 'Calça Chino Elegante',
                'slug' => 'calca-chino-elegante',
                'sku_base' => 'CLC-CHN',
                'category' => 'cat_calcas',
                'price' => 17990,
                'cost' => 6900,
                'short_description' => 'Calça chino de sarja premium com caimento regular.',
                'featured' => false,
                'is_new' => false,
                'has_sale' => false,
                'colors' => [
                    ['code' => 'khaki', 'name' => 'Cáqui', 'hex' => '#C3B091'],
                    ['code' => 'navy', 'name' => 'Marinho', 'hex' => '#1C2B4A'],
                    ['code' => 'gray', 'name' => 'Cinza', 'hex' => '#808080'],
                ],
                'sizes' => ['36', '38', '40', '42', '44'],
                'stock' => 15,
                'collections' => ['col_classic', 'col_essential'],
            ],
            [
                'name' => 'Calça Moletom Comfort',
                'slug' => 'calca-moletom-comfort',
                'sku_base' => 'CLC-MLT',
                'category' => 'cat_calcas',
                'price' => 14990,
                'cost' => 5500,
                'short_description' => 'Calça de moletom premium com elástico e cordão.',
                'featured' => false,
                'is_new' => false,
                'has_sale' => false,
                'colors' => [
                    ['code' => 'gray', 'name' => 'Cinza', 'hex' => '#808080'],
                    ['code' => 'black', 'name' => 'Preto', 'hex' => '#000000'],
                ],
                'sizes' => ['P', 'M', 'G', 'GG'],
                'stock' => 20,
                'collections' => ['col_urban', 'col_essential'],
            ],
            [
                'name' => 'Bermuda Sarja Premium',
                'slug' => 'bermuda-sarja-premium',
                'sku_base' => 'BRM-SRJ',
                'category' => 'cat_bermudas',
                'price' => 11990,
                'cost' => 4200,
                'short_description' => 'Bermuda de sarja com acabamento premium e bolsos funcionais.',
                'featured' => false,
                'is_new' => false,
                'has_sale' => false,
                'colors' => [
                    ['code' => 'khaki', 'name' => 'Cáqui', 'hex' => '#C3B091'],
                    ['code' => 'black', 'name' => 'Preto', 'hex' => '#000000'],
                    ['code' => 'navy', 'name' => 'Marinho', 'hex' => '#1C2B4A'],
                ],
                'sizes' => ['36', '38', '40', '42', '44'],
                'stock' => 20,
                'collections' => ['col_essential'],
            ],
            [
                'name' => 'Bermuda Moletom Casual',
                'slug' => 'bermuda-moletom-casual',
                'sku_base' => 'BRM-MLT',
                'category' => 'cat_bermudas',
                'price' => 9990,
                'promotion_price' => 7990,
                'cost' => 3500,
                'short_description' => 'Bermuda de moletom confortável para o dia a dia.',
                'featured' => false,
                'is_new' => false,
                'has_sale' => true,
                'colors' => [
                    ['code' => 'gray', 'name' => 'Cinza', 'hex' => '#808080'],
                    ['code' => 'black', 'name' => 'Preto', 'hex' => '#000000'],
                ],
                'sizes' => ['P', 'M', 'G', 'GG'],
                'stock' => 25,
                'collections' => ['col_urban'],
            ],
            [
                'name' => 'Polo Clássica Piqué',
                'slug' => 'polo-classica-pique',
                'sku_base' => 'PLO-CLS',
                'category' => 'cat_polos',
                'price' => 14990,
                'cost' => 5500,
                'short_description' => 'Polo clássica em tecido piqué de alta qualidade.',
                'featured' => true,
                'is_new' => false,
                'has_sale' => false,
                'colors' => [
                    ['code' => 'white', 'name' => 'Branco', 'hex' => '#FFFFFF'],
                    ['code' => 'black', 'name' => 'Preto', 'hex' => '#000000'],
                    ['code' => 'navy', 'name' => 'Marinho', 'hex' => '#1C2B4A'],
                ],
                'sizes' => ['P', 'M', 'G', 'GG', 'XGG'],
                'stock' => 20,
                'collections' => ['col_classic', 'col_premium'],
            ],
            [
                'name' => 'Polo Sport Premium',
                'slug' => 'polo-sport-premium',
                'sku_base' => 'PLO-SPT',
                'category' => 'cat_polos',
                'price' => 13990,
                'cost' => 5000,
                'short_description' => 'Polo esportiva com tecnologia de absorção de suor.',
                'featured' => false,
                'is_new' => true,
                'has_sale' => false,
                'colors' => [
                    ['code' => 'gray', 'name' => 'Cinza', 'hex' => '#808080'],
                    ['code' => 'black', 'name' => 'Preto', 'hex' => '#000000'],
                ],
                'sizes' => ['P', 'M', 'G', 'GG'],
                'stock' => 18,
                'collections' => ['col_urban'],
            ],
            [
                'name' => 'Camiseta Oversized Premium',
                'slug' => 'camiseta-oversized-premium',
                'sku_base' => 'CMT-OVP',
                'category' => 'cat_camisetas_oversized',
                'price' => 11990,
                'cost' => 4800,
                'short_description' => 'Camiseta oversized em algodão premium pesado 320g.',
                'featured' => false,
                'is_new' => true,
                'has_sale' => false,
                'colors' => [
                    ['code' => 'black', 'name' => 'Preto', 'hex' => '#000000'],
                    ['code' => 'white', 'name' => 'Branco', 'hex' => '#FFFFFF'],
                    ['code' => 'khaki', 'name' => 'Cáqui', 'hex' => '#C3B091'],
                ],
                'sizes' => ['P', 'M', 'G', 'GG'],
                'stock' => 15,
                'collections' => ['col_urban', 'col_premium'],
            ],
        ];

        $collectionIds = Collection::pluck('id', 'id')->toArray();

        foreach ($catalog as $data) {
            $productData = [
                'name' => $data['name'],
                'sku_base' => $data['sku_base'],
                'category_id' => $data['category'],
                'price_cents' => $data['price'],
                'cost_cents' => $data['cost'],
                'short_description' => $data['short_description'],
                'description' => '<p>'.$data['short_description'].'</p><p>Produto GUINU Atacadão — qualidade premium para o varejo e atacado.</p>',
                'brand' => 'GUINU',
                'status' => ProductStatus::Active->value,
                'featured' => $data['featured'],
                'is_new' => $data['is_new'],
                'has_sales' => $data['has_sale'],
                'channel' => 'retail',
                'weight_grams' => 300,
                'length_cm' => 30,
                'width_cm' => 20,
                'height_cm' => 5,
                'published_at' => now(),
            ];

            if ($data['has_sale'] && isset($data['promotion_price'])) {
                $productData['promotion_price_cents'] = $data['promotion_price'];
            }

            $product = Product::updateOrCreate(['slug' => $data['slug']], $productData);

            foreach ($data['colors'] as $colorDef) {
                ProductColor::firstOrCreate(
                    ['product_id' => $product->id, 'code' => $colorDef['code']],
                    ['name' => $colorDef['name'], 'hex' => $colorDef['hex']]
                );

                foreach ($data['sizes'] as $size) {
                    $sku = strtoupper($data['sku_base'].'-'.substr($colorDef['code'], 0, 3).'-'.$size);

                    $variant = ProductVariant::firstOrCreate(
                        ['product_id' => $product->id, 'color_code' => $colorDef['code'], 'size' => $size],
                        ['sku' => $sku, 'active' => true, 'min_stock' => 3]
                    );

                    InventoryItem::firstOrCreate(
                        ['variant_id' => $variant->id],
                        [
                            'product_id' => $product->id,
                            'sku' => $sku,
                            'on_hand' => $data['stock'],
                            'reserved' => 0,
                            'min_stock' => 3,
                        ]
                    );

                    $key = $data['slug'].'-'.$colorDef['code'].'-'.$size;
                    $this->variantData[$key] = [
                        'variant_id' => $variant->id,
                        'product_id' => $product->id,
                        'product_name' => $data['name'],
                        'sku' => $sku,
                        'color_name' => $colorDef['name'],
                        'size' => $size,
                        'price_cents' => $data['price'],
                    ];
                }
            }

            $toSync = array_values(array_filter(
                array_map(fn ($id) => $collectionIds[$id] ?? null, $data['collections'])
            ));

            if ($toSync) {
                $product->collections()->syncWithoutDetaching($toSync);
            }
        }
    }

    private function seedCoupons(): void
    {
        $coupons = [
            [
                'code' => 'BEMVINDO10',
                'name' => 'Boas-vindas 10%',
                'description' => '10% de desconto na primeira compra',
                'type' => CouponType::Percent->value,
                'value' => 10,
                'min_subtotal_cents' => 0,
                'channel' => 'retail',
                'usage_limit' => null,
                'per_customer_limit' => 1,
                'status' => 'active',
            ],
            [
                'code' => 'GUINU20',
                'name' => 'Desconto R$20',
                'description' => 'R$20 de desconto em compras acima de R$150',
                'type' => CouponType::Fixed->value,
                'value' => 2000,
                'min_subtotal_cents' => 15000,
                'channel' => 'retail',
                'usage_limit' => 500,
                'per_customer_limit' => 2,
                'status' => 'active',
            ],
            [
                'code' => 'FRETEGRATIS',
                'name' => 'Frete Grátis',
                'description' => 'Frete gratuito em qualquer compra',
                'type' => CouponType::FreeShipping->value,
                'value' => 0,
                'min_subtotal_cents' => 0,
                'channel' => 'retail',
                'usage_limit' => 100,
                'per_customer_limit' => 1,
                'status' => 'active',
            ],
            [
                'code' => 'VENCIDO15',
                'name' => 'Promo Encerrada',
                'description' => 'Cupom expirado para testes de validação',
                'type' => CouponType::Percent->value,
                'value' => 15,
                'min_subtotal_cents' => 0,
                'channel' => 'retail',
                'usage_limit' => 50,
                'per_customer_limit' => 1,
                'status' => 'active',
                'ends_at' => now()->subMonth(),
            ],
        ];

        foreach ($coupons as $data) {
            Coupon::firstOrCreate(['code' => $data['code']], $data);
        }
    }

    private function seedOrders(Customer $customer): ?Order
    {
        $scenarios = [
            [
                'number' => 'GN-000001',
                'status' => OrderStatus::AwaitingPayment,
                'payment_status' => PaymentStatus::Pending,
                'payment_method' => PaymentMethod::Pix,
                'paid_at' => null,
                'days_ago' => 1,
                'items' => ['camiseta-basica-premium-black-M', 'polo-classica-pique-white-G'],
            ],
            [
                'number' => 'GN-000002',
                'status' => OrderStatus::PaymentApproved,
                'payment_status' => PaymentStatus::Approved,
                'payment_method' => PaymentMethod::Pix,
                'paid_at' => now()->subDays(5),
                'days_ago' => 5,
                'items' => ['camiseta-dry-fit-active-black-G', 'calca-chino-elegante-navy-40'],
            ],
            [
                'number' => 'GN-000003',
                'status' => OrderStatus::InPreparation,
                'payment_status' => PaymentStatus::Approved,
                'payment_method' => PaymentMethod::Pix,
                'paid_at' => now()->subDays(10),
                'days_ago' => 10,
                'items' => ['camisa-social-slim-fit-white-M', 'bermuda-sarja-premium-khaki-38'],
            ],
            [
                'number' => 'GN-000004',
                'status' => OrderStatus::Shipped,
                'payment_status' => PaymentStatus::Approved,
                'payment_method' => PaymentMethod::Pix,
                'paid_at' => now()->subDays(20),
                'days_ago' => 20,
                'items' => ['calca-jeans-slim-fit-black-40', 'camiseta-basica-premium-navy-G'],
                'tracking_code' => 'SQ999888777BR',
            ],
            [
                'number' => 'GN-000005',
                'status' => OrderStatus::Delivered,
                'payment_status' => PaymentStatus::Approved,
                'payment_method' => PaymentMethod::Pix,
                'paid_at' => now()->subDays(35),
                'days_ago' => 35,
                'items' => ['polo-classica-pique-black-M', 'bermuda-moletom-casual-gray-M'],
            ],
            [
                'number' => 'GN-000006',
                'status' => OrderStatus::Canceled,
                'payment_status' => PaymentStatus::Canceled,
                'payment_method' => PaymentMethod::Pix,
                'paid_at' => null,
                'days_ago' => 2,
                'items' => ['camiseta-oversized-street-black-G'],
                'cancel_reason' => 'Cliente desistiu da compra.',
            ],
        ];

        $deliveredOrder = null;

        foreach ($scenarios as $scenario) {
            if (Order::where('number', $scenario['number'])->exists()) {
                if ($scenario['status'] === OrderStatus::Delivered) {
                    $deliveredOrder = Order::where('number', $scenario['number'])->first();
                }

                continue;
            }

            $items = $this->resolveItems($scenario['items']);
            $subtotal = (int) array_sum(array_column($items, 'price_cents'));
            $shippingCents = 1500;
            $totalCents = $subtotal + $shippingCents;

            $order = Order::create([
                'number' => $scenario['number'],
                'channel' => Channel::Retail->value,
                'status' => $scenario['status']->value,
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'customer_email' => $customer->email,
                'customer_cpf' => $customer->cpf,
                'customer_phone' => $customer->phone,
                'ship_recipient' => $customer->name,
                'ship_zip_code' => '01310100',
                'ship_street' => 'Avenida Paulista',
                'ship_number' => '1578',
                'ship_complement' => 'Apto 42',
                'ship_district' => 'Bela Vista',
                'ship_city' => 'São Paulo',
                'ship_state' => 'SP',
                'subtotal_cents' => $subtotal,
                'discount_cents' => 0,
                'payment_discount_cents' => 0,
                'shipping_cents' => $shippingCents,
                'interest_cents' => 0,
                'total_cents' => $totalCents,
                'shipping_method' => ShippingMethod::Pac->value,
                'shipping_deadline_days' => 7,
                'payment_method' => $scenario['payment_method']->value,
                'installments' => 1,
                'idempotency_key' => 'demo-'.$scenario['number'],
                'paid_at' => $scenario['paid_at'],
                'cancel_reason' => $scenario['cancel_reason'] ?? null,
                'canceled_at' => $scenario['status'] === OrderStatus::Canceled ? now()->subDays(2) : null,
                'is_test' => true,
                'created_at' => now()->subDays($scenario['days_ago']),
                'updated_at' => now()->subDays($scenario['days_ago']),
            ]);

            foreach ($items as $item) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $item['product_id'],
                    'variant_id' => $item['variant_id'],
                    'product_name' => $item['product_name'],
                    'sku' => $item['sku'],
                    'color_name' => $item['color_name'],
                    'size' => $item['size'],
                    'qty' => 1,
                    'unit_price_cents' => $item['price_cents'],
                    'list_price_cents' => $item['price_cents'],
                    'unit_cost_cents' => 0,
                    'discount_cents' => 0,
                    'total_cents' => $item['price_cents'],
                ]);
            }

            Payment::create([
                'order_id' => $order->id,
                'method' => $scenario['payment_method']->value,
                'status' => $scenario['payment_status']->value,
                'amount_cents' => $totalCents,
                'installments' => 1,
                'fee_cents' => 0,
                'pix_code' => 'GUINU-DEMO-PIX-'.strtoupper(substr($scenario['number'], -6)),
                'pix_expires_at' => $scenario['status'] === OrderStatus::AwaitingPayment
                    ? now()->addMinutes(30)
                    : now()->subDays(1),
                'idempotency_key' => 'pay:demo-'.$scenario['number'],
                'approved_at' => $scenario['paid_at'],
            ]);

            if (isset($scenario['tracking_code'])) {
                Shipment::create([
                    'order_id' => $order->id,
                    'method' => ShippingMethod::Pac->value,
                    'carrier' => 'Correios',
                    'tracking_code' => $scenario['tracking_code'],
                    'status' => ShipmentStatus::InTransit->value,
                    'price_cents' => $shippingCents,
                    'deadline_days' => 7,
                ]);
            }

            if ($scenario['status'] === OrderStatus::Delivered) {
                $deliveredOrder = $order;
            }
        }

        // Sincroniza o contador de número de pedido com os pedidos demo criados,
        // para o próximo checkout real não colidir com a unique `orders.number`.
        $maxNumber = (int) (DB::table('orders')
            ->where('number', 'like', 'GN-%')
            ->selectRaw('MAX(CAST(SUBSTRING(number, 4) AS UNSIGNED)) as max_num')
            ->value('max_num') ?? 0);
        DB::table('counters')->updateOrInsert(
            ['id' => 'order'],
            ['value' => $maxNumber, 'updated_at' => now()],
        );

        return $deliveredOrder;
    }

    /** @return array<array{variant_id: string, product_id: string, product_name: string, sku: string, color_name: string, size: string, price_cents: int}> */
    private function resolveItems(array $keys): array
    {
        $items = [];

        foreach ($keys as $key) {
            // key: {slug}-{color_code}-{size}  e.g. camiseta-basica-premium-black-M
            $parts = explode('-', $key);
            $size = array_pop($parts);
            $colorCode = array_pop($parts);
            $slug = implode('-', $parts);

            $data = $this->variantData[$slug.'-'.$colorCode.'-'.$size] ?? null;

            if ($data !== null) {
                $items[] = $data;
            }
        }

        return $items;
    }

    private function seedReviews(Customer $customer, ?Order $deliveredOrder): void
    {
        if (! $deliveredOrder) {
            return;
        }

        $reviews = [
            [
                'slug' => 'camiseta-basica-premium',
                'rating' => 5,
                'title' => 'Excelente qualidade!',
                'body' => 'Tecido muito bom, lavou várias vezes e não desbotou. O caimento é perfeito, nem apertado nem folgado. Recomendo muito!',
            ],
            [
                'slug' => 'polo-classica-pique',
                'rating' => 5,
                'title' => 'Melhor polo que já comprei',
                'body' => 'Acabamento impecável, piqué de alta qualidade. Já comprei em três cores diferentes. Vale cada centavo.',
            ],
            [
                'slug' => 'calca-jeans-slim-fit',
                'rating' => 4,
                'title' => 'Ótima calça jeans',
                'body' => 'Qualidade boa, o tamanho veio certinho conforme a tabela. Apenas o prazo de entrega foi um pouco mais longo que o esperado.',
            ],
            [
                'slug' => 'camiseta-dry-fit-active',
                'rating' => 5,
                'title' => 'Perfeita para treinos',
                'body' => 'Uso para academia todos os dias. A tecnologia dry-fit funciona muito bem, absorve o suor e seca rápido. Recomendo!',
            ],
            [
                'slug' => 'bermuda-sarja-premium',
                'rating' => 4,
                'title' => 'Bermuda com ótimo acabamento',
                'body' => 'Material durável, costura bem feita. Os bolsos são funcionais. Recomendo para quem busca qualidade e durabilidade.',
            ],
        ];

        foreach ($reviews as $data) {
            $product = Product::where('slug', $data['slug'])->first();

            if (! $product) {
                continue;
            }

            Review::firstOrCreate(
                ['customer_id' => $customer->id, 'product_id' => $product->id],
                [
                    'order_id' => $deliveredOrder->id,
                    'author_name' => $customer->name,
                    'rating' => $data['rating'],
                    'title' => $data['title'],
                    'body' => $data['body'],
                    'status' => ReviewStatus::Approved->value,
                    'is_demo' => true,
                ]
            );
        }
    }

    private function seedNewsletterSubscribers(): void
    {
        $subscribers = [
            ['email' => 'ana.oliveira@email.com', 'days_ago' => 90],
            ['email' => 'marcos.santos@email.com', 'days_ago' => 75],
            ['email' => 'julia.ferreira@email.com', 'days_ago' => 60],
            ['email' => 'pedro.costa@email.com', 'days_ago' => 45],
            ['email' => 'carla.lima@email.com', 'days_ago' => 30],
            ['email' => 'rafael.alves@email.com', 'days_ago' => 20],
            ['email' => 'fernanda.souza@email.com', 'days_ago' => 15],
            ['email' => 'lucas.rodrigues@email.com', 'days_ago' => 10],
            ['email' => 'beatriz.silva@email.com', 'days_ago' => 5],
            ['email' => 'gabriel.martins@email.com', 'days_ago' => 2],
        ];

        foreach ($subscribers as $data) {
            NewsletterSubscriber::firstOrCreate(
                ['email' => $data['email']],
                [
                    'consent_at' => now()->subDays($data['days_ago']),
                    'source' => 'home',
                ]
            );
        }
    }

    private function seedBanners(): void
    {
        $banners = [
            [
                'placement' => 'hero',
                'title' => 'Nova Coleção Premium',
                'subtitle' => 'Peças selecionadas para o homem moderno',
                'eyebrow' => 'Lançamento 2025',
                'image_desktop' => 'https://placehold.co/1440x600/1C2B4A/FFFFFF?text=GUINU+Premium',
                'image_mobile' => 'https://placehold.co/768x500/1C2B4A/FFFFFF?text=GUINU+Premium',
                'image_alt' => 'Nova coleção Premium GUINU',
                'link' => '/colecoes/premium',
                'button_label' => 'Ver coleção',
                'text_tone' => 'light',
                'align' => 'left',
                'sort_order' => 1,
                'status' => 'active',
            ],
            [
                'placement' => 'hero',
                'title' => 'Moda Urbana',
                'subtitle' => 'Estilo para o cotidiano',
                'eyebrow' => null,
                'image_desktop' => 'https://placehold.co/1440x600/808080/FFFFFF?text=GUINU+Urban',
                'image_mobile' => 'https://placehold.co/768x500/808080/FFFFFF?text=GUINU+Urban',
                'image_alt' => 'Coleção Urban GUINU',
                'link' => '/colecoes/urban',
                'button_label' => 'Explorar',
                'text_tone' => 'light',
                'align' => 'right',
                'sort_order' => 2,
                'status' => 'active',
            ],
            [
                'placement' => 'secondary',
                'title' => 'Até 20% Off',
                'subtitle' => 'Peças selecionadas em promoção',
                'eyebrow' => 'Oferta especial',
                'image_desktop' => 'https://placehold.co/720x400/C3B091/000000?text=Ofertas+GUINU',
                'image_mobile' => 'https://placehold.co/400x300/C3B091/000000?text=Ofertas',
                'image_alt' => 'Ofertas especiais GUINU',
                'link' => '/categorias/ofertas',
                'button_label' => 'Ver ofertas',
                'text_tone' => 'dark',
                'align' => 'center',
                'sort_order' => 1,
                'status' => 'active',
            ],
        ];

        foreach ($banners as $data) {
            Banner::firstOrCreate(
                ['placement' => $data['placement'], 'title' => $data['title']],
                $data
            );
        }
    }
}
