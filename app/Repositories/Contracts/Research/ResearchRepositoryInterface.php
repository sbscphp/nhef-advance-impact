<?php

namespace App\Repositories\Contracts\Research;

use App\Models\Research;
use Illuminate\Pagination\LengthAwarePaginator;

interface ResearchRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateAdmin(array $filters, int $perPage): LengthAwarePaginator;

    public function findByUuid(string $uuid): ?Research;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Research;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Research $research, array $data): Research;

    /**
     * @return array{active: int, qualified: int, overdue_follow_ups: int, deadlines_in_30_days: int}
     */
    public function overviewCounts(): array;
}
