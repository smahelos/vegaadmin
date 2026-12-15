<?php

return [
    'entity' => [
        'singular' => 'Ausgabe',
        'plural' => 'Ausgaben',
    ],
    'types' => [
        'received_invoice' => 'Eingangsrechnung',
        'receipt' => 'Kassenbeleg',
        'other_expense' => 'Sonstige Ausgabe',
    ],
    'fields' => [
        'type' => 'Art',
        'user_id' => 'Eigentümer',
        'supplier' => 'Lieferant',
        'customer' => 'Kunde',
        'number' => 'Belegnummer',
        'reference' => 'Referenz',
        'date' => 'Datum',
        'issue_date' => 'Ausstellungsdatum',
        'tax_point_date' => 'Leistungsdatum',
        'expense_date' => 'Ausgabedatum',
        'received_date' => 'Eingangsdatum',
        'due_date' => 'Fälligkeitsdatum',
        'is_customer_vat_payer' => 'Kunde ist umsatzsteuerpflichtig',
        'is_supplier_vat_payer' => 'Lieferant ist umsatzsteuerpflichtig',
        'vat_lines' => 'Umsatzsteuer nach Sätzen',
        'total' => 'Gesamt',
        'currency' => 'Währung',
        'lines' => 'Aufteilung nach Kategorien',
        'note' => 'Notiz',
        'attachments' => 'Anhänge',
    ],
    'lines' => [
        'fields' => [
            'description' => 'Beschreibung',
            'category' => 'Kategorie',
            'small_asset' => 'Geringwertiges Wirtschaftsgut',
            'rate' => 'Steuersatz',
            'amount' => 'Bemessungsgrundlage oder Betrag',
        ],
    ],
    'vat_lines' => [
        'fields' => [
            'rate' => 'Steuersatz',
            'base' => 'Bemessungsgrundlage',
            'vat' => 'Umsatzsteuer',
        ],
    ],
    'messages' => [
        'limit_exceeded' => 'Sie haben das monatliche Ausgabenlimit Ihres Tarifs erreicht (:limit).',
    ],
    'categories' => [
        'entity' => [
            'singular' => 'Ausgabenkategorie',
            'plural' => 'Ausgabenkategorien',
        ],
        'titles' => [
            'index' => 'Ausgabenkategorien',
            'remove' => 'Kategorie entfernen',
        ],
        'filters' => [
            'active' => 'Aktiv',
            'archived' => 'Archiviert',
        ],
        'fields' => [
            'name' => 'Name',
        ],
        'hints' => [
            'index' => 'Kategorien gliedern die Ausgaben danach, wofür Sie bezahlt haben. Eine Kategorie, die bereits von Ausgaben verwendet wird, wird beim Entfernen archiviert und bleibt bei diesen Ausgaben.',
        ],
        'placeholders' => [
            'name' => 'Zum Beispiel Schulungen',
        ],
        'actions' => [
            'create' => 'Kategorie hinzufügen',
            'rename' => 'Umbenennen',
            'remove' => 'Entfernen',
            'restore' => 'Wiederherstellen',
        ],
        'messages' => [
            'created' => 'Die Kategorie wurde hinzugefügt.',
            'updated' => 'Die Kategorie wurde umbenannt.',
            'deleted' => 'Die Kategorie wurde gelöscht.',
            'archived' => 'Die Kategorie wird von Ausgaben verwendet und wurde deshalb archiviert. Sie können sie in der Ansicht „Archiviert“ wiederherstellen.',
            'restored' => 'Die Kategorie wurde wiederhergestellt.',
            'none' => 'Sie haben keine aktive Kategorie.',
            'none_archived' => 'Sie haben keine archivierte Kategorie.',
            'remove_confirm' => 'Die Kategorie „:name“ wird gelöscht. Wird sie von Ausgaben verwendet, wird sie stattdessen archiviert und bleibt bei diesen Ausgaben.',
        ],
        'validation' => [
            'name_taken' => 'Sie haben bereits eine Kategorie mit diesem Namen.',
            'name_taken_archived' => 'Eine archivierte Kategorie trägt diesen Namen. Stellen Sie sie in der Ansicht „Archiviert“ wieder her.',
            'archived' => 'Eine archivierte Kategorie kann nicht ausgewählt werden. Stellen Sie sie unter den Ausgabenkategorien wieder her.',
        ],
        // Created once for a new account and then the user's own text (PRD_RECEIVED_DOCUMENTS section 5)
        'defaults' => [
            'materials' => 'Material und Waren',
            'services' => 'Dienstleistungen',
            'rent_and_energy' => 'Miete und Energie',
            'phone_and_internet' => 'Telefon und Internet',
            'software' => 'Software und Abonnements',
            'travel' => 'Reisekosten und Transport',
            'fuel' => 'Kraftstoff',
            'marketing' => 'Marketing',
            'insurance' => 'Versicherung',
            'fees' => 'Gebühren',
            'office_supplies' => 'Büromaterial',
            'other' => 'Sonstiges',
        ],
    ],
];
