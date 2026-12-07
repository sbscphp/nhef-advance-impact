<?php

namespace App\Repositories\Country;

use App\Models\Country;
use App\Repositories\Contracts\Country\CountryRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class CountryRepository implements CountryRepositoryInterface
{
    public function findByUuid(string $uuid): ?Country
    {
        return Country::query()->where('uuid', $uuid)->first();
    }

    public function listActive(): Collection
    {
        return Country::query()->active()->orderBy('name')->get();
    }
}
