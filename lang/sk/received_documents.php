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
        'fields' => [
            'name' => 'Názov',
            'slug' => 'Identifikátor',
            'color' => 'Farba',
            'description' => 'Popis',
            'is_active' => 'Aktívny',
        ],
        'hints' => [
            'slug' => 'Automaticky generované z názvu, ak nie je vyplnené',
        ],
    ],
];
