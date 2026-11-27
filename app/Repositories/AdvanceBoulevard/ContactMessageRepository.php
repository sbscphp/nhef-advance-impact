<?php

namespace App\Repositories\AdvanceBoulevard;

use App\Models\AdvanceBoulevardContactMessage;
use App\Repositories\Contracts\AdvanceBoulevard\ContactMessageRepositoryInterface;

class ContactMessageRepository implements ContactMessageRepositoryInterface
{
    public function create(array $data): AdvanceBoulevardContactMessage
    {
        return AdvanceBoulevardContactMessage::create($data);
    }
}
