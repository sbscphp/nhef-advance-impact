<?php

return [

    'complimentary_training' => [
        // Seats and duplicate registrations are counted per key: change it to open a new edition.
        'key' => env('ADVANCE_BOULEVARD_COMPLIMENTARY_TRAINING_KEY', 'foundations-2026-10'),
        'name' => env('ADVANCE_BOULEVARD_COMPLIMENTARY_TRAINING_NAME', 'Foundations of Advancement & Fundraising Fundamentals'),
        'date' => env('ADVANCE_BOULEVARD_COMPLIMENTARY_TRAINING_DATE', '2026-10-17'),
        'seats_per_institution' => (int) env('ADVANCE_BOULEVARD_COMPLIMENTARY_TRAINING_SEATS', 5),
        'contact_email' => env('ADVANCE_BOULEVARD_COMPLIMENTARY_TRAINING_CONTACT_EMAIL', 'info@boulevardinstitute.org'),
    ],

];
