<?php

namespace App\Repositories\Contracts\Country;

use App\Models\Country;
use Illuminate\Database\Eloquent\Collection;

interface CountryRepositoryInterface
{
    public function findByUuid(string $uuid): ?Country;

    /**
     * @return Collection<int, Country>
     */
    public function listActive(): Collection;
}
