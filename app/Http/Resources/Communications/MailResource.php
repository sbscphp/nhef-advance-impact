<?php

namespace App\Http\Resources\Communications;

use App\Models\Mail;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Mail */
class MailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'title' => $this->title,
            'banner_url' => $this->banner_url,
            'body' => $this->body,
            'status' => $this->status,
            'recipient_count' => $this->whenCounted('recipients'),
            'segment' => [
                'all' => (bool) ($this->segment_criteria['all'] ?? false),
                'tertiary_institution_uuid' => $this->segment_criteria['tertiary_institution_uuid'] ?? null,
                'department_uuid' => $this->segment_criteria['department_uuid'] ?? null,
                'graduation_year_from' => $this->segment_criteria['graduation_year_from'] ?? null,
                'graduation_year_to' => $this->segment_criteria['graduation_year_to'] ?? null,
                'faculty' => $this->segment_criteria['faculty'] ?? null,
                'constituent_type' => $this->segment_criteria['constituent_type'] ?? [],
                'sector_of_operation' => $this->segment_criteria['sector_of_operation'] ?? null,
                'donor_tier_uuid' => $this->segment_criteria['donor_tier_uuid'] ?? null,
                'is_mentor' => (bool) ($this->segment_criteria['is_mentor'] ?? false),
                'is_mentee' => (bool) ($this->segment_criteria['is_mentee'] ?? false),
                'event_uuid' => $this->segment_criteria['event_uuid'] ?? null,
                'any_event_registration' => (bool) ($this->segment_criteria['any_event_registration'] ?? false),
                'birthday_month_from' => $this->segment_criteria['birthday_month_from'] ?? null,
                'birthday_month_to' => $this->segment_criteria['birthday_month_to'] ?? null,
            ],
            'recipient_emails' => $this->segment_criteria['recipient_emails'] ?? [],
            'picked_recipients' => $this->whenLoaded('pickedRecipients', fn () => $this->pickedRecipients->map(fn ($user) => [
                'uuid' => $user->uuid,
                'name' => $user->displayName(),
                'email' => $user->email,
            ])->values()),
            'send_at' => $this->send_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'sent_by' => $this->whenLoaded('sender', fn () => $this->sender === null ? null : [
                'uuid' => $this->sender->uuid,
                'name' => $this->sender->displayName(),
            ]),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator === null ? null : [
                'uuid' => $this->creator->uuid,
                'name' => $this->creator->displayName(),
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
