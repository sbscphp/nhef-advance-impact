<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

/**
 * A visitor's "Contact Us" submission on Advance Boulevard's own public marketing website - a
 * separate site from Advance Impact's own marketing website, and from the Advance Impact SaaS
 * application's Institution/Workspace tenants entirely.
 */
class AdvanceBoulevardContactMessage extends Model
{
    use HasUuid;

    protected $table = 'advance_boulevard_contact_messages';

    protected $guarded = ['id', 'uuid'];
}
