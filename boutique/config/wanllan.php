<?php

return [
    // Prix en GNF : hypothèses à valider avec les premiers commerçants (replica/launch/pricing.md).
    'prices' => [
        'merchant' => (int) env('WANLLAN_PRICE_MERCHANT', 50000),
        'pro' => (int) env('WANLLAN_PRICE_PRO', 100000),
        'setup' => (int) env('WANLLAN_PRICE_SETUP', 100000),
    ],

    // Où le commerçant paie son abonnement et écrit au support.
    'pay_orange_money' => env('WANLLAN_PAY_ORANGE_MONEY', '224620000000'),
    'pay_name' => env('WANLLAN_PAY_NAME', 'Wanllan'),
    'support_whatsapp' => env('WANLLAN_SUPPORT_WHATSAPP', '224620000000'),
    'support_hours' => env('WANLLAN_SUPPORT_HOURS', '8 h – 20 h, réponse en moins de 2 h'),

    // Éditeur du service, affiché dans les pages Conditions et Confidentialité.
    'legal_name' => env('WANLLAN_LEGAL_NAME', 'Mohamed Baldé'),
    'legal_city' => env('WANLLAN_LEGAL_CITY', 'Conakry, Guinée'),
    'contact_email' => env('WANLLAN_CONTACT_EMAIL'),

    // Rappel affiché dans l'espace commerçant avant la fin de l'abonnement.
    'reminder_days' => 3,

    // Aide à l'écriture par IA (formule Pro). La clé se pose avec « artisan wanllan:ia » ;
    // sans clé, la fonction n'apparaît nulle part.
    'ai' => [
        'key' => env('WANLLAN_AI_KEY'),
        'model' => env('WANLLAN_AI_MODEL'),
        'monthly_quota' => (int) env('WANLLAN_AI_MONTHLY_QUOTA', 60),
        'file' => null,
    ],

    // Alerte « nouvelle commande » (notifications de l'app installée). Sans ces variables,
    // la paire de clés est créée une fois et gardée dans storage/app/private/vapid.json.
    'vapid' => [
        'public' => env('WANLLAN_VAPID_PUBLIC'),
        'private' => env('WANLLAN_VAPID_PRIVATE'),
    ],
];
