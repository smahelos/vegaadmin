<?php

return [
    'entity' => [
        'singular' => 'Výdavok',
        'plural' => 'Výdavky',
    ],
    'titles' => [
        'index' => 'Výdavky',
        'empty' => 'Zatiaľ nemáte žiadne výdavky.',
        'delete' => 'Zmazať výdavok',
        'create' => 'Nový výdavok',
        'edit' => 'Upraviť výdavok',
    ],
    'filters' => [
        'all_types' => 'Všetky typy',
    ],
    'sections' => [
        'document' => 'Doklad',
    ],
    'hints' => [
        'tax_point_date' => 'Nevyplnený dátum dodania sa doplní dátumom vyhotovenia.',
        'receipt_total' => 'Pri účtenke zadajte celkovú sumu každej sadzby, základ a DPH sa dopočítajú. Ak účtenka uvádza základ a DPH, prepíšte ich podľa nej.',
        'lines' => 'Kým má výdavok jeden riadok, preberá ten sumu celého dokladu. Pre viac kategórií výdavok rozdeľte na viac riadkov; pri doklade s DPH súčet základov riadkov každej sadzby zodpovedá rekapitulácii.',
        'attachments' => 'PDF, JPG alebo PNG, každý súbor do 10 MB.',
    ],
    'placeholders' => [
        'category' => 'Vyberte kategóriu',
    ],
    'actions' => [
        'back_to_list' => 'Späť na zoznam výdavkov',
        'download_attachment' => 'Príloha :number',
        'create' => 'Nový výdavok',
        'add_line' => 'Pridať riadok',
        'remove_line' => 'Odobrať riadok',
        'add_vat_line' => 'Pridať sadzbu',
        'remove_vat_line' => 'Odobrať sadzbu',
        'remove_attachment' => 'Odobrať',
        'upload_attachments' => 'Nahrať prílohy',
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
        'payee' => 'Príjemca platby',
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
            'total' => 'Spolu s DPH',
        ],
    ],
    'messages' => [
        'limit_exceeded' => 'Dosiahli ste mesačný limit výdavkov svojho tarifu (:limit).',
        'deleted' => 'Výdavok bol zmazaný.',
        'confirm_delete' => 'Výdavok bude zmazaný aj s prílohami a nebude ho možné obnoviť. Platiteľ DPH musí daňové doklady o prijatých plneniach uchovávať 10 rokov od konca zdaňovacieho obdobia, v ktorom bolo plnenie uskutočnené (§ 35 českého zákona o DPH).',
        'no_attachments' => 'Výdavok nemá žiadne prílohy.',
        'created' => 'Výdavok bol uložený.',
        'updated' => 'Výdavok bol upravený.',
    ],
    'validation' => [
        'lines_do_not_match_total' => 'Súčet súm riadkov nezodpovedá celkovej sume dokladu.',
        'lines_do_not_match_vat_summary' => 'Súčet základov riadkov každej sadzby musí zodpovedať základu sadzby v rekapitulácii DPH a každý riadok musí mať sadzbu z rekapitulácie.',
        'receipt_above_limit' => 'Účtenka (zjednodušený daňový doklad) môže znieť najviac na 10 000 CZK. Vyšší výdavok zadajte ako prijatú faktúru.',
        'duplicate' => 'Doklad s týmto číslom od rovnakého dodávateľa už máte.',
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
