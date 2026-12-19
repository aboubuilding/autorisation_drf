<?php

/* Processus auxiliaire du test de concurrence : attribue $argv[2] numéros au type $argv[1]. */
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! str_ends_with((string) config('database.connections.mysql.database'), '_test')) {
    fwrite(STDERR, 'Base de test attendue.');
    exit(1);
}
$type = App\Models\TypeAutorisation::findOrFail((int) $argv[1]);
for ($i = 0; $i < (int) $argv[2]; $i++) {
    $t = new App\Models\Transport;
    $t->setRelation('type', $type);
    Illuminate\Support\Facades\DB::transaction(function () use ($t) {
        app(App\Services\NumerotationService::class)->attribuer($t, now());
        usleep(2000);
    }, 5);
    echo $t->numero_seq, PHP_EOL;
}
