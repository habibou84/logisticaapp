<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Où se trouve un article : au magasin, ou dans la dotation d'une personne (mécanicien, livreur).
 */
class SupplyLocation extends Model
{
    use BelongsToCompany;

    public const STORE = 'store';

    public const HOLDER = 'holder';

    protected $fillable = ['company_id', 'kind', 'name', 'user_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
