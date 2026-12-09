@extends('emails.layouts.base')

@php
    $subject = 'Welcome to the Boulevard';
    $headline = 'You are subscribed';
    $lead = 'Thanks for joining the Boulevard. You will now get our updates on advancement, giving and philanthropy by email.';
@endphp

@section('content')
    <p style="margin:0; font-size:13px; color:#5f6368;">Don't want these emails? <a href="{{ $unsubscribeUrl }}">Unsubscribe</a>.</p>
@endsection
