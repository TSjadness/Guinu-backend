<?php

const BR_STATES = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];

if (! function_exists('cleanText')) {
    /**
     * Remove control characters (0x00–0x1F, 0x7F) and trim.
     */
    function cleanText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $value));
    }
}
