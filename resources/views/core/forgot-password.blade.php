<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Forgot password?</title>@vite(['resources/css/app.css','resources/js/app.js'])</head><body class="lg-body">
@php($profile = app(\App\Modules\Core\Services\CurrentSchoolProfile::class)->landingPage())
<div class="lg">@include('core._recovery-brand')
<main class="lg-main"><div class="lg-card ac-recovery-card"><h1>Forgot your password?</h1>
@if($errors->any())<div class="oak-notice oak-notice-danger" role="alert">{{ $errors->first() }}</div>@endif
<form class="lg-form" method="post" action="{{ route('password.email') }}" data-auth-form>@csrf<div class="oak-field"><label for="identifier">Email or username</label><input id="identifier" name="identifier" value="{{ old('identifier') }}" autocomplete="username" required></div><button class="oak-btn oak-btn-primary oak-btn-block" data-loading-label="Sending"><span class="lg-spinner" aria-hidden="true"></span><span data-submit-label>Send reset link</span></button></form>
<a class="oak-link" href="{{ route('login') }}">Back to sign in</a></div></main></div></body></html>
