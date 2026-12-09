<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

/** "Join the Boulevard" email signup on Advance Boulevard's public website. */
class AdvanceBoulevardNewsletterSubscriber extends Model
{
    use HasUuid;

    protected $table = 'advance_boulevard_newsletter_subscribers';

    protected $guarded = ['id', 'uuid'];

    protected function casts(): array
    {
        return [
            'subscribed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    public function isSubscribed(): bool
    {
        return $this->unsubscribed_at === null;
    }
}
