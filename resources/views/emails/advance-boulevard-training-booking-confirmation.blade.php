@extends('emails.layouts.base')

@php
    $subject = 'We received your training booking';
    $headline = 'Thanks for booking';
    $lead = 'Hi '.trim($booking->firstname).', we have received your training booking and will contact you with the relevant details.';
@endphp

@section('content')
    <p style="margin:0 0 8px 0;"><strong>Your booking:</strong></p>
    @if(filled($booking->training))
        <p style="margin:0 0 4px 0;"><strong>Training:</strong> {{ $booking->training }}</p>
    @endif
    <p style="margin:0 0 4px 0;"><strong>Training Option:</strong> {{ $booking->training_option->label() }}</p>
    <p style="margin:0 0 4px 0;"><strong>Name:</strong> {{ $booking->fullName() }}</p>
    <p style="margin:0 0 4px 0;"><strong>Email:</strong> {{ $booking->email }}</p>
    <p style="margin:0 0 4px 0;"><strong>Phone:</strong> {{ $booking->phone }}</p>
    <p style="margin:0 0 4px 0;"><strong>Address:</strong> {{ $booking->address }}</p>
    <p style="margin:0 0 4px 0;"><strong>Company Name:</strong> {{ $booking->company_name }}</p>
    <p style="margin:0;"><strong>Position:</strong> {{ $booking->position }}</p>
    @if(filled($booking->id_document_url))
        <p style="margin:4px 0 0 0;"><strong>ID:</strong> Uploaded</p>
    @endif
@endsection
