@extends('emails.layouts.base')

@php
    $subject = 'New Advance Boulevard Contact Message';
    $headline = 'New Contact Message - Advance Boulevard';
    $lead = 'Someone submitted the "Contact Us" form on the Advance Boulevard website.';
@endphp

@section('content')
    <p style="margin:0 0 4px 0;"><strong>Name:</strong> {{ trim($contactMessage->firstname.' '.$contactMessage->lastname) }}</p>
    <p style="margin:0 0 16px 0;"><strong>Email:</strong> <a href="mailto:{{ $contactMessage->email }}">{{ $contactMessage->email }}</a></p>
    <p style="margin:0 0 4px 0;"><strong>Message:</strong></p>
    <p style="margin:0; white-space:pre-line;">{{ $contactMessage->message }}</p>
@endsection
