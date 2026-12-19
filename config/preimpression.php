<?php

// Positions (mm depuis le coin haut gauche : x, y, largeur) des zones variables sur papier pré-imprimé.
return [
    'transport' => [
        'numero' => [28, 62, 60], 'phrase_quantites' => [20, 88, 170], 'detail_quantites' => [28, 128, 162],
        'itineraire' => [20, 162, 170], 'vehicule' => [20, 174, 170], 'prefecture_suivi' => [20, 184, 170],
        'date_signature' => [130, 232, 60], 'signataire' => [120, 252, 70], 'qr' => [20, 245, 24],
    ],
    'coupe' => [
        'numero' => [28, 62, 60], 'vus' => [20, 90, 170], 'article_1' => [20, 170, 170],
        'date_signature' => [130, 232, 60], 'signataire' => [120, 252, 70], 'qr' => [20, 245, 24],
    ],
];
