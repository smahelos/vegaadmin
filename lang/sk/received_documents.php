<?php

return [
    'entity' => [
        'singular' => 'Výdavok',
        'plural' => 'Výdavky',
    ],
    'types' => [
        'received_invoice' => 'Prijatá faktúra',
        'receipt' => 'Pokladničný doklad',
        'other_expense' => 'Ostatný výdavok',
    ],
    'fields' => [
        'type' => 'Typ',
        'user_id' => 'Vlastník',
        'supplier' => 'Dodávateľ',
        'customer' => 'Odberateľ',
        'number' => 'Číslo dokladu',
        'reference' => 'Referencia',
        'date' => 'Dátum',
        'issue_date' => 'Dátum vyhotovenia',
        'tax_point_date' => 'Dátum dodania',
        'expense_date' => 'Dátum výdavku',
        'received_date' => 'Dátum doručenia',
        'due_date' => 'Dátum splatnosti',
        'is_customer_vat_payer' => 'Odberateľ je platiteľ DPH',
        'is_supplier_vat_payer' => 'Dodávateľ je platiteľ DPH',
        'vat_lines' => 'Rekapitulácia DPH',
        'total' => 'Spolu',
        'currency' => 'Mena',
        'lines' => 'Rozpis podľa kategórií',
        'note' => 'Poznámka',
        'attachments' => 'Prílohy',
    ],
    'lines' => [
        'fields' => [
            'description' => 'Popis',
            'category' => 'Kategória',
            'small_asset' => 'Drobný majetok',
            'rate' => 'Sadzba DPH',
            'amount' => 'Základ alebo suma',
        ],
    ],
    'vat_lines' => [
        'fields' => [
            'rate' => 'Sadzba DPH',
            'base' => 'Základ',
            'vat' => 'DPH',
        ],
    ],
    'messages' => [
        'limit_exceeded' => 'Dosiahli ste mesačný limit výdavkov svojho tarifu (:limit).',
    ],
    'categories' => [
        'entity' => [
            'singular' => 'Kategória výdavku',
            'plural' => 'Kategórie výdavkov',
        ],
        'titles' => [
            'index' => 'Kategórie výdavkov',
            'remove' => 'Odstrániť kategóriu',
        ],
        'filters' => [
            'active' => 'Aktívne',
            'archived' => 'Archivované',
        ],
        'fields' => [
            'name' => 'Názov',
        ],
        'hints' => [
            'index' => 'Kategórie rozdeľujú výdavky podľa toho, za čo ste platili. Kategória, ktorú už používajú výdavky, sa pri odstránení archivuje a výdavky si ju ponechajú.',
        ],
        'placeholders' => [
            'name' => 'Napríklad Školenia',
        ],
        'actions' => [
            'create' => 'Pridať kategóriu',
            'rename' => 'Premenovať',
            'remove' => 'Odstrániť',
            'restore' => 'Obnoviť',
        ],
        'messages' => [
            'created' => 'Kategória bola pridaná.',
            'updated' => 'Kategória bola premenovaná.',
            'deleted' => 'Kategória bola zmazaná.',
            'archived' => 'Kategóriu používajú výdavky, preto bola archivovaná. V prehľade „Archivované“ ju môžete obnoviť.',
            'restored' => 'Kategória bola obnovená.',
            'none' => 'Nemáte žiadnu aktívnu kategóriu.',
            'none_archived' => 'Nemáte žiadnu archivovanú kategóriu.',
            'remove_confirm' => 'Kategória „:name“ bude zmazaná. Ak ju používajú výdavky, bude namiesto toho archivovaná a výdavky si ju ponechajú.',
        ],
        'validation' => [
            'name_taken' => 'Kategóriu s týmto názvom už máte.',
            'name_taken_archived' => 'Tento názov má archivovaná kategória. Obnovte ju v prehľade „Archivované“.',
            'archived' => 'Archivovanú kategóriu nie je možné vybrať. Obnovte ju v kategóriách výdavkov.',
        ],
        // Created once for a new account and then the user's own text (PRD_RECEIVED_DOCUMENTS section 5)
        'defaults' => [
            'materials' => 'Materiál a tovar',
            'services' => 'Služby',
            'rent_and_energy' => 'Nájom a energie',
            'phone_and_internet' => 'Telefón a internet',
            'software' => 'Softvér a predplatné',
            'travel' => 'Cestovné a doprava',
            'fuel' => 'Pohonné hmoty',
            'marketing' => 'Marketing',
            'insurance' => 'Poistenie',
            'fees' => 'Poplatky',
            'office_supplies' => 'Kancelárske potreby',
            'other' => 'Ostatné',
        ],
    ],
];
