<?php

return [
    'sections' => [
        'document' => 'Údaje dokladu',
        'amounts' => 'Částky, DPH a měna',
        'status' => 'Stav a kategorie',
        'other' => 'Ostatní údaje a přílohy',
    ],
    'entity' => [
        'singular' => 'Výdaj',
        'plural' => 'Výdaje',
    ],
    'fields' => [
        'supplier' => 'Dodavatel',
        'customer' => 'Odběratel',
        'date' => 'Datum',
        'amount' => 'Částka',
        'currency' => 'Měna',
        'category_id' => 'Kategorie',
        'payment_method_id' => 'Způsob platby',
        'reference_number' => 'Referenční číslo',
        'description' => 'Popis',
        'receipt_file' => 'Doklad',
        'attachments' => 'Přílohy',
        'tax_rate' => 'Sazba DPH',
        'tax_included' => 'Daň je součástí částky',
        'tax_amount' => 'Částka daně',
        'status_id' => 'Stav',
        'user_id' => 'Vlastník',
    ],
    'hints' => [
        'reference_number' => 'Např. číslo faktury, číslo účtenky apod.',
        'attachments' => 'Nahrajte doklad tak, jak jste ho obdrželi: PDF, JPG nebo PNG, každý soubor do 10 MB.',
        'tax_included' => 'Označte, pokud je daň již zahrnuta v celkové částce',
    ],
    'messages' => [
        'created' => 'Výdaj byl vytvořen.',
        'updated' => 'Výdaj byl upraven.',
        'limit_exceeded' => 'Dosáhli jste měsíčního limitu výdajů svého tarifu (:limit).',
    ],
    'filters' => [
        'date_range' => 'Časové období',
    ],
    'categories' => [
        'entity' => [
            'singular' => 'Kategorie výdaje',
            'plural' => 'Kategorie výdajů',
        ],
        'titles' => [
            'index' => 'Kategorie výdajů',
            'remove' => 'Odstranit kategorii',
        ],
        'filters' => [
            'active' => 'Aktivní',
            'archived' => 'Archivované',
        ],
        'fields' => [
            'name' => 'Název',
        ],
        'hints' => [
            'index' => 'Kategorie rozdělují výdaje podle toho, za co jste platili. Kategorie, kterou už používají výdaje, se při odstranění archivuje a výdaje si ji ponechají.',
        ],
        'placeholders' => [
            'name' => 'Například Školení',
        ],
        'actions' => [
            'create' => 'Přidat kategorii',
            'rename' => 'Přejmenovat',
            'remove' => 'Odstranit',
            'restore' => 'Obnovit',
        ],
        'messages' => [
            'created' => 'Kategorie byla přidána.',
            'updated' => 'Kategorie byla přejmenována.',
            'deleted' => 'Kategorie byla smazána.',
            'archived' => 'Kategorii používají výdaje, proto byla archivována. V přehledu „Archivované“ ji můžete obnovit.',
            'restored' => 'Kategorie byla obnovena.',
            'none' => 'Nemáte žádnou aktivní kategorii.',
            'none_archived' => 'Nemáte žádnou archivovanou kategorii.',
            'remove_confirm' => 'Kategorie „:name“ bude smazána. Pokud ji používají výdaje, bude místo toho archivována a výdaje si ji ponechají.',
        ],
        'validation' => [
            'name_taken' => 'Kategorii s tímto názvem už máte.',
            'name_taken_archived' => 'Tento název má archivovaná kategorie. Obnovte ji v přehledu „Archivované“.',
            'archived' => 'Archivovanou kategorii nelze vybrat. Obnovte ji v kategoriích výdajů.',
        ],
        // Created once for a new account and then the user's own text (PRD_RECEIVED_DOCUMENTS section 5)
        'defaults' => [
            'materials' => 'Materiál a zboží',
            'services' => 'Služby',
            'rent_and_energy' => 'Nájem a energie',
            'phone_and_internet' => 'Telefon a internet',
            'software' => 'Software a předplatné',
            'travel' => 'Cestovné a doprava',
            'fuel' => 'Pohonné hmoty',
            'marketing' => 'Marketing',
            'insurance' => 'Pojištění',
            'fees' => 'Poplatky',
            'office_supplies' => 'Kancelářské potřeby',
            'other' => 'Ostatní',
        ],
    ],
];
