@extends('errors.layout')
@section('code', '503')
@section('title', 'The portal is unavailable')
@section('message', 'The portal is down for maintenance or cannot reach its database right now. Please try again in a few minutes.')
@section('actions')
    <a href="javascript:location.reload()" class="btn btn-navy">Try again</a>
@endsection
