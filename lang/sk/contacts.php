<?php

return [
    'entity' => [
        'singular' => 'Kontakt',
        'plural' => 'Kontakty',
    ],
    'fields' => [
        'contact_person' => 'Kontaktná osoba',
        'is_vat_payer' => 'Platiteľ DPH',
    ],
    'hints' => [
        'contact_person' => 'Osoba, s ktorou jednáte; nenahrádza názov fakturovanej firmy.',
        'is_vat_payer' => 'Registrovaný platiteľ DPH v Česku. Samotné IČ DPH platiteľstvo neznamená.',
    ],
    'actions' => [
        'create' => 'Pridať kontakt',
        'back_to_list' => 'Späť na zoznam',
    ],
    'messages' => [
        'created' => 'Kontakt bol vytvorený.',
        'updated' => 'Kontakt bol upravený.',
        'archived' => 'Kontakt bol archivovaný.',
        'restored' => 'Kontakt bol obnovený.',
        'limit_exceeded' => 'Dosiahli ste limit aktívnych kontaktov svojho tarifu (:limit). Archivujte niektorý kontakt alebo si rozšírte tarif.',
        'confirm_archive' => 'Naozaj chcete kontakt archivovať? Na nových dokladoch nebude k dispozícii.',
    ],
    'titles' => [
        'index' => 'Kontakty',
        'create' => 'Nový kontakt',
        'edit' => 'Upraviť kontakt',
        'empty' => 'Zatiaľ nemáte žiadne aktívne kontakty',
        'empty_archived' => 'Žiadne archivované kontakty',
        'empty_message' => 'Pridajte firmy a ľudí, s ktorými obchodujete.',
    ],
];
