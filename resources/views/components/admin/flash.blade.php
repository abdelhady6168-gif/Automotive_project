{{--
    The one-time message after an action. Controllers set it with
    redirect()->…->with('status', '…') (success) or ->with('error', '…');
    Laravel keeps it in the session for exactly one more page ("flash" data).
--}}
@if (session('status'))
    <div class="admin-flash admin-flash-success" role="status">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="admin-flash admin-flash-error" role="alert">{{ session('error') }}</div>
@endif
