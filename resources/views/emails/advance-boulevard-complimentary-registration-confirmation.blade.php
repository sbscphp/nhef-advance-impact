@extends('emails.layouts.base')

@php
    $subject = 'Your complimentary training seat is reserved';
    $headline = 'Your complimentary seat is reserved';
    $lead = 'Hi '.trim($registration->full_name).', your seat is reserved. No payment is required.';
    $contactEmail = config('advance_boulevard.complimentary_training.contact_email');
@endphp

@section('content')
    <p style="margin:0 0 4px 0;"><strong>Training:</strong> {{ $registration->programme_name }}</p>
    <p style="margin:0 0 4px 0;"><strong>Training Date:</strong> {{ $registration->training_date->format('jS F Y') }}</p>
    <p style="margin:0 0 4px 0;"><strong>Registration Fee:</strong> Complimentary</p>
    <p style="margin:0 0 4px 0;"><strong>Institution:</strong> {{ $registration->institution->name }}</p>
    <p style="margin:0 0 16px 0;"><strong>Institution Code:</strong> {{ $registration->institution->code }}</p>
    <p style="margin:0 0 8px 0;">Share this code with other nominees from your institution, maximum {{ config('advance_boulevard.complimentary_training.seats_per_institution') }} participants in total.</p>
    <p style="margin:0;">For joining details, contact <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>.</p>
@endsection
