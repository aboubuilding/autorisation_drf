<?php

return [
    'poste_code' => env('POSTE_CODE', 'POSTE-01'),
    'mode' => env('APP_MODE', 'poste'), // poste | serveur | central
    'archive_driver' => env('ARCHIVE_DRIVER', 'local'),
    'document_engine' => env('DOCUMENT_ENGINE', 'blade'), // word | blade
    'verification_publique' => (bool) env('PUBLIC_VERIFY_ENABLED', false),
    'inbox_scan_minutes' => max(1, (int) env('INBOX_SCAN_MINUTES', 5)),
    'libreoffice' => env('LIBREOFFICE_PATH') ?: 'C:\\Program Files\\LibreOffice\\program\\soffice.exe',
    'mysqldump' => env('MYSQLDUMP_PATH') ?: 'C:\\laragon\\bin\\mysql\\mysql-8.4.3-winx64\\bin\\mysqldump.exe',
    'gdrive' => [
        'service_account' => env('GOOGLE_DRIVE_SERVICE_ACCOUNT'),
        'folder_id' => env('GOOGLE_DRIVE_FOLDER_ID'),
    ],
    'version' => '1.0.0',
    'renouvellement_origine_obligatoire' => false,
    'decret_coupe' => 'Décret N°2021-083/PR du 11 août 2021 portant interdiction de l’exportation des produits forestiers sous forme brute ou semi-brute',
];
