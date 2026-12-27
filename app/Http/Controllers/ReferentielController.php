<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReferentielRequest;
use App\Models\{Itineraire, Operateur, Signataire, StructureSuivi, User};
use App\Repositories\ReferentielRepository;
use App\Services\ReferentielService;
use App\Support\Referentiels;
use Illuminate\Http\Request;

class ReferentielController extends Controller
{
    public function __construct(private ReferentielRepository $repo, private ReferentielService $service) {}

    private function definition(string $ressource): array
    {
        $def = Referentiels::get($ressource);
        abort_unless(auth()->user()->can($def['capacite']), 403);

        return $def;
    }

    public function index(Request $request, string $ressource)
    {
        $def = $this->definition($ressource);

        return $this->liste($request, 'referentiels.index', 'referentiels.liste', ['def' => $def, 'lignes' => $this->repo->liste($def, $request)]);
    }

    public function store(ReferentielRequest $request, string $ressource)
    {
        $this->enregistrer($ressource, null, $request);

        return $this->ok('Élément enregistré.');
    }

    public function update(ReferentielRequest $request, string $ressource, int $id)
    {
        $this->enregistrer($ressource, Referentiels::get($ressource)['modele']::findOrFail($id), $request);

        return $this->ok('Modification enregistrée.');
    }

    private function enregistrer(string $ressource, $item, ReferentielRequest $request): void
    {
        $data = $request->validated();
        match ($ressource) {
            'itineraires' => $this->service->itineraire($item, $data),
            'types' => $this->service->type($item, $data),
            'utilisateurs' => $this->service->utilisateur($item, $data),
            'produits' => tap($item ?? new \App\Models\Produit, fn ($p) => $p->fill(collect($data)->except('types')->all())->save())
                ->types()->sync($data['types'] ?? []),
            default => $this->simple($ressource, $item, $request, $data),
        };
    }

    private function simple(string $ressource, $item, ReferentielRequest $request, array $data): void
    {
        $item ??= new (Referentiels::get($ressource)['modele']);
        unset($data['signature']);
        if ($ressource === 'signataires' && $request->hasFile('signature')) {
            $data['image_signature'] = $request->file('signature')->store('signatures', 'local');
        }
        $item->fill($data)->save();
        if ($ressource === 'prefectures') {
            // Nouvelle préfecture ou nom corrigé : les actes qui la citent y sont rattachés
            app(\App\Services\DirectionService::class)->rattacherPrefectures();
        }
    }

    public function actif(string $ressource, int $id)
    {
        $def = $this->definition($ressource);
        abort_if($ressource === 'destinataires', 404);
        $item = $def['modele']::findOrFail($id);
        if ($ressource === 'utilisateurs' && $item->is(auth()->user())) {
            throw new \App\Exceptions\RegleMetier('Vous ne pouvez pas désactiver votre propre compte.');
        }
        $item->update(['actif' => ! $item->actif]);

        return $this->ok($item->actif ? 'Élément activé.' : 'Élément désactivé.');
    }

    public function destroy(string $ressource, int $id)
    {
        $def = $this->definition($ressource);
        abort_unless($ressource === 'destinataires', 404);
        $def['modele']::findOrFail($id)->delete();

        return $this->ok('Destinataire retiré.');
    }

    public function operateur(Operateur $operateur)
    {
        $this->authorize('consulter');
        $operateur->load('sources.type', 'transports.type', 'coupes.type');

        return view('referentiels.operateur', ['o' => $operateur, 'autres' => collect($this->repo->operateurs())->except($operateur->id)]);
    }

    /** Création rapide depuis la fiche d'importation ou l'assistant. */
    public function operateurRapide(ReferentielRequest $request)
    {
        $o = Operateur::create($request->validated());

        return $this->ok('Opérateur créé.', ['id' => $o->id, 'libelle' => $o->raison_sociale]);
    }

    public function fusionner(Request $request, Operateur $operateur)
    {
        $this->authorize('operateurs.gerer');
        $data = $request->validate(['cible_id' => ['required', 'exists:operateurs,id']]);
        $this->service->fusionner($operateur, Operateur::findOrFail($data['cible_id']));

        return $this->ok('Opérateurs fusionnés.', [], route('referentiels.index', 'operateurs'));
    }

    public function dupliquerItineraire(Itineraire $itineraire)
    {
        $this->authorize('operateurs.gerer');
        $this->service->dupliquerItineraire($itineraire);

        return $this->ok('Itinéraire dupliqué.');
    }

    public function reordonner(Request $request)
    {
        $this->authorize('referentiels.gerer');
        $data = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer'], 'colonne' => ['required', 'in:ordre_phrase,ordre_detail']]);
        $this->service->reordonner($data['ids'], $data['colonne']);

        return $this->ok('Ordre enregistré.');
    }

    public function designer(Signataire $signataire)
    {
        $this->authorize('referentiels.gerer');
        $this->service->designer($signataire);

        return $this->ok('Signataire désigné.');
    }

    public function cloturer(Signataire $signataire)
    {
        $this->authorize('referentiels.gerer');
        $signataire->update(['date_fin' => today(), 'actif' => false]);

        return $this->ok('Période clôturée.');
    }

    public function parDefaut(StructureSuivi $structure)
    {
        $this->authorize('referentiels.gerer');
        $zone = $structure->prefecture ?: $structure->region;
        abort_unless($zone, 422, 'Renseignez d’abord la préfecture ou la région.');
        $this->service->structureParDefaut($structure->id, $zone);

        return $this->ok("Structure par défaut pour $zone.");
    }

    public function reinitialiser(User $user)
    {
        $this->authorize('admin.gerer');
        $mdp = $this->service->reinitialiserMotDePasse($user);

        return $this->ok("Nouveau mot de passe de {$user->name} : $mdp (à communiquer, il ne sera plus affiché).", ['persistant' => true]);
    }
}
