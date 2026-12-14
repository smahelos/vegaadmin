<?php

return [
    'sections' => [
        'document' => 'Údaje dokladu',
        'amounts' => 'Sumy, DPH a mena',
        'status' => 'Stav a kategória',
        'other' => 'Ostatné údaje a prílohy',
    ],
    'entity' => [
        'singular' => 'Výdavok',
        'plural' => 'Výdavky',
    ],
    'fields' => [
        'supplier' => 'Dodávateľ',
        'customer' => 'Odberateľ',
        'date' => 'Dátum',
        'amount' => 'Čiastka',
        'currency' => 'Mena',
        'category_id' => 'Kategória',
        'payment_method_id' => 'Spôsob platby',
        'reference_number' => 'Referenčné číslo',
        'description' => 'Popis',
        'receipt_file' => 'Doklad',
        'attachments' => 'Prílohy',
        'tax_rate' => 'Sadzba DPH',
        'tax_included' => 'Daň je súčasťou čiastky',
        'tax_amount' => 'DPH',
        'status_id' => 'Stav',
        'user_id' => 'Vlastník',
    ],
    'hints' => [
        'reference_number' => 'Napr. číslo faktúry, číslo dokladu atď.',
        'attachments' => 'Nahrajte doklad tak, ako ste ho dostali: PDF, JPG alebo PNG, každý súbor do 10 MB.',
        'tax_included' => 'Označte, ak je daň už zahrnutá v celkovej čiastke',
    ],
    'messages' => [
        'created' => 'Výdavok bol vytvorený.',
        'updated' => 'Výdavok bol upravený.',
        'limit_exceeded' => 'Dosiahli ste mesačný limit výdavkov svojho tarifu (:limit).',
    ],
    'filters' => [
        'date_range' => 'Obdobie',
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
