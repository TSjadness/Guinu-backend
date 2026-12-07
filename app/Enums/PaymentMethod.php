<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Pix = 'pix';
    case CreditCard = 'credit_card';
    case DebitCard = 'debit_card';
    case Boleto = 'boleto';
    case InvoicedBoleto = 'invoiced_boleto';
}
