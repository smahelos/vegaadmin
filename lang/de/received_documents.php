<?php

return [
    'sections' => [
        'document' => 'Belegdaten',
        'amounts' => 'Beträge, MwSt. und Währung',
        'status' => 'Status und Kategorie',
        'other' => 'Weitere Angaben und Anhänge',
    ],
    'entity' => [
        'singular' => 'Ausgabe',
        'plural' => 'Ausgaben',
    ],
    'fields' => [
        'supplier' => 'Lieferant',
        'customer' => 'Kunde',
        'date' => 'Datum',
        'amount' => 'Betrag',
        'currency' => 'Währung',
        'category_id' => 'Kategorie',
        'payment_method_id' => 'Zahlungsmethode',
        'reference_number' => 'Referenznummer',
        'description' => 'Beschreibung',
        'receipt_file' => 'Beleg',
        'attachments' => 'Anhänge',
        'tax_rate' => 'Steuersatz',
        'tax_included' => 'Steuer ist Teil des Betrags',
        'tax_amount' => 'Steuerbetrag',
        'status_id' => 'Status',
        'user_id' => 'Eigentümer',
    ],
    'hints' => [
        'reference_number' => 'Z.B. Rechnungsnummer, Belegnummer usw.',
        'attachments' => 'Laden Sie den Beleg so hoch, wie Sie ihn erhalten haben: PDF, JPG oder PNG, jede Datei bis 10 MB.',
        'tax_included' => 'Aktivieren Sie diese Option, wenn die Steuer bereits im Gesamtbetrag enthalten ist',
    ],
    'messages' => [
        'created' => 'Ausgabe erstellt.',
        'updated' => 'Ausgabe aktualisiert.',
        'limit_exceeded' => 'Sie haben das monatliche Ausgabenlimit Ihres Tarifs erreicht (:limit).',
    ],
    'filters' => [
        'date_range' => 'Datumsbereich',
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
