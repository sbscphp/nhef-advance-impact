@extends('emails.layouts.base')

@php
    $subject = 'New Complimentary Training Registration';
    $headline = 'New Complimentary Training Registration';
    $lead = 'Someone registered for complimentary training on the Advance Boulevard website. Their details are below.';
    $institution = $registration->institution;
@endphp

@section('content')
    <p style="margin:0 0 4px 0;"><strong>Training:</strong> {{ $registration->programme_name }}</p>
    <p style="margin:0 0 16px 0;"><strong>Training Date:</strong> {{ $registration->training_date->format('jS F Y') }}</p>

    <p style="margin:0 0 4px 0;"><strong>Name:</strong> {{ $registration->full_name }}</p>
    <p style="margin:0 0 4px 0;"><strong>Job Title:</strong> {{ $registration->job_title }}</p>
    <p style="margin:0 0 4px 0;"><strong>Department / Office:</strong> {{ $registration->department }}</p>
    <p style="margin:0 0 4px 0;"><strong>Email:</strong> {{ $registration->email }}</p>
    <p style="margin:0 0 4px 0;"><strong>Phone / WhatsApp:</strong> {{ $registration->phone }}</p>
    <p style="margin:0 0 4px 0;"><strong>Country:</strong> {{ $registration->country->name }}</p>
    <p style="margin:0 0 4px 0;"><strong>Email Updates:</strong> {{ $registration->email_opt_in ? 'Yes' : 'No' }}</p>
    <p style="margin:0 0 16px 0;"><strong>WhatsApp Updates:</strong> {{ $registration->whatsapp_opt_in ? 'Yes' : 'No' }}</p>

    <p style="margin:0 0 4px 0;"><strong>Institution:</strong> {{ $institution->name }}</p>
    <p style="margin:0 0 4px 0;"><strong>Institution Code:</strong> {{ $institution->code }}</p>
    <p style="margin:0 0 4px 0;"><strong>Institution Type:</strong> {{ $institution->institution_type->label() }}</p>
    <p style="margin:0 0 4px 0;"><strong>Institution Country:</strong> {{ $institution->country->name }}</p>
    <p style="margin:0 0 4px 0;"><strong>Website:</strong> {{ $institution->website }}</p>
    @if(filled($institution->head_name))
        <p style="margin:0 0 4px 0;"><strong>Head of Institution:</strong> {{ $institution->head_name }}</p>
    @endif
    @if(filled($institution->advancement_director_name))
        <p style="margin:0 0 4px 0;"><strong>Director of Advancement:</strong> {{ $institution->advancement_director_name }}</p>
    @endif
    @if(filled($institution->submitter_position))
        <p style="margin:0;"><strong>Institution Details Submitted By:</strong> {{ $institution->submitter_position }}</p>
    @endif
@endsection
