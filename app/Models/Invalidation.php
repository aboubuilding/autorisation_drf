<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Invalidation ou rétablissement d'un document, avec motif, date et auteur. */
class Invalidation extends Model
{
    protected $guarded = ['id'];

    public const ACTIONS = ['invalidation' => 'Invalidation', 'retablissement' => 'Rétablissement'];

    public function objet()
    {
        return $this->morphTo();
    }

    public function auteur()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
