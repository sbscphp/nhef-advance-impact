<?php

namespace App\Repositories\Contracts\AdvanceBoulevard;

use App\Models\AdvanceBoulevardContactMessage;

interface ContactMessageRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): AdvanceBoulevardContactMessage;
}
