@extends('emails.layouts.base')

@php
    $subject = $campaignName;
    if (! empty($recipientName)) {
        $headline = "Hello {$recipientName},";
    }
    $brandSubtitle = $campaignName;
@endphp

@section('content')
    @if (! empty($bannerUrl))
        <div style="margin-bottom:16px;">
            <img src="{{ $bannerUrl }}" alt="" style="display:block; width:100%; max-width:100%; height:auto; border-radius:8px;">
        </div>
    @endif
    <div style="font-size:14px; line-height:1.65; color:{{ $theme->text_color }};">
        {!! $bodyHtml !!}
    </div>
@endsection
