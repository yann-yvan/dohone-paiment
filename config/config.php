<?php
return [
    /*
     * Start transaction
     *
     * rLocale : le choix de la langue. fr ou en
     *
      method : Ceci est optionnel. Si vous souhaitez que votre API n’affiche que certains opérateurs,
      vous pouvez préciser ces opérateurs ici. 1=MTN, 2=Orange, 3=Express Union, 5=Visa via UBA,
      10=Dohone, 14= Visa via Wari,15=Wari card,16=VISA/MASTERCARD, 17=YUP.
     */

    'merchantToken'   => 'XXXXXXXX',
    'currency'        => 'XAF',
    'projectName'     => env('APP_NAME', "Dohone"),
    'projectLogo'     => 'assets/images/logo.png',
    'endPage'         => env('APP_URL', "http://localhost"),
    'payInNotifyPage' => env('APP_URL', "http://localhost"),
    'cancelPage'      => env('APP_URL', "http://localhost"),
    'language'        => 'fr',

    /*
    |--------------------------------------------------------------------------
    | METHOD OF PAYMENT
    |--------------------------------------------------------------------------
    |
    | Ceci est optionnel. Si vous souhaitez que votre API n’affiche que certains opérateurs,
    | vous pouvez préciser ces opérateurs ici. 1=MTN, 2=Orange, 3=Express Union, 5=Visa via UBA,
    | 10=Dohone, 14= Visa via Wari,15=Wari card,16=VISA/MASTERCARD, 17=YUP.
    |
    */
    'method'          => '1, 2, 3, 10, 17',


    'numberNotifs'       => 5,
    'payInUrl'           => env("DOHONE_SANDBOX", false) ? 'https://www.my-dohone.com/dohone-sandbox/pay' : 'https://www.my-dohone.com/dohone/pay',

    /*
     * Hashing code of the Dohone account (profile page): one code per account, it checks the pay-in and payout
     * notifications (Dohone\Gateway\Notification). A published config that sets it keeps working.
     */
    'payOutHashCode'     => env('DOHONE_MERCHANT_HASH', 'XXXXXXXX'),
    'payOutPhoneAccount' => 'XXXXXXXX',
    'payOutNotifyPage'   => env('APP_URL', "http://localhost"),
    'payOutUrl'          => env("DOHONE_SANDBOX", false) ? 'https://www.my-dohone.com/dohone-sandbox/transfert' : 'https://www.my-dohone.com/dohone/transfert',

    /*
    |--------------------------------------------------------------------------
    | API EXCHANGE (tutorial v1.1.12) : payout (cash_in), pay-in (bill_new, request_to_pay)
    |--------------------------------------------------------------------------
    |
    | OAuth2 with the login and password of the Dohone account. The
    | notifications are checked with payOutHashCode (hashing code of the account).
    |
    */
    'apiUrl'             => env('DOHONE_API_URL', env("DOHONE_SANDBOX", false) ? 'https://www.my-dohone.com/dohone-sandbox/api-exchange/sandbox' : 'https://www.my-dohone.com/dohone/api-exchange/live'),
    'apiUsername'        => env('DOHONE_API_USERNAME'),
    'apiPassword'        => env('DOHONE_API_PASSWORD'),
    'apiClientId'        => env('DOHONE_API_CLIENT_ID', 'restapp'),
    'apiClientSecret'    => env('DOHONE_API_CLIENT_SECRET', 'restapp'),
    'apiTimeout'         => env('DOHONE_API_TIMEOUT', 100),
    // Who answers the status requests: merchantmanager (merchant account), tpemanager (POS), mobilemanager (others)
    'apiManager'         => env('DOHONE_API_MANAGER', 'merchantmanager'),
];
