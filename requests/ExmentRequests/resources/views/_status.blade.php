@php($R = \App\Plugins\ExmentRequests\Requests::class)
@php($s = (string) ($status ?? ''))
@if($s === '承認済み')
<span class="label label-success">{{ $s }}</span>
@elseif($s === '差し戻し')
<span class="label label-danger">{{ $s }}</span>
@elseif($s === '申請中')
<span class="label label-warning">{{ $s }}</span>
@else
<span class="label label-default">{{ $s !== '' ? $s : ($start ?? '') }}</span>
@endif
