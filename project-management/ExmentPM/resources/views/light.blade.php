{{-- The light page of one issue (PmPortalController@lightIssuePage), shown in the frame of the
     panel an issue opens in: a plain document around the project's own view. The styles of the
     admin (by the addresses the browser already keeps), jQuery and the date picker - and none
     of the admin's menu, header or its other scripts, which the issue's screen does not use. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="pp-in-panel pp-light"@if(!empty($shell)) data-pp-shell="1"@endif>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <meta content="width=device-width, initial-scale=1" name="viewport">
    <title>{{ $title }}</title>
    {!! Admin::css() !!}
    {!! Admin::style() !!}
    {{-- the variables of the top bar's style: Exment's dark mode keeps the portal in its light colors --}}
    <link rel="stylesheet" href="{{ \App\Plugins\ExmentPM\PortalDefinition::assetUrl('topbar_style') }}">
    <style>
    html.pp-light,html.pp-light body{height:auto;min-height:100%;}
    html.pp-light body{margin:0;padding:0 !important;overflow-x:hidden;}
    html.pp-light .wrapper{min-height:100vh;height:auto;overflow:visible;padding:0 !important;}
    html.pp-light .content-wrapper{margin:0 !important;padding:0 !important;min-height:100vh !important;transition:none !important;}
    html.pp-light section.content{padding:8px 10px !important;}
    html.pp-light #pp-projhead,html.pp-light #pp-tabs,html.pp-light .pp-backrow .pp-back,html.pp-light .bl-inav,html.pp-light .pp-dbar .pp-dbar-back{display:none !important;}
    </style>
    @foreach(($styles ?? []) as $href)
    <link rel="stylesheet" href="{{ $href }}">
    @endforeach
    <script src="{{ Admin::jQuery() }}"></script>
    @foreach($scripts as $src)
    <script src="{{ $src }}"></script>
    @endforeach
    <script>
    // The next issue, asked for by the page that holds the panel: the inside of its light page
    // (pp_part=1) is read and put in place of this one's, and its scripts are run - the way the
    // admin's page loading swaps one project's page for another's. This document, its styles
    // and the portal's script stay; the script starts again for the new issue (the one before
    // retires itself when its page is gone). The address of the frame becomes the new page's.
    window.ppLightGo = function (url) {
        var to = new URL(url, location.href);
        var hash = to.hash;
        to.hash = '';
        var ask = new URL(to.href);
        ask.searchParams.set('pp_part', '1');
        var read = function () {
            return fetch(ask.href, { credentials: 'same-origin', headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' } }).then(function (res) {
                if (!res.ok || res.headers.get('X-PP-Light') !== '1') { throw new Error('light ' + res.status); }
                return res.text();
            });
        };
        // The page that holds the panel may have read it ahead (a pointer resting on the issue's row,
        // issue-panel.js): that copy, once, else (gone, failed) the request as before.
        var ahead = null;
        try {
            var panel = window.parent && window.parent !== window ? window.parent.PmIssuePanel : null;
            ahead = panel && typeof panel.takeLight === 'function' ? panel.takeLight(ask.href) : null;
        } catch (e) { ahead = null; }
        return (ahead ? ahead.then(null, read) : read()).then(function (html) {
            var box = document.querySelector('section.content');
            if (!box) { throw new Error('light: no place'); }
            // the script files this document has read (the portal's script among them): not read again
            var seen = window.ppLightSeen = window.ppLightSeen || {};
            Array.prototype.forEach.call(document.querySelectorAll('script[src]'), function (el) { seen[el.src] = true; });
            history.replaceState(null, '', to.pathname + to.search + hash);
            box.innerHTML = html;
            // the frame made before an issue was asked for has one now
            document.documentElement.removeAttribute('data-pp-shell');
            // markup put in as text does not run its scripts: each is made again, in order
            Array.prototype.forEach.call(box.querySelectorAll('script'), function (old) {
                // a file already read is not read again (the view's own inline call starts the script)
                if (old.src && seen[old.src]) { old.parentNode.removeChild(old); return; }
                var s = document.createElement('script');
                if (old.type) { s.type = old.type; }
                if (old.id) { s.id = old.id; }
                if (old.src) { s.src = old.src; s.async = false; } else { s.text = old.textContent; }
                old.parentNode.replaceChild(s, old);
            });
            window.scrollTo(0, 0);
        });
    };
    </script>
</head>
<body class="hold-transition {{ config('admin.skin') }} {{ join(' ', (array) config('admin.layout')) }}">
    <div class="wrapper">
        <div class="content-wrapper" id="main">
            <section class="content">
                {!! $body !!}
            </section>
        </div>
    </div>
</body>
</html>
