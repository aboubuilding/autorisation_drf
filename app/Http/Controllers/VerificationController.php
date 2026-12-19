<?php

namespace App\Http\Controllers;

use App\Models\{AutorisationCoupe, Transport};
use App\Services\Document\BalisesService;

/** Page publique de vérification par QR code (si PUBLIC_VERIFY_ENABLED). */
class VerificationController extends Controller
{
    public function __invoke(string $uuid, string $jeton)
    {
        abort_unless(config('drf.verification_publique'), 404);
        abort_unless(hash_equals(BalisesService::jeton($uuid), $jeton), 404);
        $d = Transport::where('uuid', $uuid)->first() ?? AutorisationCoupe::where('uuid', $uuid)->first();
        abort_unless($d && $d->numero_seq, 404);

        return view('verification', ['d' => $d->load('type')]);
    }
}
