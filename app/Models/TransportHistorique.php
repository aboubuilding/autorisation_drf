<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Autorisation de transport relevée dans un fichier Word du Drive (dossiers lus : Administration, Paramètres). */
class TransportHistorique extends Model
{
    protected $table = 'transports_historiques';

    protected $guarded = ['id'];

    public const CATEGORIES = [
        'coupe' => 'Avec autorisation de coupe', 'constat' => 'Avec constat ou quitus', 'importation' => 'Avec autorisation d’importation',
        'vente' => 'Vente aux enchères publiques', 'enlevement' => 'Enlèvement', 'demande' => 'Sur demande', 'autre' => 'Autre origine',
    ];

    public const REGIMES = ['exonere' => 'Exonéré de taxes', 'peage' => 'Péage uniquement', 'taxes' => 'Taxes forestières'];

    public const STATUTS = ['retenu' => 'Retenu', 'doublon' => 'Doublon', 'incomplet' => 'Incomplet'];

    public const SOURCES_ANNEE = ['signature' => 'date de signature', 'piece' => 'pièce la plus récente citée', 'fichier' => 'date d’enregistrement du fichier', 'dossier' => 'nom du dossier'];

    protected function casts(): array
    {
        return ['produits' => 'array', 'pieces' => 'array', 'anomalies' => 'array', 'teck' => 'boolean', 'valide' => 'boolean',
            'date_signature' => 'date', 'date_reference' => 'date', 'quittance_date' => 'date', 'volume_m3' => 'decimal:3'];
    }

    /** Type d'autorisation de transport déduit du titre ou des produits (TypeTransportService). */
    public function type()
    {
        return $this->belongsTo(TypeAutorisation::class, 'type_transport_id');
    }

    /** Actes retenus (ni doublons, ni incomplets) et valides : ceux que montrent les menus, listes et tableaux. */
    public function scopeDisponibles($q)
    {
        return $q->where('transports_historiques.statut', 'retenu')->where('transports_historiques.valide', true);
    }

    public function invalidations()
    {
        return $this->morphMany(Invalidation::class, 'objet')->latest('id');
    }

    public function fichier()
    {
        return $this->belongsTo(FichierTransportHistorique::class, 'fichier_id');
    }

    public function lignes()
    {
        return $this->hasMany(ProduitTransportHistorique::class, 'transport_historique_id');
    }

    /** Autorisations de coupe et d'importation citées par l'acte (reconstituées depuis les transports). */
    public function citees()
    {
        return $this->belongsToMany(AutorisationCitee::class, 'transport_autorisation_citee', 'transport_historique_id', 'autorisation_citee_id');
    }

    public function original()
    {
        return $this->belongsTo(self::class, 'doublon_de');
    }

    public function libelleCategorie(): string
    {
        return self::CATEGORIES[$this->categorie] ?? $this->categorie;
    }
}
