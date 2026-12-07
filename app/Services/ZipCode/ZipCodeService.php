<?php

namespace App\Services\ZipCode;

use App\Exceptions\DomainException;

class ZipCodeService
{
    // CEP prefix (2 digits) → state
    private static array $CEP_STATE_MAP = [
        '01' => 'SP', '02' => 'SP', '03' => 'SP', '04' => 'SP', '05' => 'SP',
        '06' => 'SP', '07' => 'SP', '08' => 'SP', '09' => 'SP', '10' => 'SP',
        '11' => 'SP', '12' => 'SP', '13' => 'SP', '14' => 'SP', '15' => 'SP',
        '16' => 'SP', '17' => 'SP', '18' => 'SP', '19' => 'SP',
        '20' => 'RJ', '21' => 'RJ', '22' => 'RJ', '23' => 'RJ', '24' => 'RJ',
        '25' => 'RJ', '26' => 'RJ', '27' => 'RJ', '28' => 'RJ',
        '29' => 'ES',
        '30' => 'MG', '31' => 'MG', '32' => 'MG', '33' => 'MG', '34' => 'MG',
        '35' => 'MG', '36' => 'MG', '37' => 'MG', '38' => 'MG', '39' => 'MG',
        '40' => 'BA', '41' => 'BA', '42' => 'BA', '43' => 'BA', '44' => 'BA',
        '45' => 'BA', '46' => 'BA', '47' => 'BA', '48' => 'BA',
        '49' => 'SE',
        '50' => 'PE', '51' => 'PE', '52' => 'PE', '53' => 'PE', '54' => 'PE',
        '55' => 'PE', '56' => 'PE',
        '57' => 'AL',
        '58' => 'PB',
        '59' => 'RN',
        '60' => 'CE', '61' => 'CE', '62' => 'CE', '63' => 'CE',
        '64' => 'PI',
        '65' => 'MA', '66' => 'MA',
        '67' => 'PA', '68' => 'PA', '69' => 'AM',
        '70' => 'DF', '71' => 'DF', '72' => 'DF', '73' => 'GO',
        '74' => 'GO', '75' => 'GO', '76' => 'GO',
        '77' => 'TO',
        '78' => 'MT',
        '79' => 'MS',
        '80' => 'PR', '81' => 'PR', '82' => 'PR', '83' => 'PR', '84' => 'PR',
        '85' => 'PR', '86' => 'PR', '87' => 'PR',
        '88' => 'SC', '89' => 'SC',
        '90' => 'RS', '91' => 'RS', '92' => 'RS', '93' => 'RS', '94' => 'RS',
        '95' => 'RS', '96' => 'RS', '97' => 'RS', '98' => 'RS', '99' => 'RS',
    ];

    /**
     * @return array{zipCode:string,state:string,city:string|null,street:string|null,district:string|null,demo:bool}
     */
    public static function lookup(string $cep): array
    {
        $digits = preg_replace('/\D/', '', $cep);

        if (strlen($digits) !== 8 || $digits === '00000000') {
            throw DomainException::notFound('Não entregamos neste CEP. Confira o número.');
        }

        $prefix = substr($digits, 0, 2);
        $state = static::$CEP_STATE_MAP[$prefix] ?? null;

        if ($state === null) {
            throw DomainException::notFound('Não entregamos neste CEP. Confira o número.');
        }

        return [
            'zipCode' => $digits,
            'state' => $state,
            'city' => null,
            'street' => null,
            'district' => null,
            'demo' => true,
        ];
    }
}
