<div class="box box-default" style="padding:16px;">
    <p><a href="{{ $url($conn->id) }}"><i class="fa fa-angle-left"></i> {{ $conn->name }}</a></p>
    <h3 style="margin-top:0;">{{ $L['git'] }}</h3>
    @if ($ok)<div class="alert alert-success">{{ $ok }}</div>@endif
    @if ($error)<div class="alert alert-danger">{{ $error }}</div>@endif
    <p style="color:#666;">{{ $L['git_intro'] }}</p>

    @if (!$hasKey)
        <p>{{ $L['git_no_key'] }}</p>
    @elseif (empty($repos) && !$error)
        <p>{{ $L['git_none'] }}</p>
    @endif

    @if (!empty($repos))
        <p>
            @if ($lfs)
                <a href="{{ $url($conn->id, 'git') }}">{{ $L['git_lfs_off'] }}</a>
            @else
                <a href="{{ $url($conn->id, 'git') }}?lfs=1">{{ $L['git_lfs'] }}</a>
            @endif
        </p>
        @if ($suggestion)
            <p style="color:#666;">{{ str_replace(':url', $suggestion, $L['git_suggestion']) }}</p>
        @endif

        <form method="post" action="{{ $url($conn->id, 'git') }}" autocomplete="off">
            {{ csrf_field() }}
            @foreach ($repos as $i => $repo)
                <div class="panel panel-default" style="margin-bottom:12px;">
                    <div class="panel-heading">
                        <strong><a href="{{ $repo['web_url'] }}" target="_blank" rel="noopener noreferrer">{{ $repo['name'] }}</a></strong>
                        @if ($repo['description'] !== '')<span style="color:#666;margin-left:8px;">{{ $repo['description'] }}</span>@endif
                        @if ($repo['pushed_at'] !== '')<small style="color:#888;margin-left:8px;">{{ $L['git_col_pushed'] }}: {{ substr($repo['pushed_at'], 0, 16) }}</small>@endif
                    </div>
                    <div class="panel-body">
                        <p style="margin-bottom:4px;"><small>{{ $L['git_col_clone'] }}</small></p>
                        <ul style="margin-bottom:10px;">
                            @if ($repo['http_url'] !== '')<li><code>{{ $repo['http_url'] }}</code></li>@endif
                            @if ($repo['ssh_url'] !== '')<li><code>{{ $repo['ssh_url'] }}</code></li>@endif
                        </ul>

                        <label for="pmbl-git-{{ $i }}" style="font-weight:normal;">{{ $L['git_target'] }}</label>
                        <div class="input-group" style="max-width:720px;">
                            <input class="form-control input-sm" id="pmbl-git-{{ $i }}" name="moves[{{ $repo['name'] }}]" maxlength="500" value="{{ $repo['target'] ?? '' }}" placeholder="https://github.com/owner/{{ $repo['name'] }}.git">
                            @if ($suggestion)
                                <span class="input-group-btn"><button type="button" class="btn btn-default btn-sm" data-url="{{ $suggestion }}" onclick="document.getElementById('pmbl-git-{{ $i }}').value = this.getAttribute('data-url');">{{ $L['git_use_suggestion'] }}</button></span>
                            @endif
                        </div>
                        <span class="help-block" style="margin-bottom:10px;"><small>{{ $L['git_target_help'] }}</small></span>

                        <p style="margin-bottom:4px;"><small>{{ $L['git_commands'] }}</small></p>
                        <pre style="white-space:pre-wrap;word-break:break-all;">{{ implode("\n", $repo['commands']) }}</pre>
                        <p style="margin-bottom:4px;"><small>{{ $L['git_remote'] }}</small></p>
                        <pre style="white-space:pre-wrap;word-break:break-all;margin-bottom:0;">{{ $repo['remote'] }}</pre>
                    </div>
                </div>
            @endforeach
            <button class="btn btn-primary btn-sm">{{ $L['git_save'] }}</button>
        </form>
    @endif

    @if (!empty($gone))
        <h4 style="margin-top:20px;">{{ $L['git_gone'] }}</h4>
        <ul>
            @foreach ($gone as $name => $target)
                <li>{{ $name }}: <code>{{ $target }}</code></li>
            @endforeach
        </ul>
    @endif
</div>
