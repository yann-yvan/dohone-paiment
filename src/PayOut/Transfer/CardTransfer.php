<?php


namespace Dohone\PayOut\Transfer;


/**
 * Payout to a card or a bank account: same cash_in request, the operator ID (tomember) gives the destination
 * (Gimac banks, 303 Access Mastercard, 304 UBA Prepaid, ...) and the receiver account is the card number or IBAN.
 */
class CardTransfer extends DohoneTransfer
{

    protected function validatorRules()
    {
        return [];
    }
}
