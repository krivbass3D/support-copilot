<?php

// Only the rules used by the storefront forms.
return [
    'email' => ':attribute muss eine gültige E-Mail-Adresse sein.',
    'max' => [
        'string' => ':attribute darf höchstens :max Zeichen haben.',
    ],
    'required' => ':attribute ist ein Pflichtfeld.',
    'string' => ':attribute muss ein Text sein.',

    'attributes' => [
        'email' => 'E-Mail',
        'password' => 'Passwort',
        'reference' => 'Bestellnummer',
    ],
];
