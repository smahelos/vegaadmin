<?php

return [
    'entity' => [
        'singular' => 'Výdaj',
        'plural' => 'Výdaje',
    ],
    'titles' => [
        'index' => 'Výdaje',
        'empty' => 'Zatím nemáte žádné výdaje.',
        'delete' => 'Smazat výdaj',
    ],
    'filters' => [
        'all_types' => 'Všechny typy',
        'reset' => 'Zrušit filtr',
    ],
    'sections' => [
        'document' => 'Doklad',
    ],
    'actions' => [
        'back_to_list' => 'Zpět na seznam výdajů',
        'download_attachment' => 'Příloha :number',
    ],
    'types' => [
        'received_invoice' => 'Přijatá faktura',
        'receipt' => 'Účtenka',
        'other_expense' => 'Ostatní výdaj',
    ],
    'fields' => [
        'type' => 'Typ',
        'user_id' => 'Vlastník',
        'supplier' => 'Dodavatel',
        'payee' => 'Příjemce platby',
        'customer' => 'Odběratel',
        'number' => 'Číslo dokladu',
        'reference' => 'Reference',
        'date' => 'Datum',
        'issue_date' => 'Datum vystavení',
        'tax_point_date' => 'DUZP',
        'expense_date' => 'Datum výdaje',
        'received_date' => 'Datum doručení',
        'due_date' => 'Datum splatnosti',
        'is_customer_vat_payer' => 'Odběratel je plátce DPH',
        'is_supplier_vat_payer' => 'Dodavatel je plátce DPH',
        'vat_lines' => 'Rekapitulace DPH',
        'total' => 'Celkem',
        'currency' => 'Měna',
        'lines' => 'Rozpis podle kategorií',
        'note' => 'Poznámka',
        'attachments' => 'Přílohy',
    ],
    'lines' => [
        'fields' => [
            'description' => 'Popis',
            'category' => 'Kategorie',
            'small_asset' => 'Drobný majetek',
            'rate' => 'Sazba DPH',
            'amount' => 'Základ nebo částka',
        ],
    ],
    'vat_lines' => [
        'fields' => [
            'rate' => 'Sazba DPH',
            'base' => 'Základ',
            'vat' => 'DPH',
        ],
    ],
    'messages' => [
        'limit_exceeded' => 'Dosáhli jste měsíčního limitu výdajů svého tarifu (:limit).',
        'deleted' => 'Výdaj byl smazán.',
        'confirm_delete' => 'Výdaj bude smazán i s přílohami a nepůjde obnovit. Plátce DPH musí daňové doklady o přijatých plněních uchovávat 10 let od konce zdaňovacího období, ve kterém bylo plnění uskutečněno (§ 35 zákona o DPH).',
        'no_attachments' => 'Výdaj nemá žádné přílohy.',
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
