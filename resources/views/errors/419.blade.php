@extends('errors.layout')
@section('code', '419')
@section('title', 'This page expired')
@section('message', 'The page was open for too long, or you were signed out, so the form could not be sent. Nothing was saved.')
@section('actions')
    <a href="{{ url('/login') }}" class="btn btn-navy">Sign in again</a>
    <a href="javascript:history.back()" class="btn btn-outline-secondary">Go back</a>
@endsection
@section('hint', 'Go back, refresh the page, and try again.')
