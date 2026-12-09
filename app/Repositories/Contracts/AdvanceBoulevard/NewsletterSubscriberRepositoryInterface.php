<?php

namespace App\Repositories\Contracts\AdvanceBoulevard;

use App\Models\AdvanceBoulevardNewsletterSubscriber;

interface NewsletterSubscriberRepositoryInterface
{
    public function findByEmail(string $email): ?AdvanceBoulevardNewsletterSubscriber;

    public function findByUuid(string $uuid): ?AdvanceBoulevardNewsletterSubscriber;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): AdvanceBoulevardNewsletterSubscriber;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(AdvanceBoulevardNewsletterSubscriber $subscriber, array $data): AdvanceBoulevardNewsletterSubscriber;
}
