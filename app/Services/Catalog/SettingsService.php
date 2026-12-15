<?php

namespace App\Services\Catalog;

use App\Models\Settings;

class SettingsService
{
    private static ?Settings $cached = null;

    public static function main(): Settings
    {
        if (static::$cached === null) {
            $row = Settings::where('id', 'main')->first();
            if ($row) {
                static::$cached = $row;
            } else {
                static::$cached = new Settings(['id' => 'main']);
            }
        }

        return static::$cached;
    }

    public static function flush(): void
    {
        static::$cached = null;
    }

    public static function payments(): array
    {
        return array_merge(static::defaultPayments(), static::main()->payments ?? []);
    }

    public static function shipping(): array
    {
        return array_merge(static::defaultShipping(), static::main()->shipping ?? []);
    }

    public static function returns(): array
    {
        return array_merge(['windowDays' => 30], static::main()->returns ?? []);
    }

    public static function checkout(): array
    {
        return array_merge(['guestCheckout' => true], static::main()->checkout ?? []);
    }

    public static function appearance(): array
    {
        $s = static::main();

        return [
            'announcements' => $s->announcements ?? [],
            'benefits' => $s->benefits ?? [],
            'homeSections' => $s->home_sections ?? [],
            'featuredCollectionIds' => [],
        ];
    }

    private static function defaultPayments(): array
    {
        return [
            'enabledMethods' => ['pix', 'credit_card'],
            'pixDiscountPercent' => 5,
            'pixExpirationMinutes' => 30,
            'cardReservationMinutes' => 15,
            'maxInstallments' => 6,
            'interestFreeInstallments' => 3,
            'monthlyInterestPercent' => 2.49,
            'minInstallmentCents' => 5000,
            // Gateway Mercado Pago. Credenciais (accessToken/webhookSecret) são
            // cifradas em repouso; a publicKey fica em claro (usada no frontend).
            'gateway' => [
                'provider' => 'mercadopago',
                'environment' => 'sandbox',
                'publicKey' => null,
                'accessToken' => null,
                'webhookSecret' => null,
            ],
        ];
    }

    private static function defaultShipping(): array
    {
        return [
            // Transportadora ativa: 'superfrete' | 'melhorenvio' | 'demo' (tabela interna)
            // | 'auto' (SuperFrete quando houver token, senão demo). 'provider' é
            // mantido por compatibilidade com configs antigas.
            'carrier' => 'auto',
            'provider' => 'auto',
            'carriers' => [
                'superfrete' => ['environment' => 'sandbox', 'token' => null, 'webhookSecret' => null],
                'melhorenvio' => ['environment' => 'sandbox', 'token' => null, 'webhookSecret' => null],
            ],
            'origin' => [
                'name' => 'Guinnu Atacadão',
                'zipCode' => '01153000',
                'address' => 'Rua do Remetente',
                'number' => '',
                'complement' => '',
                'district' => 'Centro',
                'city' => 'São Paulo',
                'state' => 'SP',
            ],
            'handlingDays' => 1,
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
        ];
    }
}
