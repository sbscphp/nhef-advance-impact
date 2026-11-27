@extends('emails.layouts.base')

@php
    $subject = 'We received your message';
    $headline = 'Thanks for reaching out';
    $lead = 'Hi '.trim($contactMessage->firstname).', we have received your message and will respond within 24-48 business hours.';
@endphp

@section('content')
    <p style="margin:0 0 4px 0;"><strong>Your message:</strong></p>
    <p style="margin:0; white-space:pre-line;">{{ $contactMessage->message }}</p>
@endsection
