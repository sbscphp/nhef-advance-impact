<?php

namespace App\Repositories\Contracts\Research;

use App\Models\Research;
use App\Models\ResearchNote;
use Illuminate\Pagination\LengthAwarePaginator;

interface ResearchNoteRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateForResearch(Research $research, array $filters, int $perPage): LengthAwarePaginator;

    public function findForResearch(Research $research, string $noteUuid): ?ResearchNote;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Research $research, array $data): ResearchNote;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ResearchNote $note, array $data): ResearchNote;
}
