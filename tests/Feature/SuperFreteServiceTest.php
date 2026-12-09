<?php

namespace Tests\Feature;

use App\Exceptions\DomainException;
use App\Services\Shipping\SuperFreteService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SuperFreteServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.superfrete', [
            'base_url' => 'https://sandbox.superfrete.com',
            'token' => 'test-token',
            'user_agent' => 'Guinnu Atacadao (test@example.com)',
            'timeout' => 20,
        ]);
    }

    public function test_calculate_sends_expected_payload_and_headers(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/calculator' => Http::response([
                ['id' => 1, 'name' => 'PAC', 'price' => 18.61, 'has_error' => false],
            ], 200),
        ]);

        $quotes = SuperFreteService::calculate(
            fromZip: '01153-000',
            toZip: '20020050',
            package: ['weight' => 0.3, 'height' => 2, 'width' => 11, 'length' => 16],
            services: '1,2',
        );

        $this->assertSame('PAC', $quotes[0]['name']);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://sandbox.superfrete.com/api/v0/calculator'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer test-token')
                && $request->hasHeader('User-Agent', 'Guinnu Atacadao (test@example.com)')
                && $request['from']['postal_code'] === '01153000' // normalizado
                && $request['to']['postal_code'] === '20020050'
                && $request['services'] === '1,2'
                && $request['package']['weight'] === 0.3;
        });
    }

    public function test_create_label_defaults_platform_and_returns_pending(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/cart' => Http::response([
                'id' => 'r8p3dhqjn4I0tBpnvkpU',
                'price' => 34.27,
                'status' => 'pending',
            ], 200),
        ]);

        $label = SuperFreteService::createLabel([
            'from' => ['postal_code' => '20020050'],
            'to' => ['postal_code' => '01153000'],
            'service' => 1,
            'volumes' => ['height' => 2, 'width' => 11, 'length' => 16, 'weight' => 0.3],
        ]);

        $this->assertSame('pending', $label['status']);

        Http::assertSent(fn (Request $request) => $request['platform'] === 'Guinnu Atacadao');
    }

    public function test_pay_label_posts_orders_to_checkout(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/checkout' => Http::response([
                'success' => true,
                'purchase' => ['id' => 'r8p3dhqjn4I0tBpnvkpU', 'status' => 'paid', 'orders' => []],
            ], 200),
        ]);

        $result = SuperFreteService::payLabel('r8p3dhqjn4I0tBpnvkpU');

        $this->assertTrue($result['success']);
        $this->assertSame('paid', $result['purchase']['status']);
        Http::assertSent(fn (Request $request) => $request['orders'] === ['r8p3dhqjn4I0tBpnvkpU']);
    }

    public function test_print_tag_returns_pdf_url(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/tag/print' => Http::response([
                'url' => 'https://sandbox.superfrete.com/_etiqueta/pdf/abc',
            ], 200),
        ]);

        $url = SuperFreteService::printTag(['01JK6D99A7SVYXV03C3ZFS7CXA']);

        $this->assertSame('https://sandbox.superfrete.com/_etiqueta/pdf/abc', $url);
        Http::assertSent(fn (Request $request) => $request['orders'] === ['01JK6D99A7SVYXV03C3ZFS7CXA']);
    }

    public function test_order_info_returns_tracking(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/order/info/*' => Http::response([
                'id' => 'JlmCKlsK7G471C4ChJYX',
                'tracking' => 'EC451638075BR',
                'status' => 'posted',
            ], 200),
        ]);

        $info = SuperFreteService::orderInfo('JlmCKlsK7G471C4ChJYX');

        $this->assertSame('EC451638075BR', $info['tracking']);
    }

    public function test_cancel_sends_order_wrapper(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/order/cancel' => Http::response([
                'JlmCKlsK7G471C4ChJYX' => ['canceled' => true],
            ], 200),
        ]);

        SuperFreteService::cancel('JlmCKlsK7G471C4ChJYX', 'Pedido devolvido');

        Http::assertSent(function (Request $request) {
            return $request['order']['id'] === 'JlmCKlsK7G471C4ChJYX'
                && $request['order']['description'] === 'Pedido devolvido';
        });
    }

    public function test_balance_reads_user_endpoint(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/user' => Http::response([
                'id' => 'abc',
                'balance' => 1763.04,
            ], 200),
        ]);

        $this->assertSame(1763.04, SuperFreteService::balance());
    }

    public function test_missing_token_throws_business_rule(): void
    {
        config()->set('services.superfrete.token', null);

        $this->expectException(DomainException::class);

        SuperFreteService::user();
    }

    public function test_unauthorized_response_maps_to_unauthenticated(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/user' => Http::response(['message' => 'Token inválido'], 401),
        ]);

        try {
            SuperFreteService::user();
            $this->fail('Esperava DomainException.');
        } catch (DomainException $e) {
            $this->assertSame(401, $e->httpStatus());
            $this->assertSame('Token inválido', $e->getMessage());
        }
    }

    public function test_error_response_on_checkout_maps_to_domain_exception(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/checkout' => Http::response(
                ['error' => 'Saldo insuficiente na carteira.'], 400
            ),
        ]);

        try {
            SuperFreteService::payLabel('abc');
            $this->fail('Esperava DomainException.');
        } catch (DomainException $e) {
            $this->assertSame('Saldo insuficiente na carteira.', $e->getMessage());
        }
    }
}
