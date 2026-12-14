@if(!empty($flash))
<div class="alert alert-success" role="status">{{ $flash }}</div>
@endif
@if(!empty($flashError))
<div class="alert alert-danger" role="alert">{{ $flashError }}</div>
@endif
