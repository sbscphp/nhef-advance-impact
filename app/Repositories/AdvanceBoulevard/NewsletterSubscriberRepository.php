<?php

namespace App\Repositories\AdvanceBoulevard;

use App\Models\AdvanceBoulevardNewsletterSubscriber;
use App\Repositories\Contracts\AdvanceBoulevard\NewsletterSubscriberRepositoryInterface;

class NewsletterSubscriberRepository implements NewsletterSubscriberRepositoryInterface
{
    public function findByEmail(string $email): ?AdvanceBoulevardNewsletterSubscriber
    {
        return AdvanceBoulevardNewsletterSubscriber::query()->where('email', $email)->first();
    }

    public function findByUuid(string $uuid): ?AdvanceBoulevardNewsletterSubscriber
    {
        return AdvanceBoulevardNewsletterSubscriber::query()->where('uuid', $uuid)->first();
    }

    public function create(array $data): AdvanceBoulevardNewsletterSubscriber
    {
        return AdvanceBoulevardNewsletterSubscriber::create($data);
    }

    public function update(AdvanceBoulevardNewsletterSubscriber $subscriber, array $data): AdvanceBoulevardNewsletterSubscriber
    {
        $subscriber->update($data);

        return $subscriber->refresh();
    }
}
