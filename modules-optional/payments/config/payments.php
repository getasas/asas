<?php

declare(strict_types=1);

return [
    /* Active gateway: stub | moyasar | tap | hyperpay | paytabs | stripe. `stub` is refused when the app runs in production. */
    'driver' => env('PAYMENTS_DRIVER', 'stub'),

    /* No currency key here: payments are in the project currency, config('project.currency') (PROJECT_CURRENCY; Saudi Arabia: SAR). A request in another currency is refused (422). */

    /*
     * Where the gateway sends the customer back after paying (success and cancel). Never taken from the client.
     * Unset and empty (`PAYMENTS_RETURN_URL=`, which the installer writes) both mean <APP_URL>/payments/return: env()
     * gives "" for a variable that is set but empty, so the fallback is `?:`, not env()'s own default argument.
     */
    'return_url' => env('PAYMENTS_RETURN_URL') ?: rtrim((string) (env('APP_URL') ?: 'http://localhost'), '/').'/payments/return',

    /* Smallest amount a client may ask for, in minor units. */
    'min_amount' => 100,

    /*
     * auto: the money is taken when the customer pays. manual: the payment is only authorized (money held), and the
     * app captures or voids it later (PaymentService::capture / void). Install option; refused at boot when the
     * driver cannot do it (moyasar and stub can). Capture within the gateway's authorization window.
     */
    'capture' => env('PAYMENTS_CAPTURE', 'auto'),

    /*
     * off: every payment is the platform's. on (marketplace): each payment says which part goes to which gateway
     * destination (sub-merchant) and the gateway pays them out; the app never holds their money. Install option;
     * Tap only, refused at boot with any other driver. PaymentService::create() then needs a split (`[]` = platform only).
     */
    'split' => env('PAYMENTS_SPLIT', 'off'),

    /*
     * off: no card is kept. on: a customer who agrees can have the card of a payment saved (the gateway's token, never the
     * number) and a module can charge it later without them (PaymentService::chargeSaved). Install option, legal weight:
     * charging a person who is not there needs their recorded consent. Refused at boot when the driver cannot do it
     * (stub, tap and moyasar can). `card_consent_version` names the wording the customer agreed to; it is stored with each card.
     */
    'saved_cards'          => env('PAYMENTS_SAVED_CARDS', 'off'),
    'card_consent_version' => env('PAYMENTS_CARD_CONSENT_VERSION', '1'),

    /*
     * Who bears the fee the gateway keeps on each payment. platform (default): it comes out of the platform's commission.
     * provider: it is deducted from the destinations' parts, pro rata (a payment with no split stays with the platform).
     * Install option; the choice is recorded on each payment, so changing it never re-states past ones.
     */
    'fees' => env('PAYMENTS_FEES', 'platform'),

    /* The stub driver reports a fake fee of this percent of the amount; 0 (default) = none, so other modules' totals stay exact. meta.stub_fee on a payment overrides it with minor units. */
    'stub_fee_percent' => env('PAYMENTS_STUB_FEE_PERCENT', '0'),

    /* What the stub answers when a saved card is charged: paid (default) | declined | pending | refused | timeout. Stub only: the stub driver does not exist in production, so the key is never read there. */
    'stub_charge' => env('PAYMENTS_STUB_CHARGE', 'paid'),

    /*
     * Payment methods offered to the customer, comma separated: card, mada, applepay, stcpay. Runtime config, not an
     * install option: the gateway dashboard must have them enabled too. Sent to drivers that take a method list.
     */
    'methods' => env('PAYMENTS_METHODS', 'card,mada,applepay'),

    /*
     * Production gate: `driver:feature` pairs proven against the gateway's sandbox, comma separated
     * (moyasar:pay,moyasar:refund). A pair not listed is refused in production. The older MOYASAR_TESTED=true
     * style flags below still count for `pay`.
     */
    'tested' => env('PAYMENTS_TESTED', ''),

    /* payments:resolve-refund default: settle refunds left pending (in doubt) longer than this many minutes. */
    'resolve_refunds_after_minutes' => 10,

    /* A webhook event left `processing` longer than this (a worker died) may be claimed by the next delivery. */
    'webhook_stale_seconds' => 300,

    /* payments:reconcile default: re-fetch pending payments older than this many minutes. */
    'reconcile_after_minutes' => 15,

    /*
     * A payment whose create got no answer (in doubt) and whose charge the gateway still does not list after this many
     * minutes is marked failed: no charge made then can still be paid. Tap: a charge expires 30 minutes after it is made
     * by default, at most 60 (developers.tap.company/reference/charges, transaction.expiry); 90 leaves room. Raise it for
     * a gateway with longer-lived payment pages.
     */
    'in_doubt_fail_after_minutes' => 90,

    /*
     * Removed from every gateway payload before it is stored (payment_events.payload) and masked in logs and
     * error messages (Support\PayloadScrubber). Keys match case-insensitively at any depth.
     * secret_keys: values that authenticate a webhook. personal_blocks: whole blocks a gateway echoes back.
     * personal_suffixes: any key ending in one of these once non-letters are removed (CustomerEmail, buyer_phone).
     */
    'scrub' => [
        'secret_keys'       => ['secret_token', 'tamaraToken', 'signature', 'hmac', 'hashstring', 'authorization', 'webhook_secret'],
        'personal_blocks'   => ['buyer', 'consumer', 'customer', 'billing', 'shipping', 'shipping_address', 'billing_address', 'shipping_details', 'customer_details', 'card', 'name', 'source'],
        'personal_suffixes' => ['email', 'phone', 'mobile', 'givenname', 'surname', 'firstname', 'lastname', 'fullname', 'holder', 'dob', 'birthdate', 'dateofbirth', 'iban', 'ipaddress', 'nationalid'],
    ],

    /* Page size of the admin list: default and hard cap. */
    'per_page'     => 20,
    'max_per_page' => 100,

    /*
     * Every driver below was written from public API documentation and verified with Http::fake only.
     * In production a driver is refused until its `*_TESTED` flag is true, which you set only after a
     * real sandbox payment and a real webhook went through it.
     */
    'drivers' => [
        'stub' => [],

        'moyasar' => [
            'secret_key'      => env('MOYASAR_SECRET_KEY'),
            'webhook_secret'  => env('MOYASAR_WEBHOOK_SECRET'), // the secret_token set on the Moyasar webhook
            'publishable_key' => env('MOYASAR_PUBLISHABLE_KEY'), // manual capture: handed to the client's Moyasar form
            'base_url'        => 'https://api.moyasar.com/v1',
            'tested'          => (bool) env('MOYASAR_TESTED', false),
        ],

        'tap' => [
            'secret_key' => env('TAP_SECRET_KEY'), // also signs webhooks (hashstring header)
            'base_url'   => 'https://api.tap.company/v2',
            'tested'     => (bool) env('TAP_TESTED', false),
        ],

        'hyperpay' => [
            'base_url'     => env('HYPERPAY_BASE_URL', 'https://eu-test.oppwa.com'), // live: https://eu-prod.oppwa.com
            'access_token' => env('HYPERPAY_ACCESS_TOKEN'),
            'entity_id'    => env('HYPERPAY_ENTITY_ID'),
            'webhook_key'  => env('HYPERPAY_WEBHOOK_KEY'), // hex secret that decrypts webhooks
            'tested'       => (bool) env('HYPERPAY_TESTED', false),
        ],

        'paytabs' => [
            'base_url'   => env('PAYTABS_BASE_URL', 'https://secure.paytabs.sa'), // region host
            'profile_id' => env('PAYTABS_PROFILE_ID'),
            'server_key' => env('PAYTABS_SERVER_KEY'),
            'tested'     => (bool) env('PAYTABS_TESTED', false),
        ],

        'stripe' => [
            'secret_key'     => env('STRIPE_SECRET_KEY'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
            'base_url'       => 'https://api.stripe.com/v1',
            'tolerance'      => 300, // seconds a webhook timestamp may be off
            'tested'         => (bool) env('STRIPE_TESTED', false),
        ],
    ],
];
