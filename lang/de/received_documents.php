<?php

return [
    'entity' => [
        'singular' => 'Ausgabe',
        'plural' => 'Ausgaben',
    ],
    'titles' => [
        'index' => 'Ausgaben',
        'empty' => 'Sie haben noch keine Ausgaben.',
        'delete' => 'Ausgabe löschen',
        'create' => 'Neue Ausgabe',
        'edit' => 'Ausgabe bearbeiten',
    ],
    'filters' => [
        'all_types' => 'Alle Arten',
    ],
    'sections' => [
        'document' => 'Beleg',
    ],
    'hints' => [
        'tax_point_date' => 'Ein leeres Leistungsdatum wird mit dem Ausstellungsdatum ausgefüllt.',
        'receipt_total' => 'Geben Sie bei einer Quittung den Gesamtbetrag jedes Steuersatzes ein; Bemessungsgrundlage und Umsatzsteuer werden berechnet. Weist die Quittung sie aus, überschreiben Sie sie entsprechend.',
        'lines' => 'Solange die Ausgabe eine Zeile hat, übernimmt diese den Betrag des ganzen Belegs. Für mehrere Kategorien teilen Sie sie in mehrere Zeilen auf; bei einem Beleg mit Umsatzsteuer ergeben die Bemessungsgrundlagen der Zeilen je Steuersatz die Aufstellung.',
        'attachments' => 'PDF, JPG oder PNG, jeweils bis 10 MB.',
    ],
    'placeholders' => [
        'category' => 'Kategorie auswählen',
    ],
    'actions' => [
        'back_to_list' => 'Zurück zur Ausgabenliste',
        'download_attachment' => 'Anhang :number',
        'create' => 'Neue Ausgabe',
        'add_line' => 'Zeile hinzufügen',
        'remove_line' => 'Zeile entfernen',
        'add_vat_line' => 'Steuersatz hinzufügen',
        'remove_vat_line' => 'Steuersatz entfernen',
        'remove_attachment' => 'Entfernen',
        'upload_attachments' => 'Anhänge hochladen',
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
        'payee' => 'Zahlungsempfänger',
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
            'total' => 'Gesamt inkl. USt.',
        ],
    ],
    'messages' => [
        'limit_exceeded' => 'Sie haben das monatliche Ausgabenlimit Ihres Tarifs erreicht (:limit).',
        'deleted' => 'Die Ausgabe wurde gelöscht.',
        'confirm_delete' => 'Die Ausgabe wird samt ihren Anhängen gelöscht und kann nicht wiederhergestellt werden. Ein Mehrwertsteuerzahler muss Steuerbelege über empfangene Leistungen 10 Jahre ab dem Ende des Besteuerungszeitraums aufbewahren, in dem die Leistung erbracht wurde (§ 35 des tschechischen Mehrwertsteuergesetzes).',
        'no_attachments' => 'Die Ausgabe hat keine Anhänge.',
        'created' => 'Die Ausgabe wurde gespeichert.',
        'updated' => 'Die Ausgabe wurde aktualisiert.',
    ],
    'validation' => [
        'lines_do_not_match_total' => 'Die Zeilenbeträge ergeben nicht den Gesamtbetrag des Belegs.',
        'lines_do_not_match_vat_summary' => 'Die Bemessungsgrundlagen der Zeilen je Steuersatz müssen die Bemessungsgrundlage dieses Satzes in der Aufstellung ergeben, und jede Zeile braucht einen Steuersatz der Aufstellung.',
        'receipt_above_limit' => 'Eine Quittung (vereinfachter Steuerbeleg) darf höchstens 10 000 CZK betragen. Erfassen Sie eine höhere Ausgabe als Eingangsrechnung.',
        'duplicate' => 'Sie haben bereits einen Beleg mit dieser Nummer vom selben Lieferanten.',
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
