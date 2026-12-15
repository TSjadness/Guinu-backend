<?php

namespace App\Support;

use App\Models\Settings;

/**
 * Perfil público da loja (identidade, contato, redes e pontos de retirada).
 * Persistido em `settings.store`; quando ausente, cai nos valores padrão.
 */
class StoreProfile
{
    /**
     * @return array<string,mixed>
     */
    public static function defaults(): array
    {
        return [
            'name' => 'GUINU ATACADÃO',
            'description' => 'Atacado e varejo de moda country, camisas, calças e camisetas, direto de Santa Cruz do Capibaribe (PE).',
            'legalName' => 'GUINU ATACADÃO LTDA',
            'cnpj' => '42.044.752/0001-02',
            'stateRegistration' => '',
            'address' => [
                'zipCode' => '55195021',
                'street' => 'Rua São Paulo',
                'number' => '780',
                'complement' => '',
                'district' => 'Cruz Alta',
                'city' => 'Santa Cruz do Capibaribe',
                'state' => 'PE',
            ],
            'email' => '',
            'phone' => '81994424557',
            'whatsapp' => '5581994424557',
            'serviceHours' => 'WhatsApp: das 8h às 20h · Site: 24 horas',
            'socials' => [
                'instagram' => 'https://www.instagram.com/guinuatacadao',
                'tiktok' => 'https://www.tiktok.com/@guinuatacadao',
            ],
            'pickupPoints' => [
                ['id' => 'toritama', 'name' => 'Toritama (PE)', 'address' => 'Setor 1, Fila A, Banco 001/002', 'schedule' => 'Toda quinta-feira, das 6h às 11h'],
                ['id' => 'santa-cruz', 'name' => 'Santa Cruz do Capibaribe (PE)', 'address' => 'Calçadão do Moda Center, Portão 10, Setor Azul, Quiosque 1-4', 'schedule' => 'Toda sexta-feira, das 6h às 11h30'],
            ],
            'logoDark' => '',
            'logoLight' => '',
        ];
    }

    /**
     * Perfil atual: valores persistidos sobre os padrões.
     *
     * @return array<string,mixed>
     */
    public static function current(?Settings $settings = null): array
    {
        $settings ??= Settings::find('main');
        $stored = $settings?->store ?? [];

        $defaults = static::defaults();
        $address = array_merge($defaults['address'], $stored['address'] ?? []);

        return array_merge($defaults, $stored, ['address' => $address]);
    }
}
